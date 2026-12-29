<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureOnboarded;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['admin' => EnsureAdmin::class]);
        // New rule (2026-12-29): staff who have not finished onboarding see only the onboarding page.
        $middleware->web(append: [EnsureOnboarded::class]);
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('admin/*')) {
                return route('admin.login');
            }

            $expired = $request->is('profile', 'profile/*', 'Profile', 'ProfileServlet', 'profile.jsp',
                'onboarding', 'onboarding/*', 'Onboarding', 'OnboardingServlet', 'onboarding.jsp',
                'attendance', 'attendance/*', 'Attendance', 'attendance.jsp',
                'leave', 'leave/*', 'Leave', 'leave.jsp', 'documents/*', 'activity', 'Activity', 'activity.jsp', 'activity/*',
                'claim', 'claim/*', 'claims', 'claims/*', 'Claim', 'Claims', 'claim.jsp', 'claims.jsp',
                'dashboard', 'dashboard.jsp', 'team', 'Payroll', 'PayrollController', 'my-payroll', 'my_payroll', 'payroll.jsp', 'approvals', 'approvals/*', 'ApprovalController', 'approvals.jsp', 'supervisor_approvals.jsp');

            return route('login', $expired ? ['error' => 'Session expired. Please log in.'] : []);
        });
        // The Java app receives input exactly as typed.
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // A file over the limit: back to the page with the usual pop-up message, not an error page (2026-12-16).
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 413) {
                return null;
            }
            $message = 'Upload failed: the file is too large. Maximum 10 MB per file (25 MB for payslips and payout slips).';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'error' => $message], 413);
            }
            $previous = url()->previous();
            $local = str_starts_with($previous, $request->getSchemeAndHttpHost().'/') ? $previous : url('/dashboard');
            $base = preg_replace('/([?&])(error|message|success)=[^&]*/', '$1', $local);
            $base = rtrim(str_replace(['?&', '&&'], ['?', '&'], $base), '?&');

            return redirect()->to($base.(str_contains($base, '?') ? '&' : '?').'error='.rawurlencode($message));
        });
        // An expired form (CSRF token) returns to the login page instead of an error page.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            return redirect()->route($request->is('admin/*') ? 'admin.login' : 'login')
                ->with('error', 'Your session has expired. Please try again.');
        });
    })->create();
