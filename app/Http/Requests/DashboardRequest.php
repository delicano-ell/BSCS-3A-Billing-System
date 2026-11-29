<?php

namespace App\Http\Requests;

use App\Rules\DashboardRules;
use Illuminate\Foundation\Http\FormRequest;

class DashboardRequest extends FormRequest
{
    /**
     * A bad "period" value sends the user back to the dashboard (latest period) with an error message.
     */
    protected $redirectRoute = 'dashboard';

    protected function prepareForValidation(): void
    {
        $period = $this->input('period');

        if (is_string($period)) {
            $period = trim(preg_replace('/\s+/u', ' ', $period) ?? '');

            // HTML or text is NOT stripped on purpose: an id must be digits only, so anything else is rejected.
            $this->merge(['period' => $period === '' ? null : $period]);
        }
    }

    public function authorize(): bool
    {
        // The route is already behind auth; the controller decides what each role may see.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['period' => DashboardRules::periodMustExist()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return DashboardRules::messages();
    }
}