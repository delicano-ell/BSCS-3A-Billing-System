<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Rules\BillingPeriodRules;
use App\Support\InputCleaner;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BillingPeriodService
{
    /**
     * The paginated billing period list, newest first, with the number of bills in each.
     *
     * @return array{periods: LengthAwarePaginator, search: string, status: string, stats: array{totalPeriods: int, totalLinkedBills: int, withBillsCount: int, emptyCount: int, latestDueDate: string|null}}
     */
    public function list(mixed $search = null, mixed $status = 'all'): array
    {
        $term = $this->cleanSearch($search);
        $status = $this->cleanStatus($status);
        $query = BillingPeriod::query()
            ->withCount('bills')
            ->when($status === 'with_bills', fn ($query) => $query->has('bills'))
            ->when($status === 'empty', fn ($query) => $query->doesntHave('bills'))
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
                $query->where(function ($query) use ($like): void {
                    foreach (['period_start', 'period_end', 'due_date'] as $column) {
                        $query->orWhereRaw("LOWER(CAST(billing_periods.{$column} AS VARCHAR)) LIKE ? ESCAPE '!'", [$like]);
                    }
                });
            });
        $periods = $query
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->paginate((int) config('billing.billing_periods_per_page'))
            ->withQueryString()
            ->through(fn (BillingPeriod $period): array => $period->toListItem());

        return [
            'periods' => $periods,
            'search' => $term,
            'status' => $status,
            'stats' => $this->stats(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): BillingPeriod
    {
        foreach (['period_start', 'period_end', 'due_date'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = InputCleaner::collapseWhitespace($data[$field]);
            }
        }

        $validated = Validator::make(
            $data,
            BillingPeriodRules::create($data),
            BillingPeriodRules::messages(),
        )->validate();

        return BillingPeriod::create($validated);
    }

    private function cleanSearch(mixed $search): string
    {
        if (! is_string($search)) {
            return '';
        }

        return mb_substr(InputCleaner::text($search), 0, 100);
    }

    private function cleanStatus(mixed $status): string
    {
        return is_string($status) && in_array($status, ['all', 'with_bills', 'empty'], true)
            ? $status
            : 'all';
    }

    /**
     * @return array{totalPeriods: int, totalLinkedBills: int, withBillsCount: int, emptyCount: int, latestDueDate: string|null}
     */
    private function stats(): array
    {
        $row = DB::table('billing_periods')
            ->leftJoin('bills', 'bills.billing_period_id', '=', 'billing_periods.id')
            ->selectRaw('COUNT(DISTINCT billing_periods.id) AS total_periods')
            ->selectRaw('COUNT(bills.id) AS total_linked_bills')
            ->selectRaw(
                'COUNT(DISTINCT CASE WHEN bills.id IS NOT NULL THEN billing_periods.id END) AS with_bills_count',
            )
            ->selectRaw('MAX(billing_periods.due_date) AS latest_due_date')
            ->first();

        $totalPeriods = (int) $row->total_periods;
        $withBillsCount = (int) $row->with_bills_count;

        return [
            'totalPeriods' => $totalPeriods,
            'totalLinkedBills' => (int) $row->total_linked_bills,
            'withBillsCount' => $withBillsCount,
            'emptyCount' => $totalPeriods - $withBillsCount,
            'latestDueDate' => $row->latest_due_date === null
                ? null
                : Carbon::parse($row->latest_due_date)->toDateString(),
        ];
    }
}
