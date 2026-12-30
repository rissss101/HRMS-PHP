<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\SessionIdentityController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/*
 * New rule on request (29 December 2026), no Java original. Java checked onboarding only on the Leave, Claim and Profile
 * pages, so a new user who pressed Back on the onboarding page reached the dashboard, attendance, activity and payslips.
 *
 * A signed-in staff member who has not finished onboarding now reaches only the onboarding page and Log Out. Every other
 * page sends them back to onboarding. The sign-in pages are what the Back button reaches, so opening one signs them out.
 */
class EnsureOnboarded
{
    public const LOGGED_OUT = 'You have been logged out. Please complete your onboarding the next time you sign in.';

    public const BLOCKED = 'Please complete your onboarding first.';

    /** Sign-in pages that the Back button from onboarding reaches: they sign the user out and show the login page. */
    private const BACK_PAGES = ['show', 'showAuthenticator'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user === null || $user->is_onboarded) {
            return $next($request);
        }

        $route = $request->route();
        $controller = $route?->getControllerClass();
        $method = $route?->getActionMethod();

        // The stale-tab check (2026-12-30) only reads which account is signed in; the onboarding page uses it too.
        if ($controller === OnboardingController::class || $controller === SessionIdentityController::class
            || ($method === 'logout' && in_array($controller, [AuthController::class, AdminAuthController::class], true))) {
            return $next($request);
        }

        if ($controller === AuthController::class) {
            Auth::guard('web')->logout();
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Other sign-in actions (a login form, an e-mailed link) go on for the signed-out visitor.
            return $request->isMethod('GET') && in_array($method, self::BACK_PAGES, true)
                ? redirect()->route('login')->with('message', self::LOGGED_OUT)
                : $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'error' => self::BLOCKED], 403);
        }

        return redirect()->route('onboarding.show');
    }
}
