<?php

namespace App\Http\Controllers;

use App\Services\SessionIdentity;
use Illuminate\Http\JsonResponse;

// New on request (30 December 2026), no Java original: answers the stale-tab check of public/assets/js/session-guard.js.
class SessionIdentityController extends Controller
{
    public function show(SessionIdentity $identity): JsonResponse
    {
        $account = $identity->account();

        return response()->json([
            'account' => $identity->marker($account),
            'signedIn' => $account['home'] !== null,
            'name' => $account['name'],
            'home' => $account['home'] !== null ? route($account['home']) : null,
        ])->header('Cache-Control', 'no-store, private');
    }
}
