<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** S13: a return address from the browser is followed only when it stays on this site. */
trait RedirectsInternally
{
    /** Redirects to $requested (or $default), adding one query parameter, as the Java servlets do. */
    protected function redirectBackTo(Request $request, ?string $requested, string $default, string $key, string $value): RedirectResponse
    {
        $target = trim((string) $requested);
        $root = $request->getSchemeAndHttpHost();
        $local = preg_match('#^/(?![/\\\\])#', $target) || str_starts_with($target, $root.'/');

        if ($target === '' || ! $local || preg_match('/[\x00-\x1F\\\\]/', $target)) {
            $target = $default;
        }

        return redirect()->to($target.(str_contains($target, '?') ? '&' : '?').$key.'='.rawurlencode($value));
    }
}
