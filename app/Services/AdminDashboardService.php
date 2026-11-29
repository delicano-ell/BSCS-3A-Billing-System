<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Meter;
use App\Models\Payment;
use App\Models\User;
use App\Rules\DashboardRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AdminDashboardService
{
    /**
     * Same "bill still has a balance" test that PaymentService::payableBills() uses.
     */
    private const UNPAID_BILL_SQL = '(SELECT COALESCE(SUM(bill_items.amount), 0) FROM bill_items WHERE bill_items.bill_id = bills.id) > (SELECT COALESCE(SUM(payments.amount), 0) FROM payments WHERE payments.bill_id = bills.id)';

    /**
     * @param  mixed  $requestedPeriod  the raw "period" value from the URL; anything that is not an existing period id falls back to the latest period
     * @return array{
     *     periods: list<array{id: int, label: string, due_date: string}>,
     *     selected_period_id: ?int,
     *     summary: array{billed: string, collected: string, outstanding: string, collection_rate: string},
     *     overdue: array{amount: string, bills_count: int, disconnected_meter_count: int},
     *     top_overdue_customers: list<array{customer_id: int, customer_name: string, account_number: string, balance: string, bills_count: int}>,
     *     collections_by_user: list<array{user_id: int, name: string, role: string, today_count: int, today_total: string, month_count: int, month_total: string}>,
     *     payment_methods: list<array{method: string, payments_count: int, total: string}>,
     *     needs_attention: array{meters_without_reading: int, unbilled_readings: int},
     *     charts: array{billed_vs_collected: list<array{period_id: int, label: string, billed: string, collected: string}>, consumption_by_type: list<array{customer_type: string, kwh: string}>}
     * }
     */
    public function forAdmin(User $user, mixed $requestedPeriod = null): array
    {
        if (! $user->isAdmin()) {
            throw new AuthorizationException('Only admins can view the admin dashboard.');
        }

        $periods = BillingPeriod::query()
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->get();
        $selected = $this->resolvePeriod($periods->all(), $requestedPeriod);

        return [
            'periods' => $periods
                ->map(fn (BillingPeriod $period): array => [
                    'id' => $period->id,
                    'label' => $period->period_start->toDateString().' to '.$period->period_end->toDateString(),
                    'due_date' => $period->due_date->toDateString(),
                ])
                ->all(),
            'selected_period_id' => $selected?->id,
            'summary' => $this->summary($selected),
            'overdue' => $this->overdue(),
            'top_overdue_customers' => $this->topOverdueCustomers(),
            'collections_by_user' => $this->collectionsByUser(),
            'payment_methods' => $this->paymentMethods($selected),
            'needs_attention' => $this->needsAttention($selected),
            'charts' => [
                'billed_vs_collected' => $this->billedVsCollected($periods->all()),
                'consumption_by_type' => $this->consumptionByType($selected),
            ],
        ];
    }

    /**
     * @param  list<BillingPeriod>  $periods  newest first
     */
    private function resolvePeriod(array $periods, mixed $requested): ?BillingPeriod
    {
        $id = $this->cleanPeriodId($requested);

        if ($id !== null) {
            foreach ($periods as $period) {
                if ($period->id === $id) {
                    return $period;
                }
            }
        }

        return $periods[0] ?? null;
    }

    /**
     * Cleans the raw "period" value and checks it with the shared DashboardRules.
     * Anything that is not a plain positive whole number (HTML, text, arrays, decimals, huge numbers) becomes null.
     */
    private function cleanPeriodId(mixed $value): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if ($value === '') {
            return null;
        }

        $valid = Validator::make(['period' => $value], ['period' => DashboardRules::period()])->passes();

        return $valid ? (int) $value : null;
    }

    /**
     * One row per bill with its total and paid amounts in whole cents.
     */
    private function billBalances(): QueryBuilder
    {
        $itemTotals = DB::table('bill_items')
            ->selectRaw('bill_id, SUM(CAST(ROUND(amount * 100) AS INTEGER)) AS total_cents')
            ->groupBy('bill_id');
        $paymentTotals = DB::table('payments')
            ->selectRaw('bill_id, SUM(CAST(ROUND(amount * 100) AS INTEGER)) AS paid_cents')
            ->groupBy('bill_id');

        return DB::table('bills')
            ->join('billing_periods', 'billing_periods.id', '=', 'bills.billing_period_id')
            ->leftJoinSub($itemTotals, 'bi', 'bi.bill_id', '=', 'bills.id')
            ->leftJoinSub($paymentTotals, 'pm', 'pm.bill_id', '=', 'bills.id')
            ->selectRaw('bills.id AS bill_id, bills.customer_id, bills.billing_period_id, COALESCE(bi.total_cents, 0) AS total_cents, COALESCE(pm.paid_cents, 0) AS paid_cents');
    }

    /**
     * @return array{billed: string, collected: string, outstanding: string, collection_rate: string}
     */
    private function summary(?BillingPeriod $period): array
    {
        $billed = 0;
        $collected = 0;
        $outstanding = 0;

        if ($period !== null) {
            $row = DB::query()
                ->fromSub($this->billBalances()->where('bills.billing_period_id', $period->id), 'b')
                ->selectRaw('COALESCE(SUM(total_cents), 0) AS billed, COALESCE(SUM(paid_cents), 0) AS collected, COALESCE(SUM(CASE WHEN total_cents > paid_cents THEN total_cents - paid_cents ELSE 0 END), 0) AS outstanding')
                ->first();

            $billed = (int) $row->billed;
            $collected = (int) $row->collected;
            $outstanding = (int) $row->outstanding;
        }

        return [
            'billed' => $this->money($billed),
            'collected' => $this->money($collected),
            'outstanding' => $this->money($outstanding),
            'collection_rate' => $billed > 0
                ? number_format(round($collected / $billed * 100, 1), 1, '.', '')
                : '0.0',
        ];
    }

    /**
     * Everything that is overdue today, across all billing periods.
     *
     * @return array{amount: string, bills_count: int, disconnected_meter_count: int}
     */
    private function overdue(): array
    {
        $row = DB::query()
            ->fromSub($this->overdueBillBalances(), 'o')
            ->whereRaw('o.total_cents > o.paid_cents')
            ->selectRaw('COALESCE(SUM(o.total_cents - o.paid_cents), 0) AS amount_cents, COUNT(*) AS bills_count')
            ->first();

        // The existing disconnection rule decides which meters count, so only the
        // overdue unpaid bills are loaded and handed to it.
        $overdueBills = Bill::query()
            ->whereHas('billingPeriod', fn (Builder $period) => $period->whereDate('due_date', '<', today()->toDateString()))
            ->whereRaw(self::UNPAID_BILL_SQL)
            ->with(['currentReading', 'billingPeriod', 'billItems', 'payments'])
            ->get();

        return [
            'amount' => $this->money((int) $row->amount_cents),
            'bills_count' => (int) $row->bills_count,
            'disconnected_meter_count' => count(Meter::disconnectedIdsFromBills($overdueBills)),
        ];
    }

    private function overdueBillBalances(): QueryBuilder
    {
        return $this->billBalances()->whereDate('billing_periods.due_date', '<', today()->toDateString());
    }

    /**
     * @return list<array{customer_id: int, customer_name: string, account_number: string, balance: string, bills_count: int}>
     */
    private function topOverdueCustomers(): array
    {
        return DB::query()
            ->fromSub($this->overdueBillBalances(), 'o')
            ->join('customers', 'customers.id', '=', 'o.customer_id')
            ->whereRaw('o.total_cents > o.paid_cents')
            ->selectRaw('customers.id AS customer_id, customers.full_name AS customer_name, customers.account_number AS account_number, COUNT(*) AS bills_count, SUM(o.total_cents - o.paid_cents) AS balance_cents')
            ->groupBy('customers.id', 'customers.full_name', 'customers.account_number')
            ->orderByDesc('balance_cents')
            ->orderBy('customers.full_name')
            ->limit(5)
            ->get()
            ->map(fn (object $row): array => [
                'customer_id' => (int) $row->customer_id,
                'customer_name' => (string) $row->customer_name,
                'account_number' => (string) $row->account_number,
                'balance' => $this->money((int) $row->balance_cents),
                'bills_count' => (int) $row->bills_count,
            ])
            ->all();
    }

    /**
     * Payments each user recorded today and in the current month.
     *
     * @return list<array{user_id: int, name: string, role: string, today_count: int, today_total: string, month_count: int, month_total: string}>
     */
    private function collectionsByUser(): array
    {
        $today = today()->toDateString();
        $monthStart = today()->startOfMonth()->toDateString();
        $monthEnd = today()->endOfMonth()->toDateString();

        return DB::table('payments')
            ->join('users', 'users.id', '=', 'payments.received_by')
            ->whereDate('payments.paid_at', '>=', $monthStart)
            ->whereDate('payments.paid_at', '<=', $monthEnd)
            ->selectRaw(
                'users.id AS user_id, users.name AS user_name, users.role AS user_role, '
                .'SUM(CASE WHEN DATE(payments.paid_at) = ? THEN 1 ELSE 0 END) AS today_count, '
                .'SUM(CASE WHEN DATE(payments.paid_at) = ? THEN CAST(ROUND(payments.amount * 100) AS INTEGER) ELSE 0 END) AS today_cents, '
                .'COUNT(*) AS month_count, '
                .'SUM(CAST(ROUND(payments.amount * 100) AS INTEGER)) AS month_cents',
                [$today, $today],
            )
            ->groupBy('users.id', 'users.name', 'users.role')
            ->orderBy('users.name')
            ->get()
            ->map(fn (object $row): array => [
                'user_id' => (int) $row->user_id,
                'name' => (string) $row->user_name,
                'role' => (string) $row->user_role,
                'today_count' => (int) $row->today_count,
                'today_total' => $this->money((int) $row->today_cents),
                'month_count' => (int) $row->month_count,
                'month_total' => $this->money((int) $row->month_cents),
            ])
            ->all();
    }

    /**
     * @return list<array{method: string, payments_count: int, total: string}>
     */
    private function paymentMethods(?BillingPeriod $period): array
    {
        if ($period === null) {
            return [];
        }

        return DB::table('payments')
            ->join('bills', 'bills.id', '=', 'payments.bill_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->where('bills.billing_period_id', $period->id)
            ->selectRaw('payment_methods.name AS method_name, COUNT(*) AS payments_count, SUM(CAST(ROUND(payments.amount * 100) AS INTEGER)) AS total_cents')
            ->groupBy('payment_methods.id', 'payment_methods.name')
            ->orderByDesc('total_cents')
            ->orderBy('payment_methods.name')
            ->get()
            ->map(fn (object $row): array => [
                'method' => (string) $row->method_name,
                'payments_count' => (int) $row->payments_count,
                'total' => $this->money((int) $row->total_cents),
            ])
            ->all();
    }

    /**
     * @return array{meters_without_reading: int, unbilled_readings: int}
     */
    private function needsAttention(?BillingPeriod $period): array
    {
        if ($period === null) {
            return ['meters_without_reading' => 0, 'unbilled_readings' => 0];
        }

        $start = $period->period_start->toDateString();
        $end = $period->period_end->toDateString();

        $metersWithoutReading = Meter::query()
            ->where('is_active', true)
            ->whereDoesntHave('meterReadings', fn (Builder $query) => $query
                ->whereDate('reading_date', '>=', $start)
                ->whereDate('reading_date', '<=', $end))
            ->count();

        $unbilledReadings = DB::table('meter_readings')
            ->whereDate('reading_date', '>=', $start)
            ->whereDate('reading_date', '<=', $end)
            ->whereNotExists(fn (QueryBuilder $bills) => $bills
                ->selectRaw('1')
                ->from('bills')
                ->whereColumn('bills.meter_reading_id', 'meter_readings.id'))
            ->count();

        return [
            'meters_without_reading' => $metersWithoutReading,
            'unbilled_readings' => $unbilledReadings,
        ];
    }

    /**
     * @param  list<BillingPeriod>  $periods  newest first
     * @return list<array{period_id: int, label: string, billed: string, collected: string}>
     */
    private function billedVsCollected(array $periods): array
    {
        if ($periods === []) {
            return [];
        }

        $lastSix = array_slice($periods, 0, 6);
        $lastSix = array_reverse($lastSix);
        $periodIds = array_map(fn (BillingPeriod $period): int => $period->id, $lastSix);

        $rows = DB::query()
            ->fromSub($this->billBalances()->whereIn('bills.billing_period_id', $periodIds), 'b')
            ->selectRaw('billing_period_id, SUM(total_cents) AS billed_cents, SUM(paid_cents) AS collected_cents')
            ->groupBy('billing_period_id')
            ->get()
            ->keyBy('billing_period_id');

        return array_map(fn (BillingPeriod $period): array => [
            'period_id' => $period->id,
            'label' => $period->period_start->toDateString().' to '.$period->period_end->toDateString(),
            'billed' => $this->money((int) ($rows->get($period->id)?->billed_cents ?? 0)),
            'collected' => $this->money((int) ($rows->get($period->id)?->collected_cents ?? 0)),
        ], $lastSix);
    }

    /**
     * @return list<array{customer_type: string, kwh: string}>
     */
    private function consumptionByType(?BillingPeriod $period): array
    {
        if ($period === null) {
            return [];
        }

        return DB::table('bills')
            ->join('meter_readings', 'meter_readings.id', '=', 'bills.meter_reading_id')
            ->join('meters', 'meters.id', '=', 'meter_readings.meter_id')
            ->join('premises', 'premises.id', '=', 'meters.premise_id')
            ->join('customers', 'customers.id', '=', 'premises.customer_id')
            ->join('customer_types', 'customer_types.id', '=', 'customers.customer_type_id')
            ->where('bills.billing_period_id', $period->id)
            ->selectRaw('customer_types.name AS customer_type_name, SUM(meter_readings.consumption_kwh) AS kwh')
            ->groupBy('customer_types.id', 'customer_types.name')
            ->orderBy('customer_types.name')
            ->get()
            ->map(fn (object $row): array => [
                'customer_type' => (string) $row->customer_type_name,
                'kwh' => number_format((float) $row->kwh, 2, '.', ''),
            ])
            ->all();
    }

    private function money(int $cents): string
    {
        return Payment::formatMoney($cents / 100);
    }
}