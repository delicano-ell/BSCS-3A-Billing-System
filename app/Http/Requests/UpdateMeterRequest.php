<?php

namespace App\Http\Requests;

use App\Models\Meter;
use App\Http\Requests\Concerns\NormalizesRequestStrings;
use Illuminate\Foundation\Http\FormRequest;
use App\Rules\MeterRules;
use App\Support\InputCleaner;

class UpdateMeterRequest extends FormRequest
{
    use NormalizesRequestStrings;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeRequestStrings(
            ['full_name', 'street', 'barangay', 'city', 'province'],
            ['phone'],
            ['email'],
            ['meter_number'],
        );

        $phone = $this->input('phone');
        if (is_string($phone)) {
            $this->merge(['phone' => InputCleaner::phone($phone)]);
        }

        foreach (['phone', 'email'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        return MeterRules::update($this->meter());
    }

    public function messages(): array
    {
        return MeterRules::messages();
    }

    private function meter(): Meter
    {
        /** @var Meter $meter */
        $meter = $this->route('meter');

        return $meter;
    }
}
