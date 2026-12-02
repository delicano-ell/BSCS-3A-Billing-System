<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillingStatus;
use App\Models\Meter;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Rules\PaymentRules;
use App\Support\InputCleaner;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PaymentService
{
    /**
     * @return array{payments: LengthAwarePaginator, search: string}
     */
    public function list(mixed $search = null): array
    {
        $term = $this->cleanSearch($search);
        $payments = Payment::query()
            ->with(['bill.customer', 'paymentMethod', 'receivedBy'])
            ->search($term)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($this->paymentsPerPage())
            ->withQueryString()
            ->through(fn (Payment $payment): array => [
                'id' => $payment->id,
                'bill_id' => $payment->bill_id,
                'customer_name' => $payment->bill->customer->full_name,
                'payment_method' => $payment->paymentMethod->name,
                'amount' => Payment::formatMoney($payment->amount),
                'amount_tendered' => Payment::formatMoney($payment->amount_tendered),
                'change_amount' => Payment::formatMoney($payment->change_amount),
                'received_by' => $payment->receivedBy?->name ?? $payment->received_by_name ?? '—',
                'reference_no' => $payment->reference_no,
                'paid_at' => $payment->paid_at->format('Y-m-d H:i'),
            ]);

        return [
            'payments' => $payments,
            'search' => $term,
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function paymentMethods(): array
    {
        return PaymentMethod::query()
            ->where('name', 'Cash')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (PaymentMethod $paymentMethod): array => [
                'id' => $paymentMethod->id,
                'name' => $paymentMethod->name,
            ])
            ->all();
    }

    public function record(Bill|int $bill, array $data, User $cashier): Payment
    {
        $billId = $bill instanceof Bill ? (int) $bill->getKey() : $bill;
        $data = $this->cleanInput($data);
        $data['bill_id'] = $billId;
        $validated = Validator::make($data, PaymentRules::create(), PaymentRules::messages())->validate();

        return DB::transaction(function () use ($billId, $validated, $cashier): Payment {
            $bill = Bill::query()
                ->with(['billItems', 'payments', 'billingPeriod', 'currentReading'])
                ->lockForUpdate()
                ->findOrFail($billId);

            Meter::query()
                ->lockForUpdate()
                ->findOrFail($bill->currentReading->meter_id);

            $balanceCents = (int) round($bill->balance() * 100);
            $tenderedCents = (int) round((float) $validated['amount_tendered'] * 100);

            if ($balanceCents <= 0) {
                throw ValidationException::withMessages([
                    'amount_tendered' => 'This bill has no remaining balance.',
                ]);
            }

            $feeApplies = $bill->reconnectionFeeDue();
            if ($feeApplies) {
                $feeCents = (int) round((float) config('billing.reconnection_fee') * 100);
                $feeItem = $bill->billItems()->make([
                    'description' => 'Reconnection fee',
                    'quantity' => 1,
                    'unit_price' => number_format($feeCents / 100, 2, '.', ''),
                    'amount' => number_format($feeCents / 100, 2, '.', ''),
                ]);
                $feeItem->created_at = now();
                $feeItem->updated_at = now();
                $feeItem->save();
                $bill->unsetRelation('billItems');
                $bill->load('billItems');

                $balanceCents = (int) round($bill->balance() * 100);
            }

            if ($tenderedCents < $balanceCents) {
                throw ValidationException::withMessages([
                    'amount_tendered' => 'Amount tendered must cover the full '.($feeApplies ? 'total due' : 'balance').' of '.number_format($balanceCents / 100, 2, '.', '').'.',
                ]);
            }

            $changeCents = $tenderedCents - $balanceCents;
            $payment = new Payment([
                'bill_id' => $bill->id,
                'payment_method_id' => $validated['payment_method_id'],
                'amount' => Payment::formatMoney($balanceCents / 100),
                'amount_tendered' => Payment::formatMoney($tenderedCents / 100),
                'change_amount' => Payment::formatMoney($changeCents / 100),
                'reference_no' => $this->generateReference($validated['paid_at']),
                'paid_at' => $validated['paid_at'],
            ]);
            $payment->received_by = $cashier->id;
            $payment->save();

            $bill->load(['billItems', 'payments', 'billingPeriod']);
            $bill->billing_status_id = BillingStatus::firstOrCreate(['name' => $bill->status()])->id;
            $bill->save();

            return $payment;
        });
    }

    public function delete(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $bill = Bill::query()
                ->with(['billItems', 'payments', 'billingPeriod'])
                ->lockForUpdate()
                ->findOrFail($payment->bill_id);

            $payment->delete();

            $bill->load(['billItems', 'payments', 'billingPeriod']);
            $bill->billing_status_id = BillingStatus::firstOrCreate(['name' => $bill->status()])->id;
            $bill->save();
        });
    }

    public function paymentsPerPage(): int
    {
        return (int) config('billing.payments_per_page');
    }

    public function isDuplicateReceipt(Payment $payment, bool $reprint): bool
    {
        return $reprint || $payment->paid_at->lt(now()->subMinutes((int) config('billing.receipt_duplicate_minutes')));
    }

    /**
     * @return list<array{
     *     id: int,
     *     label: string,
     *     balance: string,
     *     is_disconnected: bool,
     *     reconnection_fee_applies: bool,
     *     reconnection_fee: string,
     *     total_due: string
     * }>
     */
    public function payableBills(): array
    {
        $bills = Bill::query()
            ->whereRaw('(SELECT COALESCE(SUM(bill_items.amount), 0) FROM bill_items WHERE bill_items.bill_id = bills.id) > (SELECT COALESCE(SUM(payments.amount), 0) FROM payments WHERE payments.bill_id = bills.id)')
            ->with(['customer', 'billItems', 'payments', 'billingPeriod', 'currentReading'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get();

        $meterIds = $bills->pluck('currentReading.meter_id')->filter()->unique()->values();
        $meterBills = Bill::query()
            ->whereHas('currentReading', fn ($query) => $query->whereIn('meter_id', $meterIds))
            ->with(['currentReading', 'billingPeriod', 'billItems', 'payments'])
            ->get();
        $feesDueByMeter = Bill::reconnectionFeeDueForMeters($meterBills);

        return $bills
            ->map(function (Bill $bill) use ($feesDueByMeter): array {
                $balance = $bill->balance();
                $feeApplies = $feesDueByMeter[$bill->currentReading->meter_id] ?? false;
                $feeCents = $feeApplies
                    ? (int) round((float) config('billing.reconnection_fee') * 100)
                    : 0;
                $totalDueCents = (int) round($balance * 100) + $feeCents;

                return [
                    'id' => $bill->id,
                    'label' => '#'.$bill->id.' — '.$bill->customer->full_name.' — balance due: '.Payment::formatMoney($balance),
                    'balance' => Payment::formatMoney($balance),
                    'is_disconnected' => $bill->isDisconnected(),
                    'reconnection_fee_applies' => $feeApplies,
                    'reconnection_fee' => Payment::formatMoney($feeCents / 100),
                    'total_due' => Payment::formatMoney($totalDueCents / 100),
                ];
            })
            ->all();
    }

    public function receiptData(Payment $payment): array
    {
        $payment->load([
            'bill.customer',
            'bill.billingPeriod',
            'bill.billItems',
            'bill.currentReading.meter',
            'paymentMethod',
            'receivedBy',
        ]);
        $reconnectionFee = $payment->created_at === null
            ? null
            : $payment->bill->billItems
                ->filter(function (BillItem $item) use ($payment): bool {
                    $createdAt = $item->getRawOriginal('created_at');

                    return $item->description === 'Reconnection fee'
                        && $createdAt !== null
                        && Carbon::parse($createdAt)->lessThanOrEqualTo($payment->created_at);
                })
                ->sortByDesc(fn (BillItem $item): int => Carbon::parse($item->getRawOriginal('created_at'))->getTimestamp())
                ->first();

        return [
            'reference_no' => $payment->reference_no,
            'paid_at' => $payment->paid_at->format('Y-m-d H:i'),
            'customer_name' => $payment->bill->customer->full_name,
            'account_number' => $payment->bill->customer->account_number,
            'meter_number' => $payment->bill->currentReading->meter->meter_number,
            'bill_id' => $payment->bill_id,
            'period_start' => $payment->bill->billingPeriod->period_start->toDateString(),
            'period_end' => $payment->bill->billingPeriod->period_end->toDateString(),
            'payment_method' => $payment->paymentMethod->name,
            'amount' => Payment::formatMoney($payment->amount),
            'amount_tendered' => Payment::formatMoney($payment->amount_tendered),
            'change_amount' => Payment::formatMoney($payment->change_amount),
            'received_by' => $payment->receivedBy?->name ?? $payment->received_by_name ?? '—',
            'reconnection_fee_included' => $reconnectionFee !== null,
            'reconnection_fee_amount' => $reconnectionFee
                ? Payment::formatMoney($reconnectionFee->amount)
                : null,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanInput(array $data): array
    {
        foreach (['payment_method_id', 'amount_tendered', 'paid_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = InputCleaner::collapseWhitespace($data[$field]);
            }
        }

        return $data;
    }

    private function cleanSearch(mixed $search): string
    {
        if (! is_string($search)) {
            return '';
        }

        return mb_substr(InputCleaner::text($search), 0, 100);
    }

    private function generateReference(string $paidAt): string
    {
        $prefix = config('billing.payment_reference_prefix');
        $randomLength = (int) config('billing.payment_reference_random_length');
        $retryCount = (int) config('billing.payment_reference_retry_count');

        for ($attempt = 0; $attempt <= $retryCount; $attempt++) {
            $reference = $prefix.'-'.Carbon::parse($paidAt)->format('Ymd').'-'.Str::upper(Str::random($randomLength));

            if (! Payment::query()->where('reference_no', $reference)->exists()) {
                return $reference;
            }
        }

        throw new RuntimeException('Unable to generate a unique payment reference after the configured retries.');
    }
}
