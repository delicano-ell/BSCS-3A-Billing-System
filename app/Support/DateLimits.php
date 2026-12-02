<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class DateLimits
{
    public static function today(): string
    {
        return Carbon::today()->toDateString();
    }

    public static function endOfNextMonth(): string
    {
        return Carbon::today()->addMonthNoOverflow()->endOfMonth()->toDateString();
    }

    public static function min(): string
    {
        return Carbon::today()->subYears((int) config('billing.date_limit_years'))->toDateString();
    }

    public static function max(): string
    {
        return Carbon::today()->addYears((int) config('billing.date_limit_years'))->toDateString();
    }
}
