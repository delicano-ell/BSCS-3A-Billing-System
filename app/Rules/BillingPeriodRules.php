<?php

namespace App\Rules;

use App\Support\DateLimits;
use Closure;
use DateTimeImmutable;

class BillingPeriodRules
{
    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): array
    {
        $minDate = DateLimits::min();
        $maxDate = DateLimits::max();
        $maxDays = (int) config('billing.billing_period_max_days');

        return [
            'period_start' => [
                'required',
                'date_format:Y-m-d',
                'max:10',
                "after_or_equal:$minDate",
                "before_or_equal:$maxDate",
            ],
            'period_end' => [
                'required',
                'date_format:Y-m-d',
                'max:10',
                'after_or_equal:period_start',
                "after_or_equal:$minDate",
                "before_or_equal:$maxDate",
                static function (string $attribute, mixed $value, Closure $fail) use ($data, $maxDays): void {
                    $start = $data['period_start'] ?? null;
                    if (! is_string($start) || ! is_string($value)) {
                        return;
                    }

                    $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
                    $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                    if (
                        ! $startDate
                        || ! $endDate
                        || $startDate->format('Y-m-d') !== $start
                        || $endDate->format('Y-m-d') !== $value
                    ) {
                        return;
                    }

                    if ($endDate > $startDate->modify("+$maxDays days")) {
                        $fail("The billing period cannot be longer than {$maxDays} days.");
                    }
                },
            ],
            'due_date' => [
                'required',
                'date_format:Y-m-d',
                'max:10',
                'after_or_equal:period_end',
                "after_or_equal:$minDate",
                "before_or_equal:$maxDate",
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'period_start.after_or_equal' => 'The start date must be within 10 years of today.',
            'period_start.before_or_equal' => 'The start date must be within 10 years of today.',
            'period_end.after_or_equal' => 'The end date must be on or after the start date and within 10 years of today.',
            'period_end.before_or_equal' => 'The end date must be within 10 years of today.',
            'due_date.after_or_equal' => 'The due date must be on or after the period end and within 10 years of today.',
            'due_date.before_or_equal' => 'The due date must be within 10 years of today.',
        ];
    }
}
