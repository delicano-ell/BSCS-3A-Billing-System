<?php

namespace App\Rules;

use App\Support\DateLimits;
use Illuminate\Validation\Rule;

class PaymentRules
{
    public static function create(): array
    {
        return [
            'bill_id' => ['required', 'integer', 'digits_between:1,19', Rule::exists('bills', 'id')],
            'payment_method_id' => [
                'required',
                'integer',
                'digits_between:1,19',
                Rule::exists('payment_methods', 'id')->where('name', 'Cash'),
            ],
            'amount_tendered' => ['required', 'numeric', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/', 'min:0.01', 'max:9999999999.99'],
            'paid_at' => [
                'required',
                'date',
                'max:32',
                'after_or_equal:today',
                'before_or_equal:'.DateLimits::endOfNextMonth().' 23:59:59',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'paid_at.after_or_equal' => 'The payment date cannot be before today.',
            'paid_at.before_or_equal' => 'The payment date cannot be later than the end of next month.',
        ];
    }
}
