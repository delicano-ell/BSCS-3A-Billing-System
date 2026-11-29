<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesRequestStrings;
use App\Rules\UserRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRequest extends FormRequest
{
    use NormalizesRequestStrings;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeRequestStrings(['name'], [], ['email'], [], ['password']);
    }

    public function rules(): array
    {
        return UserRules::update($this->route('user'));
    }

    public function messages(): array
    {
        return UserRules::messages();
    }
}
