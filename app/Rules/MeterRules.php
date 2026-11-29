<?php

namespace App\Rules;

use App\Models\Customer;
use App\Models\Meter;
use App\Support\DateLimits;
use Illuminate\Validation\Rule;

class MeterRules
{
    public static function create(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('customers', 'email')],
            'phone' => ['nullable', 'string', 'max:11', 'regex:'.CustomerPhoneNumber::REGEX],
            'customer_type_id' => ['required', 'integer', 'digits_between:1,19', Rule::exists('customer_types', 'id')],
            'street' => ['required', 'string', 'max:255'],
            'barangay' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'province' => ['required', 'string', 'max:255'],
            'installed_at' => ['required', 'date_format:Y-m-d', 'max:10', 'after_or_equal:'.DateLimits::min(), 'before_or_equal:today'],
        ];
    }

    public static function update(Meter $meter): array
    {
        $customer = $meter->premise->customer;

        return [
            'meter_number' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[A-Z0-9-]+$/',
                Rule::unique('meters', 'meter_number')->ignore($meter->id),
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:11', 'regex:'.CustomerPhoneNumber::REGEX],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('customers', 'email')->ignore($customer->id)],
            'street' => ['required', 'string', 'max:255'],
            'barangay' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'province' => ['required', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'installed_at.after_or_equal' => 'The installation date must be within the last 10 years.',
            'installed_at.before_or_equal' => 'The installation date cannot be in the future.',
            'meter_number.unique' => 'This meter number is already used by another meter.',
            'meter_number.regex' => 'The meter number may contain only letters, digits, and hyphens.',
            'phone.regex' => CustomerPhoneNumber::MESSAGE,
        ];
    }
}
