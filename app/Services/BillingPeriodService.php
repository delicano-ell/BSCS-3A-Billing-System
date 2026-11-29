<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Rules\BillingPeriodRules;
use App\Support\InputCleaner;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;

class BillingPeriodService
{
    /**
     * The paginated billing period list, newest first, with the number of bills in each.
     */
    public function list(): LengthAwarePaginator
    {
        return BillingPeriod::query()
            ->withCount('bills')
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->paginate((int) config('billing.billing_periods_per_page'))
            ->withQueryString()
            ->through(fn (BillingPeriod $period): array => $period->toListItem());
    }

    /**
     * @param array<string, mixed> $data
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
}
