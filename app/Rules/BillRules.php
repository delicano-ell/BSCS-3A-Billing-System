<?php

namespace App\Rules;

use Illuminate\Validation\Rule;

class BillRules
{
    public static function create(): array
    {
        return [
            'meter_reading_id' => [
                'required',
                'integer',
                'digits_between:1,19',
                Rule::exists('meter_readings', 'id'),
            ],
            'billing_period_id' => ['required', 'integer', 'digits_between:1,19', Rule::exists('billing_periods', 'id')],
        ];
    }
}
