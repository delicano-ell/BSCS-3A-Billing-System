<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\MeterReading;
use App\Rules\BillRules;
use App\Support\BillBalanceQuery;
use App\Support\InputCleaner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class BillService
{
    private const SEARCH_MAX_LENGTH = 100;

    public function __construct(private readonly ?BillingService $billingService = null) {}

    /**
     * The paginated bill list for the Bills page.
     *
     * @param  mixed  $search  the raw "search" value from the URL; it is cleaned here
     * @return array{bills: LengthAwarePaginator, search: string, status: string, stats: array{totalBilled: string, totalCollected: string, outstandingBalance: string, collectionRate: string, totalCount: int, paidCount: int, unpaidCount: int, overdueCount: int}}
     */
    public function list(mixed $search = null, mixed $status = 'all'): array
    {
        $term = $this->cleanSearch($search);
        $status = $this->cleanStatus($status);

        $bills = $this->billsQuery($term, $status)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate((int) config('billing.bills_per_page'))
            ->withQueryString()
            ->through(fn (Bill $bill): array => $this->toListItem($bill));

        return [
            'bills' => $bills,
            'search' => $term,
            'status' => $status,
            'stats' => $this->stats(),
        ];
    }

    public function writeCsv(mixed $search = null, mixed $status = 'all'): void
    {
        $stream = fopen('php://output', 'wb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open the CSV output stream.');
        }

        try {
            $this->writeCsvRow($stream, ['ID', 'Customer', 'Meter', 'Period', 'Due Date', 'Total', 'Paid', 'Balance', 'Status']);

            $this->billsQuery($this->cleanSearch($search), $this->cleanStatus($status))
                ->orderByDesc('issued_at')
                ->orderByDesc('id')
                ->chunk(500, function (Collection $bills) use ($stream): void {
                    foreach ($bills as $bill) {
                        $row = $this->toListItem($bill);
                        $this->writeCsvRow($stream, [
                            $row['id'],
                            $row['customer_name'],
                            $row['meter_number'],
                            $row['period'],
                            $row['due_date'],
                            $row['total'],
                            $row['paid'],
                            $row['balance'],
                            $row['status'],
                        ]);
                    }
                });
        } finally {
            fclose($stream);
        }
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

    private function cleanStatus(mixed $status): string
    {
        return is_string($status) && in_array($status, ['all', 'paid', 'unpaid', 'overdue'], true)
            ? $status
            : 'all';
    }

    private function billsQuery(string $search, string $status): Builder
    {
        $query = Bill::query()
            ->with([
                'customer',
                'billingPeriod',
                'billingStatus',
                'billItems',
                'currentReading.meter',
                'payments' => fn ($payments) => $payments->orderByDesc('paid_at')->orderByDesc('id'),
            ])
            ->search($search);

        if ($status === 'all') {
            return $query;
        }

        $balances = DB::query()
            ->fromSub(BillBalanceQuery::build(), 'bill_balances')
            ->select('bill_id');

        if ($status === 'paid') {
            $balances->where('total_cents', '>', 0)
                ->whereColumn('total_cents', '<=', 'paid_cents');
        } else {
            $balances->whereColumn('total_cents', '>', 'paid_cents');

            if ($status === 'overdue') {
                $balances->where('due_date', '<', today()->toDateString());
            } else {
                $balances->where('due_date', '>=', today()->toDateString());
            }
        }

        return $query->whereIn('bills.id', $balances);
    }

    /**
     * @return array{totalBilled: string, totalCollected: string, outstandingBalance: string, collectionRate: string, totalCount: int, paidCount: int, unpaidCount: int, overdueCount: int}
     */
    private function stats(): array
    {
        $today = today()->toDateString();
        $summary = DB::query()
            ->fromSub(BillBalanceQuery::build(), 'bill_balances')
            ->selectRaw('COUNT(*) AS total_count')
            ->selectRaw('COALESCE(SUM(total_cents), 0) AS billed_cents')
            ->selectRaw('COALESCE(SUM(paid_cents), 0) AS collected_cents')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN total_cents > paid_cents THEN total_cents - paid_cents ELSE 0 END), 0) AS outstanding_cents',
            )
            ->selectRaw('COALESCE(SUM(CASE WHEN total_cents > 0 AND total_cents <= paid_cents THEN 1 ELSE 0 END), 0) AS paid_count')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN total_cents > paid_cents AND due_date >= ? THEN 1 ELSE 0 END), 0) AS unpaid_count',
                [$today],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN total_cents > paid_cents AND due_date < ? THEN 1 ELSE 0 END), 0) AS overdue_count',
                [$today],
            )
            ->first();

        $billedCents = (int) $summary->billed_cents;
        $collectedCents = (int) $summary->collected_cents;

        return [
            'totalBilled' => $this->formatCents($billedCents),
            'totalCollected' => $this->formatCents($collectedCents),
            'outstandingBalance' => $this->formatCents((int) $summary->outstanding_cents),
            'collectionRate' => $billedCents > 0
                ? number_format(round($collectedCents / $billedCents * 100, 1), 1, '.', '')
                : '0.0',
            'totalCount' => (int) $summary->total_count,
            'paidCount' => (int) $summary->paid_count,
            'unpaidCount' => (int) $summary->unpaid_count,
            'overdueCount' => (int) $summary->overdue_count,
        ];
    }

    /**
     * @return array{id: int, customer_name: string, meter_number: string, period: string, due_date: string, total: string, paid: string, balance: string, status: string, is_disconnected: bool, receipt_payment_id: int|null}
     */
    private function toListItem(Bill $bill): array
    {
        return [
            'id' => $bill->id,
            'customer_name' => $bill->customer->full_name,
            'meter_number' => $bill->currentReading->meter->meter_number,
            'period' => $bill->billingPeriod->period_start->toDateString().' — '.$bill->billingPeriod->period_end->toDateString(),
            'due_date' => $bill->billingPeriod->due_date->toDateString(),
            'total' => number_format($bill->total(), 2, '.', ''),
            'paid' => number_format($bill->paid(), 2, '.', ''),
            'balance' => number_format($bill->balance(), 2, '.', ''),
            'status' => $bill->status(),
            'is_disconnected' => $bill->isDisconnected(),
            'receipt_payment_id' => $bill->payments->first()?->id,
        ];
    }

    private function formatCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * @param  resource  $stream
     * @param  array<int, string|int|float|null>  $row
     */
    private function writeCsvRow($stream, array $row): void
    {
        if (fputcsv($stream, $row, ',', '"', '') === false) {
            throw new RuntimeException('Unable to write a bills CSV row.');
        }
    }
}
