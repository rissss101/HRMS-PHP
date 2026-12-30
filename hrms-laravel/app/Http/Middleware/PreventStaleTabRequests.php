<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\TokenMismatchException;

/*
 * New on request (30 December 2026), no Java original. Takes the place of Laravel's PreventRequestForgery in the web group.
 *
 * Laravel 13 accepts any form or request sent from this site's own pages (Sec-Fetch-Site: same-origin) without looking
 * at its form token. That also accepted a tab drawn for an account that has since been signed out in another tab. Every
 * sign-in now issues a new token (Auth controllers), and every page sends its token (@csrf, or the X-CSRF-TOKEN header
 * from the csrf-token meta tag), so: a request that carries a token must carry the current one, or it is refused
 * (HTTP 419; bootstrap/app.php says why). A request without any token is judged by Laravel exactly as before.
 */
class PreventStaleTabRequests extends PreventRequestForgery
{
    public function handle($request, Closure $next)
    {
        if (! $this->isReading($request) && ! $this->inExceptArray($request)) {
            $token = $this->getTokenFromRequest($request);
            if (is_string($token) && $token !== '' && ! $this->tokensMatch($request)) {
                throw new TokenMismatchException('CSRF token mismatch.');
            }
        }

        return parent::handle($request, $next);
    }
}
