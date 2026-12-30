<?php

use App\Http\Controllers\Admin\ApprovalController as AdminApprovalController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClaimController;
use App\Http\Controllers\DocumentUploadController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Java's welcome page (index.jsp) goes to the calendar.
Route::get('/', fn () => redirect()->route('calendar.index'))->name('home');

// Module 15: global / TV calendar (Java: CalendarController). Public, as in Java (P8).
Route::controller(\App\Http\Controllers\CalendarController::class)->group(function () {
    Route::get('/calendar', 'index')->name('calendar.index');
    foreach (['tv_calendar', 'tv', 'CalendarController', 'index.jsp', 'calendar.jsp', 'global_calendar.jsp', 'tv_calendar.jsp'] as $old) {
        Route::get($old, 'index');
    }
    Route::get('/api/calendar/absences', 'absences')->name('calendar.absences');
});

// New on request (2026-12-30): which account this browser is signed in as, for the stale-tab check (session-guard.js).
Route::get('/session/identity', [\App\Http\Controllers\SessionIdentityController::class, 'show'])->name('session.identity');

// Module 1: staff login (Java: AuthController, auth.jsp)
Route::controller(AuthController::class)->group(function () {
    Route::get('/auth', 'show')->name('login');
    Route::post('/auth/login', 'login')->name('auth.login');
    Route::post('/auth/register', 'register')->name('auth.register');
    // Changed on request (2026-12-26): the page behind the e-mailed activation link (UserRegistrationService::userFromLink)
    // shows the QR code for an authenticator app. New: the code of that app as the second step of every sign-in.
    Route::get('/auth/activate/{user}', 'showActivate')->whereNumber('user')->name('auth.activate');
    Route::post('/auth/activate/{user}', 'activate')->whereNumber('user')->name('auth.activate.confirm');
    Route::get('/auth/authenticator', 'showAuthenticator')->name('auth.authenticator');
    Route::post('/auth/authenticator', 'confirmAuthenticator')->name('auth.authenticator.confirm');
    Route::post('/auth/forgot', 'forgot')->name('auth.forgot');
    // New: the page behind the e-mailed reset link (a signed URL, checked in PasswordResetService::userFromLink).
    Route::get('/auth/reset-password/{user}', 'showReset')->whereNumber('user')->name('auth.reset');
    Route::post('/auth/reset-password/{user}', 'reset')->whereNumber('user')->name('auth.reset.update');
    Route::post('/logout', 'logout')->name('logout');
});

// Old addresses of the same page. Query strings such as ?message= are kept.
foreach (['Auth', 'login', 'Login', 'auth.jsp', 'login.jsp', 'auth/auth.jsp', 'auth/login.jsp'] as $old) {
    Route::get($old, [AuthController::class, 'show']);
}

// Module 1: admin portal login (Java: AdminAuthController)
Route::controller(AdminAuthController::class)->prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', 'show')->name('login');
    Route::get('/auth', 'show');
    Route::get('/login.jsp', 'show');
    Route::post('/login', 'login')->name('login.submit');
    Route::get('/authenticator', 'showAuthenticator')->name('authenticator'); // new (2026-12-26): the code after the password
    Route::post('/authenticator', 'confirmAuthenticator')->name('authenticator.confirm');
    Route::post('/logout', 'logout')->name('logout');
});

// Uploaded files (Java: FileServlet). Login required, from either portal.
Route::middleware('auth:web,admin')->group(function () {
    $prefixes = [
        'uploads', 'upload', 'Uploads', 'Upload', 'Employees', 'employees', 'Media', 'media', 'Payout', 'payout',
        'claim/Payout', 'claims/Payout', 'claim/Upload', 'claims/Upload',
    ];

    foreach ($prefixes as $prefix) {
        Route::get($prefix.'/{path}', [FileController::class, 'show'])->where('path', '.*');
    }
});

// Module 2: notifications (Java: NotificationController, NotificationAcknowledgeController).
// The controller answers 401 itself, as Java does, so there is no auth middleware.
Route::controller(NotificationController::class)->prefix('api')->name('notifications.')->group(function () {
    Route::get('/notifications', 'index')->name('index');
    Route::post('/notifications', 'markRead');
    Route::post('/notifications/mark-read', 'markRead')->name('markRead');
    Route::post('/notifications/acknowledge', 'acknowledge')->name('acknowledge');
    Route::post('/notification/acknowledge', 'acknowledge');
});

// Module 4: attendance (Java: AttendanceController). The admin portal may open it too, as in Java.
Route::middleware('auth:web,admin')->controller(AttendanceController::class)->group(function () {
    Route::get('/attendance', 'index')->name('attendance.index');
    foreach (['Attendance', 'attendance.jsp', 'attendance/attendance.jsp'] as $old) {
        Route::get($old, 'index');
    }

    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::post('/clock-in', 'clockIn')->name('clockIn');
        Route::post('/clock-out', 'clockOut')->name('clockOut');
        Route::post('/correction', 'requestCorrection')->name('requestCorrection');
        Route::post('/correction/approve', 'approveCorrection')->name('approveCorrection');
        Route::post('/amend', 'amend')->name('amend');
    });
});

// Module 11: team overview (Java: TeamController). The admin portal may open it too, as in Java.
Route::middleware('auth:web,admin')->controller(\App\Http\Controllers\TeamController::class)->group(function () {
    Route::get('/team', 'index')->name('team.index');
    Route::get('/team/ranking', 'ranking')->name('team.ranking'); // chart data, new on request (2026-12-28)
});

// Module 12: user management page (admin portal only, checked inside: P5) and the status toggle (Superadmin only, checked inside).
// Clean addresses on request (2026-12-22); the Java .jsp addresses forward to them so old links keep working.
Route::middleware('auth:web,admin')->get('/admin/users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('admin.users.index');
Route::middleware('auth:web,admin')->get('/admin/users/structure', [\App\Http\Controllers\Admin\UserController::class, 'structure'])->name('admin.users.structure');
Route::middleware('auth:web,admin')->post('/admin/users/structure', [\App\Http\Controllers\Admin\UserController::class, 'changeReporting'])->name('admin.users.structure.update');
Route::middleware('auth:web,admin')->get('/admin/activations', [\App\Http\Controllers\Admin\UserController::class, 'activations'])->name('admin.activations');
Route::redirect('/admin/user-management.jsp', '/admin/users');
Route::redirect('/user-management.jsp', '/admin/users');
foreach (['/ToggleUserStatusServlet', '/admin/toggle-user-status', '/admin/toggleUserStatus', '/ToggleUserStatus'] as $i => $uri) {
    $route = Route::post($uri, [\App\Http\Controllers\Admin\UserController::class, 'toggle']);
    if ($i === 0) {
        $route->name('admin.users.toggle');
    }
}
// Module 12: approval of new registrations (new on request, 2026-12-21; Superadmin only, checked inside).
Route::middleware('auth:web,admin')->post('/admin/registrations/approve', [\App\Http\Controllers\Admin\UserController::class, 'approve'])->name('admin.users.approve');
// Module 12: a new authenticator app for a lost phone (new on request, 2026-12-26; Superadmin only, checked inside).
Route::middleware('auth:web,admin')->post('/admin/users/authenticator/reset', [\App\Http\Controllers\Admin\UserController::class, 'resetAuthenticator'])->name('admin.users.authenticator.reset');
// Module 12: staff by department list for the performance page (same access as that page, checked inside: P10).
Route::middleware('auth:web,admin')->get('/api/staffByDept', [\App\Http\Controllers\Api\StaffByDeptController::class, 'index'])->name('api.staffByDept');
Route::middleware('auth:web,admin')->get('/api/admin/staffByDept', [\App\Http\Controllers\Api\StaffByDeptController::class, 'index']);
// Module 5: leave (Java: LeaveController, DocumentUploadController). The admin portal may open it too, as in Java.
Route::middleware('auth:web,admin')->controller(LeaveController::class)->group(function () {
    Route::get('/leave', 'index')->name('leave.index');
    foreach (['Leave', 'leave.jsp', 'leave/leave.jsp'] as $old) {
        Route::get($old, 'index');
    }

    Route::prefix('leave')->name('leave.')->group(function () {
        Route::get('/working-days', 'workingDays')->name('workingDays');
        Route::get('/el-preview', 'emergencyPreview')->name('elPreview');
        Route::post('/', 'store')->name('store');
        Route::post('/update', 'update')->name('update');
        Route::post('/mc-slip', 'uploadMcSlip')->name('mcSlip');
        Route::post('/request-cancellation', 'requestCancellation')->name('requestCancellation');
        Route::post('/cancel', 'cancel')->name('cancel');
    });
});

// Module 6: staff activity reports (Java: ActivityController, /Activity and /activity). The admin portal may open it too, as in Java.
Route::middleware('auth:web,admin')->controller(ActivityController::class)->group(function () {
    Route::get('/activity', 'index')->name('activity.index');
    foreach (['Activity', 'activity.jsp', 'activity/activity.jsp'] as $old) {
        Route::get($old, 'index');
    }
    Route::post('/activity', 'store')->name('activity.store');
    Route::post('/Activity', 'store');
});

// Module 7: claims and cash advance (Java: ClaimController). The admin portal may open the page too, as in Java.
Route::middleware('auth:web,admin')->controller(ClaimController::class)->group(function () {
    Route::get('/claims', 'index')->name('claim.index');
    foreach (['claim', 'Claims', 'Claim', 'claim.jsp', 'claims.jsp', 'claim/claims.jsp'] as $old) {
        Route::get($old, 'index');
    }

    Route::post('/claims', 'store')->name('claim.store');
    Route::post('/claims/receipt', 'uploadReceipt')->name('claim.receipt');
    Route::post('/claims/update', 'update')->name('claim.update');
    foreach (['claim', 'Claims', 'Claim'] as $old) {
        Route::post($old, 'store');
    }
});

// Module 8a: staff approval hub (Java: ApprovalController). The admin portal may open it too, as in Java.
Route::middleware('auth:web,admin')->controller(ApprovalController::class)->group(function () {
    Route::get('/approvals', 'index')->name('approvals.index');
    foreach (['ApprovalController', 'approvals.jsp', 'supervisor_approvals.jsp'] as $old) {
        Route::get($old, 'index');
    }
    Route::post('/approvals/approve', 'approve')->name('approvals.approve');
    Route::post('/approvals/reject', 'reject')->name('approvals.reject');
    Route::post('/approvals/bulk', 'bulkApprove')->name('approvals.bulk');
    // The old servlet URL: the "action" field decides.
    Route::post('/ApprovalController', 'legacy')->name('approvals.legacy');
});
// Module 9: finance payouts (Java: PayoutController). Access is checked in the controller (P1); the admin portal may open it too.
Route::middleware('auth:web,admin')->controller(PayoutController::class)->group(function () {
    Route::get('/finance/payouts', 'index')->name('payouts.index');
    foreach (['/finance/payout', '/api/finance/payouts', '/finance_payouts'] as $old) {
        Route::get($old, 'index');
        Route::post($old, 'process');
    }
    Route::get('/finance/payouts/staff', 'staffList')->name('payouts.staffList');
    Route::get('/finance/payouts/staff-claims', 'staffClaims')->name('payouts.staffClaims');
    Route::get('/finance/payouts/transaction-claims', 'transactionClaims')->name('payouts.transactionClaims');
    Route::get('/finance/payouts/recent', 'recentTransactions')->name('payouts.recentTransactions');
    Route::post('/finance/payouts', 'process')->name('payouts.process');
    Route::post('/finance/payouts/block', 'block')->name('payouts.block'); // new: Finance blocks an approved claim's payment
});
Route::middleware('auth')->post('/documents/upload', [DocumentUploadController::class, 'store'])->name('documents.upload');

// Module 13: payroll (Java: PayrollController, the signed-in user's own documents).
Route::middleware('auth')->controller(\App\Http\Controllers\PayrollController::class)->group(function () {
    Route::get('/Payroll', 'index')->name('payroll.index');
    foreach (['PayrollController', 'my-payroll', 'my_payroll', 'payroll.jsp'] as $old) {
        Route::get($old, 'index');
    }
    // The Java POST only redirects here (uploads moved to /UploadPayslips).
    foreach (['Payroll', 'PayrollController', 'my-payroll', 'my_payroll'] as $old) {
        Route::post($old, fn () => redirect()->route('payroll.index'));
    }
});

// Module 13: payslip and EA form distribution (Java: UploadPayslipController). Access is checked in the controller.
Route::controller(\App\Http\Controllers\Admin\PayslipController::class)->group(function () {
    Route::get('/UploadPayslips', 'index')->name('admin.payslips.index');
    Route::post('/UploadPayslips', 'store')->name('admin.payslips.store');
    foreach (['UploadPayslipController', 'admin/upload-payslips'] as $old) {
        Route::get($old, 'index');
        Route::post($old, 'store');
    }
    Route::get('/upload_payslips.jsp', 'index');
    Route::get('/admin/upload_payslips.jsp', 'index');
});

// Module 14: HR employee directory and IC/CV viewer. The controllers check the login and who may view.
Route::controller(\App\Http\Controllers\HrDirectoryController::class)->group(function () {
    Route::get('/HrDirectory', 'index')->name('hr.directory');
    foreach (['HrDirectoryController', 'EmployeeDirectory', 'EmployeeDirectoryController', 'hr_directory.jsp'] as $old) {
        Route::get($old, 'index');
    }
    Route::get('/HrDirectory/profile', 'profile')->name('hr.directory.profile');
    Route::get('/HrDirectory/pdf', 'exportPdf')->name('hr.directory.pdf');
});
Route::get('/hr/documents/view/{rest?}', [\App\Http\Controllers\DocumentViewController::class, 'show'])
    ->where('rest', '.*')->name('hr.documents.view');

// Placeholders until their modules are converted.
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard.jsp', [\App\Http\Controllers\DashboardController::class, 'index']);
});

// Module 3: profile (Java: ProfileController) and onboarding (Java: OnboardingController).
// Paths are case sensitive, so each casing the Java app maps is listed.
Route::middleware('auth')->group(function () {
    Route::controller(ProfileController::class)->group(function () {
        Route::get('/profile', 'show')->name('profile.show');
        foreach (['Profile', 'ProfileServlet', 'profile.jsp'] as $old) {
            Route::get($old, 'show');
        }

        Route::post('/profile/assets', 'addAsset')->name('profile.assets.store');
        Route::post('/profile/statutory', 'updateStatutory')->name('profile.statutory.update');
        Route::post('/profile/statutory/request', 'requestStatutory')->name('profile.statutory.request');
        Route::post('/profile/contact', 'updateContact')->name('profile.contact.update');
        Route::post('/profile/bank', 'requestBank')->name('profile.bank.request');
        Route::post('/profile/statutory/cancel', 'cancelStatutory')->name('profile.statutory.cancel');
        Route::post('/profile/bank/cancel', 'cancelBank')->name('profile.bank.cancel');
    });

    Route::controller(OnboardingController::class)->group(function () {
        Route::get('/onboarding', 'show')->name('onboarding.show');
        foreach (['Onboarding', 'OnboardingServlet', 'onboarding.jsp', 'onboarding/onboarding.jsp'] as $old) {
            Route::get($old, 'show');
        }

        Route::post('/onboarding', 'complete')->name('onboarding.complete');
    });
});

Route::middleware('admin')->group(function () {
    // Module 12: My Profile of the signed-in admin: notification e-mail, password, authenticator app (new on request, 2026-12-28).
    Route::controller(\App\Http\Controllers\Admin\ProfileController::class)->prefix('admin/profile')->group(function () {
        Route::get('/', 'show')->name('admin.profile');
        Route::get('/{section}', 'show')->whereIn('section', array_keys(\App\Http\Controllers\Admin\ProfileController::SECTIONS))->name('admin.profile.section');
        Route::post('/email', 'email')->name('admin.profile.email');
        Route::post('/password', 'password')->name('admin.profile.password');
        Route::post('/authenticator', 'moveAuthenticator')->name('admin.profile.authenticator');
        Route::post('/authenticator/confirm', 'confirmAuthenticator')->name('admin.profile.authenticator.confirm');
        Route::post('/authenticator/cancel', 'cancelAuthenticator')->name('admin.profile.authenticator.cancel');
    });

    // Module 12: admin console (Java: AdminDashboardController, /admin/dashboard).
    Route::controller(\App\Http\Controllers\Admin\DashboardController::class)->prefix('admin')->group(function () {
        Route::get('/dashboard', 'index')->name('admin.dashboard');
        Route::post('/dashboard', 'legacy')->name('admin.dashboard.legacy');
        Route::post('/dashboard/status', 'setStatus')->name('admin.users.status');
        Route::post('/dashboard/role', 'setRole')->name('admin.users.role');
        Route::post('/dashboard/ceo/approve', 'approveCeo')->name('admin.dashboard.ceo.approve');
        Route::post('/dashboard/ceo/reject', 'rejectCeo')->name('admin.dashboard.ceo.reject');
    });

    // Module 8b: admin approvals and audit amendments (Java: AdminApprovalsController, admin/approvals.jsp).
    Route::controller(AdminApprovalController::class)->prefix('admin')->name('admin.approvals.')->group(function () {
        Route::get('/approvals', 'index')->name('index');
        foreach (['ceo-approvals', 'audit-amendments', 'audit'] as $old) {
            Route::get('/'.$old, 'index');
        }
        Route::post('/approvals', 'legacy')->name('legacy');
        Route::post('/approvals/ceo/approve', 'approveCeo')->name('ceo.approve');
        Route::post('/approvals/ceo/reject', 'rejectCeo')->name('ceo.reject');
        Route::post('/approvals/activity/amend', 'amendActivity')->name('activity.amend');
        Route::post('/approvals/leave/amend', 'amendLeave')->name('leave.amend');
        Route::post('/approvals/claim/amend', 'amendClaim')->name('claim.amend');
        Route::post('/approvals/statutory/approve', 'approveStatutory')->name('statutory.approve');
        Route::post('/approvals/statutory/reject', 'rejectStatutory')->name('statutory.reject');
        Route::post('/approvals/bank/approve', 'approveBank')->name('bank.approve');
        Route::post('/approvals/bank/reject', 'rejectBank')->name('bank.reject');
        Route::post('/approvals/attendance/approve', 'approveAttendance')->name('attendance.approve');
        Route::post('/approvals/attendance/reject', 'rejectAttendance')->name('attendance.reject');
        Route::post('/approvals/attendance/amend', 'amendAttendance')->name('attendance.amend');
        // New (2026-12-29, B6): the Superadmin decides requests to cancel approved leave.
        Route::post('/approvals/cancellation/approve', 'approveCancellation')->name('cancellation.approve');
        Route::post('/approvals/cancellation/reject', 'rejectCancellation')->name('cancellation.reject');
    });
});

// Module 17: Superadmin global history and reports (Java: SuperadminHistoryController). Access is checked in the controller.
Route::get('/superadmin/history', [\App\Http\Controllers\Admin\HistoryController::class, 'index'])->name('admin.history');
foreach (['/admin/history', '/SuperadminHistory', '/superadmin_history.jsp', '/admin/superadmin_history.jsp'] as $old) {
    Route::get($old, [\App\Http\Controllers\Admin\HistoryController::class, 'index']);
}

// Module 19: Manage Leave (public holidays, staff quotas) and balance maintenance. Access is checked in the controllers.
Route::get('/admin/manage-leave', [\App\Http\Controllers\Admin\ManageLeaveController::class, 'index'])->name('admin.leave.manage');
Route::post('/admin/manage-leave', [\App\Http\Controllers\Admin\ManageLeaveController::class, 'update'])->name('admin.leave.manage.update');
Route::get('/admin/leave-balance', [\App\Http\Controllers\Admin\LeaveBalanceController::class, 'index'])->name('admin.leave.balance');
Route::post('/admin/leave-balance', [\App\Http\Controllers\Admin\LeaveBalanceController::class, 'run'])->name('admin.leave.balance.run');

// Module 18: performance summary (Java: AdminPerformanceController) and AI insights (Java: AIInsightsController).
// Access is checked in the controllers, which answer with JSON errors on the /api routes.
Route::get('/admin/performance', [\App\Http\Controllers\Admin\PerformanceController::class, 'index'])->name('admin.performance');
Route::get('/admin/performance_dashboard.jsp', [\App\Http\Controllers\Admin\PerformanceController::class, 'index']);
Route::get('/api/admin/performance', [\App\Http\Controllers\Admin\PerformanceController::class, 'data'])->name('admin.performance.data');
foreach (['/api/ai-analytics', '/team/ai-insights', '/ai-insights', '/analytics'] as $i => $uri) {
    $show = Route::get($uri, [\App\Http\Controllers\AiInsightController::class, 'show']);
    $refresh = Route::post($uri, [\App\Http\Controllers\AiInsightController::class, 'refresh']);
    if ($i === 0) {
        $show->name('ai.insights');
        $refresh->name('ai.insights.refresh');
    }
}
