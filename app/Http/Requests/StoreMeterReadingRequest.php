<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Http\Requests\Concerns\NormalizesRequestStrings;
use App\Rules\MeterReadingRules;

class StoreMeterReadingRequest extends FormRequest
{
    use NormalizesRequestStrings;

    protected function prepareForValidation(): void
    {
        $this->normalizeRequestStrings();
    }

    public function authorize(): bool
    {
        return true; // the route is already behind the "auth" middleware
    }

    public function rules(): array
    {
        return MeterReadingRules::create();
    }

    public function messages(): array
    {
        return MeterReadingRules::messages();
    }
}
