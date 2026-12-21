<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/** request.getParameter(): a string, or null when the field is absent or not a single value. */
trait ReadsParameters
{
    protected function param(Request $request, string $name): ?string
    {
        $value = $request->input($name);

        return is_string($value) ? $value : null;
    }
}
