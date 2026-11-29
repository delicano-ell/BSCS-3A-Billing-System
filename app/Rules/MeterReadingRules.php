<?php

namespace App\Rules;

use App\Support\DateLimits;
use Illuminate\Validation\Rule;

class MeterReadingRules
{
    public static function create(): array
    {
        return [
            'meter_id' => [
                'required',
                'integer',
                'digits_between:1,19',
                Rule::exists('meters', 'id')->where('is_active', true),
            ],
            'current_reading' => ['required', 'numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/', 'min:0', 'max:99999999.99'],
            'reading_date' => [
                'required',
                'date_format:Y-m-d',
                'max:10',
                'after_or_equal:'.DateLimits::min(),
                'before_or_equal:today',
            ],
        ];
    }

    public static function update(): array
    {
        return [
            'current_reading' => ['required', 'numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/', 'min:0', 'max:99999999.99'],
        ];
    }

    public static function messages(): array
    {
        return [
            'reading_date.after_or_equal' => 'The reading date must be within the last 10 years.',
            'reading_date.before_or_equal' => 'The reading date cannot be in the future.',
        ];
    }
}
