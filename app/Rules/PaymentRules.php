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
            'payment_method_id' => ['required', 'integer', 'digits_between:1,19', Rule::exists('payment_methods', 'id')],
            'amount_tendered' => ['required', 'numeric', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/', 'min:0.01', 'max:9999999999.99'],
            'paid_at' => [
                'required',
                'date',
                'max:32',
                'after_or_equal:'.DateLimits::min(),
                'before_or_equal:now',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'paid_at.after_or_equal' => 'The payment date must be within the last 10 years.',
            'paid_at.before_or_equal' => 'The payment date and time cannot be in the future.',
        ];
    }
}
