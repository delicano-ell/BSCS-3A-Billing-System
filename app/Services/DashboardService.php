<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Meter;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DashboardService
{
    /**
     * @return array{
     *     my_collections_today: array{count: int, total: string},
     *     bills_to_collect: list<array{id: int, customer_name: string, account_number: string, due_date: string, balance: string, status: string, is_disconnected: bool}>,
     *     due_soon_count: int,
     *     disconnected_meters: array{count: int, items: list<array{meter_number: string, customer_name: string, balance: string, reconnection_fee: string}>},
     *     readings_to_do: array{count: int, items: list<array{id: int, meter_number: string, customer_name: string}>},
     *     my_recent_payments: list<array{id: int, bill_id: int, reference_no: ?string, customer_name: string, amount: string, paid_at: string, receipt_url: string}>
     * }
     */
    public function forStaff(User $user): array
    {
        $collections = Payment::query()
            ->where('received_by', $user->id)
            ->whereDate('paid_at', today())
            ->selectRaw('COUNT(*) as payment_count, COALESCE(SUM(CAST(ROUND(amount * 100) AS INTEGER)), 0) as total_cents')
            ->first();

        $unpaidBills = Bill::query()
            ->with(['customer', 'billingPeriod', 'billItems', 'payments', 'currentReading'])
            ->whereRaw('
                (SELECT COALESCE(SUM(CAST(ROUND(bill_items.amount * 100) AS INTEGER)), 0)
                    FROM bill_items WHERE bill_items.bill_id = bills.id)
                >
                (SELECT COALESCE(SUM(CAST(ROUND(payments.amount * 100) AS INTEGER)), 0)
                    FROM payments WHERE payments.bill_id = bills.id)
            ')
            ->get();

        $meterIdsWithUnpaidBills = $unpaidBills
            ->map(fn (Bill $bill): ?int => $bill->currentReading?->meter_id)
            ->filter()
            ->unique()
            ->values();
        $billsForUnpaidMeters = $meterIdsWithUnpaidBills->isEmpty()
            ? $unpaidBills
            : Bill::query()
                ->whereHas('currentReading', fn (Builder $query) => $query->whereIn('meter_id', $meterIdsWithUnpaidBills))
                ->with(['currentReading', 'billingPeriod', 'billItems', 'payments'])
                ->get();

        $today = today()->toDateString();
        $dueSoonEnd = today()->copy()->addDays(3)->toDateString();
        $dueSoonCount = $unpaidBills
            ->filter(function (Bill $bill) use ($today, $dueSoonEnd): bool {
                $dueDate = $bill->billingPeriod->due_date->toDateString();

                return $dueDate >= $today && $dueDate <= $dueSoonEnd;
            })
            ->count();

        $billsToCollect = $unpaidBills
            ->sort(function (Bill $first, Bill $second): int {
                $dueDateOrder = strcmp(
                    $first->billingPeriod->due_date->toDateString(),
                    $second->billingPeriod->due_date->toDateString(),
                );

                return $dueDateOrder !== 0 ? $dueDateOrder : $first->id <=> $second->id;
            })
            ->take(10)
            ->map(fn (Bill $bill): array => [
                'id' => $bill->id,
                'customer_name' => $bill->customer->full_name,
                'account_number' => $bill->customer->account_number,
                'due_date' => $bill->billingPeriod->due_date->toDateString(),
                'balance' => Payment::formatMoney($this->balanceInCents($bill) / 100),
                'status' => $bill->status(),
                'is_disconnected' => $bill->isDisconnected(),
            ])
            ->values()
            ->all();

        $disconnectedMeterIds = Meter::disconnectedIdsFromBills($billsForUnpaidMeters);
        $feeDueByMeter = Bill::reconnectionFeeDueForMeters($billsForUnpaidMeters);
        $balanceCentsByMeter = $unpaidBills
            ->groupBy(fn (Bill $bill): ?int => $bill->currentReading?->meter_id)
            ->map(fn ($meterBills): int => $meterBills->sum(fn (Bill $bill): int => $this->balanceInCents($bill)));

        $disconnectedMeters = Meter::query()
            ->whereIn('id', $disconnectedMeterIds)
            ->with('premise.customer')
            ->orderBy('meter_number')
            ->get();

        $disconnectedMeterItems = $disconnectedMeters
            ->map(fn (Meter $meter): array => [
                'meter_number' => $meter->meter_number,
                'customer_name' => $meter->premise->customer->full_name,
                'balance' => Payment::formatMoney(($balanceCentsByMeter[$meter->id] ?? 0) / 100),
                'reconnection_fee' => Payment::formatMoney(
                    ($feeDueByMeter[$meter->id] ?? false)
                        ? (int) round((float) config('billing.reconnection_fee') * 100) / 100
                        : 0,
                ),
            ])
            ->all();

        $latestPeriod = BillingPeriod::query()
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->first();

        $readingsToDo = ['count' => 0, 'items' => []];
        if ($latestPeriod !== null) {
            $metersWithoutReading = Meter::query()
                ->where('is_active', true)
                ->whereDoesntHave('meterReadings', fn (Builder $query) => $query
                    ->whereDate('reading_date', '>=', $latestPeriod->period_start->toDateString())
                    ->whereDate('reading_date', '<=', $latestPeriod->period_end->toDateString()))
                ->with('premise.customer')
                ->orderBy('meter_number');

            $readingsToDo = [
                'count' => (clone $metersWithoutReading)->count(),
                'items' => $metersWithoutReading
                    ->limit(10)
                    ->get()
                    ->map(fn (Meter $meter): array => [
                        'id' => $meter->id,
                        'meter_number' => $meter->meter_number,
                        'customer_name' => $meter->premise->customer->full_name,
                    ])
                    ->all(),
            ];
        }

        $recentPayments = Payment::query()
            ->where('received_by', $user->id)
            ->with('bill.customer')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'bill_id' => $payment->bill_id,
                'reference_no' => $payment->reference_no,
                'customer_name' => $payment->bill->customer->full_name,
                'amount' => Payment::formatMoney($payment->amount),
                'paid_at' => $payment->paid_at->format('Y-m-d H:i'),
                'receipt_url' => route('payments.receipt', $payment),
            ])
            ->all();

        return [
            'my_collections_today' => [
                'count' => (int) ($collections->payment_count ?? 0),
                'total' => Payment::formatMoney(((int) ($collections->total_cents ?? 0)) / 100),
            ],
            'bills_to_collect' => $billsToCollect,
            'due_soon_count' => $dueSoonCount,
            'disconnected_meters' => [
                'count' => count($disconnectedMeterItems),
                'items' => array_slice($disconnectedMeterItems, 0, 5),
            ],
            'readings_to_do' => $readingsToDo,
            'my_recent_payments' => $recentPayments,
        ];
    }

    private function balanceInCents(Bill $bill): int
    {
        return (int) round($bill->balance() * 100);
    }
}
