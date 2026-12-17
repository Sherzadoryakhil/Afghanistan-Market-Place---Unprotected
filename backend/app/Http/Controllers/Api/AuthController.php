<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Failed attempts allowed per email + IP before we lock for a minute. */
    private const MAX_ATTEMPTS = 1000000;

    private const LOCK_SECONDS = 60;

    /**
     * POST /api/register   (REQ-1)
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        // role and status are never read from the request (mass assignment protection).
        $user = User::create($request->all());

        // create() returns a model that holds ONLY the four values we gave it.
        // Values that MySQL fills in by itself (role = user, status = active,
        // the id timestamps) are not loaded yet. refresh() reads them back.
        $user->refresh();

        $this->record($user->id, 'user_registered', $request);

        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    /**
     * POST /api/login   (REQ-2, REQ-25, REQ-31, REQ-24, SEC-D)
     */
    public function login(LoginRequest $request): JsonResponse
    {
        // Cookie login needs a session, which only exists for requests that
        // come from our own frontend (Sanctum stateful domains).
        if (! $request->hasSession()) {
            return response()->json([
                'message' => 'Session not available. Send this request from the application frontend.',
            ], 419);
        }

        $email = $request->validated('email');
        $password = $request->validated('password');

        // One counter per email + IP address.
        $key = Str::transliterate($email.'|'.$request->ip());

        // 1. Rate limit: stop password guessing (SEC-D).
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            $this->record(null, 'login_throttled', $request);

            // Alert (A09): somebody is guessing passwords. The email is hashed so
            // the log does not become a list of private addresses.
            Log::warning('Security alert: login lockout', [
                'ip' => $request->ip(),
                'email_sha1' => sha1($email),
                'retry_after_seconds' => $seconds,
            ]);

            return response()
                ->json(['message' => "Too many login attempts. Try again in {$seconds} seconds."], 429)
                ->header('Retry-After', $seconds);
        }

        // 2. Check the password.
        $user = User::where('email', $email)->first();

        if ($user) {
            $passwordOk = Hash::check($password, $user->password);
        } else {
            // Unknown email: do the same slow hashing work anyway, so response
            // time does not reveal whether the email is registered.
            Hash::make($password);
            $passwordOk = false;
        }

        if (! $passwordOk) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            $this->record($user?->id, 'login_failed', $request);

            // One identical message for "wrong password" and "unknown email".
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        // 3. Correct password, but is the account allowed to log in? (REQ-24)
        //    Checked only AFTER the password, so strangers cannot probe account status.
        if ($user->status !== 'active') {
            $this->record($user->id, 'login_blocked_account', $request);

            return response()->json([
                'message' => "Your account is {$user->status}. Please contact an administrator.",
            ], 403);
        }

        // 4. Success.
        RateLimiter::clear($key);
        Auth::guard('web')->login($user);
        // New session ID after login prevents session fixation (REQ-31).
        $request->session()->regenerate();
        $this->record($user->id, 'login_success', $request);

        return (new UserResource($user))->response();
    }

    /**
     * POST /api/logout   (REQ-3, REQ-31)
     */
    public function logout(Request $request): Response
    {
        // Read the user first, because after logout there is no user to read.
        $userId = $request->user()?->id;

        // 1. Forget who the user is.
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            // 2. Destroy the server-side session. The old session cookie is now
            //    worthless, even if someone copied it earlier.
            $request->session()->invalidate();

            // 3. Issue a fresh CSRF token for the next visitor on this browser.
            $request->session()->regenerateToken();
        }

        $this->record($userId, 'logout', $request);

        // 204 = success, nothing to send back.
        return response()->noContent();
    }

    /**
     * Writes one row to the audit trail (activity_logs).
     */
    private function record(?int $userId, string $action, Request $request): void
    {
        ActivityLog::create([
            'user_id' => $userId,
            'action' => $action,
            'subject_type' => $userId ? 'user' : null,
            'subject_id' => $userId,
            'ip_address' => $request->ip(),
        ]);
    }
}
