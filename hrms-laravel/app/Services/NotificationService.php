<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Replaces: hrms-java/.../dao/NotificationDAO.java
// (its runtime CREATE TABLE / ALTER TABLE is deliberately not ported)
class NotificationService
{
    public function create(int $userId, ?string $type, ?string $title, ?string $message): bool
    {
        if ($userId <= 0) {
            return false;
        }

        try {
            return Notification::insert([
                'user_id' => $userId,
                'type' => $type ?? 'GENERAL',
                'title' => $title ?? 'Notification',
                'message' => $message ?? '',
                'is_read' => 0,
                'is_acknowledged' => 0,
                'last_sent_at' => DB::raw('CURRENT_TIMESTAMP'),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            report($e); // as in Java, a failed notification never stops the action

            return false;
        }
    }

    /**
     * For the bell, which is on every staff page: the number of unread messages. Remembers the newest one, so that the next
     * sign-in clears it. The mark is kept in the cache: the table has no column for it, and it must outlive the session.
     */
    public function countShown(int $userId): int
    {
        $unread = $this->unread($userId);
        $newest = (int) $unread->max('id');

        if ($newest > (int) Cache::get($this->shownKey($userId))) {
            Cache::forever($this->shownKey($userId), $newest);
        }

        return $unread->count();
    }

    /**
     * New on request (28 Dec 2026), called at sign-in: messages of an earlier session are gone from the dashboard and
     * My Profile, as if they were closed. At sign-in and not at sign-out, because many sessions end without "Log Out".
     * A message that came while the person was away was never shown, so it stays. The bell list keeps them all.
     */
    public function clearShown(int $userId): void
    {
        try {
            $shown = (int) Cache::get($this->shownKey($userId));

            if ($shown > 0) {
                $this->unreadQuery($userId)->where('id', '<=', $shown)->update(['is_acknowledged' => 1, 'is_read' => 1]);
            }
        } catch (\Throwable $e) {
            report($e); // never stops the sign-in
        }
    }

    private function shownKey(int $userId): string
    {
        return 'notifications-shown.'.$userId;
    }

    /** Neither read nor dismissed, newest first (cards on the dashboard and My Profile). */
    public function unread(int $userId): Collection
    {
        return $this->unreadQuery($userId)->orderByDesc('id')->get();
    }

    /** The bell list: unread first, then by date. */
    public function recent(int $userId, int $limit = 15): Collection
    {
        return Notification::where('user_id', $userId)
            ->orderBy('is_read')->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit > 0 ? $limit : 15)
            ->get();
    }

    public function unreadCount(int $userId): int
    {
        return $this->unreadQuery($userId)->count();
    }

    public function lastOfType(int $userId, string $type): ?Notification
    {
        return Notification::where('user_id', $userId)->where('type', $type)->orderByDesc('id')->first();
    }

    public function updateLastSentAt(int $id): bool
    {
        return Notification::where('id', $id)->update(['last_sent_at' => DB::raw('CURRENT_TIMESTAMP'), 'is_read' => 0]) > 0;
    }

    public function markAsRead(int $id, int $userId): bool
    {
        // Matched rows, not changed rows: marking a read item again still succeeds, as in Java.
        $query = Notification::where('id', $id)->where('user_id', $userId);

        if (! (clone $query)->exists()) {
            return false;
        }

        $query->update(['is_read' => 1]);

        return true;
    }

    public function markAllAsRead(int $userId): void
    {
        Notification::where('user_id', $userId)->where('is_read', 0)->update(['is_read' => 1]);
    }

    /**
     * Dismisses a banner. A null user id means an admin, who may dismiss any.
     * Java also flags the bank and statutory request with the same id; that is kept,
     * but only for rows of the caller (B2).
     */
    public function acknowledge(int $id, ?int $userId): void
    {
        $own = fn ($query) => $query->where('id', $id)->when($userId !== null, fn ($q) => $q->where('user_id', $userId));

        $own(DB::table('notifications'))->update(['is_acknowledged' => 1, 'is_read' => 1]);
        $own(DB::table('bank_change_requests'))->update(['is_acknowledged' => 1]);
        $own(DB::table('statutory_change_requests'))->update(['is_acknowledged' => 1]);
    }

    private function unreadQuery(int $userId)
    {
        return Notification::where('user_id', $userId)->where('is_read', 0)->where('is_acknowledged', 0);
    }
}
