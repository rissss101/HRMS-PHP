<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;

/*
 * New on request (30 December 2026), no Java original: one account per browser, plus a guard for tabs drawn for an
 * account that has since been signed out in another tab. See "One account per browser" in docs/MIGRATION_PLAN.md.
 *
 * Signing in as staff ends an admin login in the same browser and the other way round (Auth controllers), so at most
 * one account is signed in. This class names that account for the stale-tab check: each page carries its marker, and
 * GET /session/identity says which account the browser holds now.
 */
class SessionIdentity
{
    public function __construct(private AdminContext $admins) {}

    /**
     * The account this browser is signed in as.
     *
     * @return array{key: string, name: ?string, home: ?string} home is a route name, null when signed out
     */
    public function account(): array
    {
        if ($user = Auth::guard('web')->user()) {
            return [
                'key' => 'web:'.$user->getAuthIdentifier(),
                'name' => (string) ($user->full_name ?: $user->email),
                // A Superadmin who used the staff login lands on the admin dashboard (AuthController::signIn).
                'home' => session(AdminContext::VIA_STAFF) ? 'admin.dashboard' : 'dashboard',
            ];
        }

        if ($admin = Auth::guard('admin')->user()) {
            return ['key' => 'admin:'.$admin->getAuthIdentifier(), 'name' => (string) $admin->username, 'home' => 'admin.dashboard'];
        }

        return ['key' => 'guest', 'name' => null, 'home' => null];
    }

    /** A short marker for the account, safe to put in the page (it does not show the id). */
    public function marker(?array $account = null): string
    {
        return substr(hash_hmac('sha256', ($account ?? $this->account())['key'], (string) config('app.key')), 0, 20);
    }

    /** What a form or request from an out-of-date page is told (HTTP 419). */
    public function staleMessage(?array $account = null): string
    {
        $account ??= $this->account();

        return $account['home'] === null
            ? 'Your session has expired. Please try again.'
            : 'Nothing was saved. This page was out of date because the account in this browser changed in another tab or window. You are now signed in as '.$account['name'].'. Please check and try again.';
    }
}
