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
            'task_id' => ['nullable', 'integer', Rule::exists('meter_reading_tasks', 'id')],
            'current_reading' => ['required', 'numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/', 'min:0', 'max:99999999.99'],
            'reading_date' => [
                'required',
                'date_format:Y-m-d',
                'max:10',
                'after_or_equal:today',
                'before_or_equal:'.DateLimits::endOfNextMonth(),
            ],
        ];
    }

    public static function update(): array
    {
        return [
            'current_reading' => ['required', 'numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/', 'min:0', 'max:99999999.99'],
            'reading_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'max:10'],
        ];
    }

    public static function messages(): array
    {
        return [
            'reading_date.after_or_equal' => 'The reading date cannot be before today.',
            'reading_date.before_or_equal' => 'The reading date cannot be later than the end of next month.',
        ];
    }
}
