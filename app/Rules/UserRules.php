<?php

namespace App\Rules;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserRules
{
    public static function create(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', 'string', 'max:5', Rule::in(User::ROLES)],
            'password' => ['required', 'string', 'max:255', Password::min(8)],
        ];
    }

    public static function update(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'role' => ['required', 'string', 'max:5', Rule::in(User::ROLES)],
            'password' => [
                'nullable',
                'string',
                'max:255',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== '' && is_string($value)) {
                        $rule = Password::min(8);

                        if (! $rule->passes($attribute, $value)) {
                            $fail($rule->message());
                        }
                    }
                },
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'role.in' => 'The role must be admin or staff.',
        ];
    }
}
