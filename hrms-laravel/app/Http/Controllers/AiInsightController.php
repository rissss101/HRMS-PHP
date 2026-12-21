<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Services\AdminContext;
use App\Services\AiInsightService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Throwable;

// Replaces: hrms-java/.../controller/AIInsightsController.java. JSON keys are the same as in Java.
class AiInsightController extends Controller
{
    use ReadsParameters;

    public function __construct(private AiInsightService $insights, private AdminContext $admins) {}

    public function show(Request $request): JsonResponse
    {
        return $this->handle($request, in_array(strtolower((string) $this->param($request, 'refresh')), ['true', '1'], true));
    }

    public function refresh(Request $request): JsonResponse
    {
        return $this->handle($request, true);
    }

    private function handle(Request $request, bool $forceRefresh): JsonResponse
    {
        $user = Auth::guard('web')->user();
        $admin = $this->admins->current();

        if (! $user && ! $admin) {
            return $this->json(['error' => 'Session expired. Please log in.'], 401);
        }

        // B86: an admin login without a staff account is nobody in `users`; its super_admins id is never used as a staff id
        $userId = (int) ($user?->id ?? 0);
        $role = $user ? strtolower(trim((string) $user->roleName())) : 'super admin';
        $isSuperAdmin = $admin !== null || $user?->isSuperadmin() || in_array($role, ['super admin', 'superadmin', 'app admin'], true);
        $isManager = $isSuperAdmin
            || in_array($role, ['ceo', 'boss', 'ceo/boss', 'boss/supervisor', 'hod', 'supervisor'], true)
            || (int) $user?->role_id === 2;
        // Supervisors and HODs are limited to their direct reports (P10). The CEO tier matches the Team page.
        $orgWide = $isSuperAdmin || in_array($role, ['ceo', 'boss', 'ceo/boss', 'boss/supervisor'], true);

        $targetUserId = $userId;
        $self = true;

        if ($isManager && strcasecmp((string) $this->param($request, 'mode'), 'self') !== 0) {
            $target = null;
            foreach (['target_user_id', 'targetUserId', 'userId', 'employeeId', 'empId', 'id'] as $name) {
                $value = trim((string) $this->param($request, $name));
                if ($value !== '') {
                    $target = $value;
                    break;
                }
            }
            if ($target !== null) {
                if (! preg_match('/^[+-]?\d{1,9}$/', $target)) {
                    return $this->json(['error' => 'Invalid target employee ID.'], 400);
                }
                $targetUserId = (int) $target;
                $self = false;
            }
        }
        // Staff: any target in the request is ignored
        if ($self && $user === null) {
            return $this->json(['error' => 'Self-analysis needs a staff account. Please select an employee instead.'], 400);
        }

        $fromCache = ! $forceRefresh && $this->insights->cachedToday($targetUserId, $self) !== null;

        try {
            $insight = $this->insights->insight($userId, $targetUserId, $orgWide, $forceRefresh, $self);
        } catch (AuthorizationException $e) {
            return $this->json(['error' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            report($e);

            // B13: Java answered with invented scores here; now the failure is reported as a failure
            return $this->json(['error' => 'AI service is temporarily unavailable. Please try again in a moment.'], 503);
        }

        return $this->json($insight + ['fromCache' => $fromCache]);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store'], JSON_PRESERVE_ZERO_FRACTION);
    }
}
