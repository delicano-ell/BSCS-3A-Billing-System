<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\MeterReading;
use App\Rules\BillRules;
use App\Support\InputCleaner;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;

class BillService
{
    private const SEARCH_MAX_LENGTH = 100;

    public function __construct(private readonly ?BillingService $billingService = null) {}

    /**
     * The paginated bill list for the Bills page.
     *
     * @param  mixed  $search  the raw "search" value from the URL; it is cleaned here
     * @return array{bills: LengthAwarePaginator, search: string}
     */
    public function list(mixed $search = null): array
    {
        $term = $this->cleanSearch($search);

        $bills = Bill::query()
            ->with(['customer', 'billingPeriod', 'billingStatus', 'billItems', 'payments'])
            ->search($term)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate((int) config('billing.bills_per_page'))
            ->withQueryString()
            ->through(fn (Bill $bill): array => $this->toListItem($bill));

        return [
            'bills' => $bills,
            'search' => $term,
        ];
    }

    /**
     * @return array{periods: \Illuminate\Support\Collection<int, array<string, mixed>>, readings: \Illuminate\Support\Collection<int, array<string, mixed>>}
     */
    public function createOptions(): array
    {
        $periods = BillingPeriod::query()
            ->orderByDesc('period_start')
            ->get()
            ->map(fn (BillingPeriod $period): array => [
                'id' => $period->id,
                'period_start' => $period->period_start->toDateString(),
                'period_end' => $period->period_end->toDateString(),
                'label' => $period->period_start->toDateString().' — '.$period->period_end->toDateString(),
            ]);

        $readings = MeterReading::query()
            ->with('meter.premise.customer')
            ->whereDoesntHave('bills')
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (MeterReading $reading): array => [
                'id' => $reading->id,
                'reading_date' => $reading->reading_date->toDateString(),
                'label' => $reading->reading_date->toDateString().' — '.$reading->meter->meter_number.' — '
                    .$reading->meter->premise->customer->full_name.' — '.$reading->consumption_kwh.' kWh',
            ]);

        return [
            'periods' => $periods,
            'readings' => $readings,
        ];
    }

    public function create(array $data): Bill
    {
        foreach (['meter_reading_id', 'billing_period_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = InputCleaner::collapseWhitespace($data[$field]);
            }
        }

        $validated = Validator::make($data, BillRules::create())->validate();
        $reading = MeterReading::query()->findOrFail($validated['meter_reading_id']);
        $period = BillingPeriod::query()->findOrFail($validated['billing_period_id']);

        $billingService = $this->billingService ?? app(BillingService::class);

        return $billingService->generate($reading, $period);
    }

    /**
     * @return array<string, mixed>
     */
    public function showData(Bill $bill): array
    {
        $bill->load([
            'customer',
            'premise',
            'billingPeriod',
            'rateSchedule.rateTiers',
            'billingStatus',
            'billItems',
            'payments.paymentMethod',
            'previousReading',
            'currentReading.meter',
        ]);

        $total = $bill->total();
        $paid = $bill->paid();

        return [
            'id' => $bill->id,
            'customer_name' => $bill->customer->full_name,
            'account_number' => $bill->customer->account_number,
            'premise_address' => implode(', ', array_filter([
                $bill->premise->street,
                $bill->premise->barangay,
                $bill->premise->city,
                $bill->premise->province,
            ])),
            'meter_number' => $bill->currentReading->meter->meter_number,
            'period_start' => $bill->billingPeriod->period_start->toDateString(),
            'period_end' => $bill->billingPeriod->period_end->toDateString(),
            'due_date' => $bill->billingPeriod->due_date->toDateString(),
            'issued_at' => $bill->issued_at?->format('Y-m-d H:i'),
            'previous_reading' => $bill->previous_reading_id === $bill->current_reading_id
                ? $bill->currentReading->previous_reading
                : $bill->previousReading->current_reading,
            'current_reading' => $bill->currentReading->current_reading,
            'consumption_kwh' => $bill->currentReading->consumption_kwh,
            'status' => $bill->status(),
            'is_disconnected' => $bill->isDisconnected(),
            'total' => number_format($total, 2, '.', ''),
            'paid' => number_format($paid, 2, '.', ''),
            'balance' => number_format($bill->balance(), 2, '.', ''),
            'items' => $bill->billItems->map(fn ($item): array => [
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'amount' => $item->amount,
            ]),
            'payments' => $bill->payments->map(fn ($payment): array => [
                'id' => $payment->id,
                'payment_method' => $payment->paymentMethod->name,
                'amount' => $payment->amount,
                'reference_no' => $payment->reference_no,
                'paid_at' => $payment->paid_at->format('Y-m-d H:i'),
            ]),
        ];
    }

    /**
     * Same cleaning the other lists use: remove HTML and control characters, tidy spaces, limit the length.
     */
    private function cleanSearch(mixed $search): string
    {
        if (! is_string($search)) {
            return '';
        }

        return mb_substr(InputCleaner::text($search), 0, self::SEARCH_MAX_LENGTH);
    }

    /**
     * @return array{id: int, customer_name: string, period: string, due_date: string, total: string, paid: string, balance: string, status: string, is_disconnected: bool}
     */
    private function toListItem(Bill $bill): array
    {
        return [
            'id' => $bill->id,
            'customer_name' => $bill->customer->full_name,
            'period' => $bill->billingPeriod->period_start->toDateString().' — '.$bill->billingPeriod->period_end->toDateString(),
            'due_date' => $bill->billingPeriod->due_date->toDateString(),
            'total' => number_format($bill->total(), 2, '.', ''),
            'paid' => number_format($bill->paid(), 2, '.', ''),
            'balance' => number_format($bill->balance(), 2, '.', ''),
            'status' => $bill->status(),
            'is_disconnected' => $bill->isDisconnected(),
        ];
    }
}
