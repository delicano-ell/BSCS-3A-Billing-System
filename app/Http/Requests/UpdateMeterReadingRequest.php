<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Http\Requests\Concerns\NormalizesRequestStrings;
use App\Rules\MeterReadingRules;

class UpdateMeterReadingRequest extends FormRequest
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
        return MeterReadingRules::update();
    }

}
