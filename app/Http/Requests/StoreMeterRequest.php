<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Http\Requests\Concerns\NormalizesRequestStrings;
use App\Rules\MeterRules;
use App\Support\InputCleaner;

class StoreMeterRequest extends FormRequest
{
    use NormalizesRequestStrings;

    protected function prepareForValidation(): void
    {
        $this->normalizeRequestStrings(
            ['full_name', 'street', 'barangay', 'city', 'province'],
            ['phone'],
            ['email'],
        );

        $phone = $this->input('phone');
        if (is_string($phone)) {
            $this->merge(['phone' => InputCleaner::phone($phone)]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return MeterRules::create();
    }

    public function messages(): array
    {
        return MeterRules::messages();
    }
}
