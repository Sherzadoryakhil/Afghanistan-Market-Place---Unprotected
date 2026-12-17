<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on EVERY request of a logged-in user (REQ-24, REQ-28).
 *
 * The login endpoint checks the account status once. This middleware checks
 * it again on every later request, so an administrator who suspends a user
 * takes effect immediately, not only at the user's next login.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            $status = $user->status;

            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'request_blocked_inactive_account',
                'subject_type' => 'user',
                'subject_id' => $user->id,
                'ip_address' => $request->ip(),
            ]);

            // End the session: the suspended user is logged out everywhere
            // this browser session was used.
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => "Your account is {$status}. Please contact an administrator.",
            ], 403);
        }

        return $next($request);
    }
}
