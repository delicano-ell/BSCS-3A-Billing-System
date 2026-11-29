<?php

namespace App\Rules;

class DashboardRules
{
    /**
     * Format rules for the optional "period" filter: empty, or a whole number of 1 or more.
     * Used by the request and by the service, so both clean and check it the same way.
     *
     * @return list<string>
     */
    public static function period(): array
    {
        return ['nullable', 'integer', 'min:1'];
    }

    /**
     * Same as period(), and the billing period must also exist in the database.
     *
     * @return list<string>
     */
    public static function periodMustExist(): array
    {
        return [...self::period(), 'exists:billing_periods,id'];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'period.integer' => 'Please choose a valid billing period.',
            'period.min' => 'Please choose a valid billing period.',
            'period.exists' => 'That billing period does not exist.',
        ];
    }
}