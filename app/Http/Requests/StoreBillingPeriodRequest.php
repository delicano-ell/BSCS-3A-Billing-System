<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesRequestStrings;
use Illuminate\Foundation\Http\FormRequest;
use App\Rules\BillingPeriodRules;

class StoreBillingPeriodRequest extends FormRequest
{
    use NormalizesRequestStrings;

    protected function prepareForValidation(): void
    {
        $this->normalizeRequestStrings();
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return BillingPeriodRules::create($this->all());
    }

    public function messages(): array
    {
        return BillingPeriodRules::messages();
    }
}
