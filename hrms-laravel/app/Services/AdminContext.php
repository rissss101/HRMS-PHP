<?php

namespace App\Services;

use App\Models\SuperAdmin;
use Illuminate\Support\Facades\Auth;

// Replaces: the "adminSession" session attribute of the Java app.
class AdminContext
{
    /** Set when a superadmin signs in through the staff login (AuthController.handleLogin). */
    public const VIA_STAFF = 'admin_via_staff';

    /**
     * The signed-in admin, or null. For a superadmin who used the staff login this
     * is an unsaved object built from the users row, as in Java. Its id is then a
     * users.id, not a super_admins.id.
     */
    public function current(): ?SuperAdmin
    {
        if (session(self::VIA_STAFF) && ($user = Auth::guard('web')->user())) {
            return (new SuperAdmin)->forceFill([
                'id' => $user->id,
                'username' => $user->full_name,
                'email' => $user->email,
                'admin_role' => 'Superadmin',
            ]);
        }

        return Auth::guard('admin')->user();
    }
}
