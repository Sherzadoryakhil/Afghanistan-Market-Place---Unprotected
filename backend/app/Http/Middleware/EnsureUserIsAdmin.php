<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role check for administrator routes (REQ-29, REQ-32, BR-4).
 *
 * Must run AFTER 'auth:sanctum' (who are you?) and 'active' (is your account
 * allowed?). The role is read from the database on every request, so a user
 * whose role changes loses admin access immediately.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'admin') {
            // Evidence for the security phase: who tried to reach admin routes.
            ActivityLog::create([
                'user_id' => $user?->id,
                'action' => 'admin_access_denied',
                'subject_type' => 'route',
                'subject_id' => null,
                'ip_address' => $request->ip(),
            ]);

            // 403: we know who you are, but you are not allowed.
            return response()->json([
                'message' => 'You do not have permission to access this resource.',
            ], 403);
        }

        return $next($request);
    }
}
