<?php

namespace App\Http\Middleware;

use App\Services\AdminContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Replaces: the "adminSession == null" checks of the Java admin servlets.
class EnsureAdmin
{
    public function __construct(private AdminContext $admins) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->admins->current() ? $next($request) : redirect()->route('admin.login');
    }
}
