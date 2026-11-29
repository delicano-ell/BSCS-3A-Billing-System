<?php

namespace App\Http\Requests\Concerns;

use App\Support\InputCleaner;

trait NormalizesRequestStrings
{
    protected function normalizeRequestStrings(
        array $freeTextFields = [],
        array $collapseSpaceFields = [],
        array $lowercaseFields = [],
        array $uppercaseFields = [],
        array $except = [],
    ): void
    {
        $normalized = [];

        foreach ($this->all() as $field => $value) {
            if (! is_string($value) || in_array($field, $except, true)) {
                continue;
            }

            if (in_array($field, $freeTextFields, true)) {
                $value = InputCleaner::text($value);
            } elseif (in_array($field, $collapseSpaceFields, true)) {
                $value = InputCleaner::collapseWhitespace($value);
            } else {
                $value = trim(str_replace("\0", '', $value));
            }

            if (in_array($field, $lowercaseFields, true)) {
                $value = InputCleaner::email($value);
            } elseif (in_array($field, $uppercaseFields, true)) {
                $value = InputCleaner::code($value);
            }

            $normalized[$field] = $value;
        }

        $this->merge($normalized);
    }
}
