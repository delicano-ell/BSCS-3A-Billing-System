<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Support\InputCleaner;

abstract class Controller
{
    protected function searchTerm(Request $request): string
    {
        $search = $request->query('search');

        return is_string($search) ? mb_substr(InputCleaner::text($search), 0, 100) : '';
    }

    protected function escapeLikeWildcards(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($value));
    }
}
