<?php

namespace App\Http\Controllers;

use App\Services\AdminContext;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Replaces: hrms-java/.../controller/NotificationController.java and NotificationAcknowledgeController.java
// JSON keys are the Java ones (camelCase), so existing JS keeps working.
class NotificationController extends Controller
{
    private const ID_PARAMETERS = ['id', 'notification_id', 'amendment_id', 'notificationId', 'amendmentId'];

    public function __construct(private NotificationService $notifications) {}

    public function index(): JsonResponse
    {
        $user = Auth::guard('web')->user();

        if (! $user) {
            return $this->unauthorized();
        }

        return response()->json([
            'success' => true,
            'unreadCount' => $this->notifications->unreadCount($user->id),
            'notifications' => $this->notifications->recent($user->id)->map(fn ($n) => [
                'id' => $n->id,
                'type' => (string) $n->type,
                'title' => (string) $n->title,
                'message' => (string) $n->message,
                'isRead' => $n->is_read,
                'createdAt' => $n->created_at?->format('Y-m-d H:i:s.0') ?? '',
            ])->values(),
        ]);
    }

    /** With a numeric id marks that one, otherwise all. */
    public function markRead(Request $request): JsonResponse
    {
        $user = Auth::guard('web')->user();

        if (! $user) {
            return $this->unauthorized();
        }

        $id = $this->integer($request->input('id'));
        $ok = true;

        if ($id !== null) {
            $ok = $this->notifications->markAsRead($id, $user->id);
        } else {
            $this->notifications->markAllAsRead($user->id);
        }

        return response()->json(['success' => $ok, 'unreadCount' => $this->notifications->unreadCount($user->id)]);
    }

    public function acknowledge(Request $request, AdminContext $admins): JsonResponse
    {
        $user = Auth::guard('web')->user();

        if (! $user && ! $admins->current()) {
            return $this->unauthorized();
        }

        $value = null;

        foreach (self::ID_PARAMETERS as $name) {
            $candidate = $request->input($name);

            if (is_string($candidate) || is_int($candidate)) {
                $value = trim((string) $candidate);

                if ($value !== '') {
                    break;
                }
            }
        }

        if ($value === null || $value === '') {
            return response()->json(['success' => false, 'error' => 'Missing ID parameter'], 400);
        }

        $id = $this->integer($value);

        if ($id === null) {
            return response()->json(['success' => false, 'error' => 'Invalid ID format'], 400);
        }

        $this->notifications->acknowledge($id, $user?->id);

        return response()->json(['success' => true, 'id' => $id]);
    }

    /** Java's Integer.parseInt: a whole number in int range, or null. */
    private function integer(mixed $value): ?int
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if (! preg_match('/^[+-]?\d{1,10}$/', $value) || abs((int) $value) > 2147483647) {
            return null;
        }

        return (int) $value;
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
    }
}
