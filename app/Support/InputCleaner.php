<?php

namespace App\Support;

class InputCleaner
{
    public static function text(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = strip_tags(str_replace("\0", '', $value));
        $value = preg_replace('/[\x01-\x1F\x7F]/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }

    public static function email(mixed $value): mixed
    {
        $value = self::text($value);

        return is_string($value) ? mb_strtolower($value) : $value;
    }

    public static function code(mixed $value): mixed
    {
        return is_string($value) ? mb_strtoupper(trim(str_replace("\0", '', $value))) : $value;
    }

    public static function digits(mixed $value): mixed
    {
        return is_string($value) ? preg_replace('/\D/', '', $value) ?? '' : $value;
    }

    public static function collapseWhitespace(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = str_replace("\0", '', $value);
        $value = preg_replace('/[\x01-\x1F\x7F]/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }

    public static function phone(mixed $value): mixed
    {
        $value = self::collapseWhitespace($value);

        return is_string($value) ? preg_replace('/[\s\-()]/', '', $value) ?? '' : $value;
    }
}
