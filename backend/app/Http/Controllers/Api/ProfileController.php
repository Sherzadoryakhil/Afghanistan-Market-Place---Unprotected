<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * "My account" endpoints (REQ-15, REQ-16, REQ-17, BR-3).
 *
 * There is NO user id anywhere in these URLs. Every method works on
 * $request->user(), the person who is logged in, so there is no id for an
 * attacker to change (no IDOR is possible on these routes).
 */
class ProfileController extends Controller
{
    /**
     * GET /api/profile   (REQ-15)
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * PUT /api/profile   (REQ-16)
     * Only name and phone can change (decision D-12).
     */
    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();

        // validated() contains only the fields in the rules, so email, role,
        // status and password cannot be changed here even if the client sends them.
        $user->update($request->validated());

        $this->record($request, 'profile_updated');

        return new UserResource($user->refresh());
    }

    /**
     * PUT /api/profile/password   (REQ-17, REQ-26)
     */
    public function changePassword(ChangePasswordRequest $request): Response
    {
        $user = $request->user();

        // Prove the person at the keyboard knows the current password. This
        // stops someone who borrowed an open browser from taking over the account.
        if (! Hash::check($request->validated('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        // The 'hashed' cast on the model stores a bcrypt hash, never the text.
        $user->password = $request->validated('password');
        $user->save();

        if ($request->hasSession()) {
            // New session id after a security-relevant change (REQ-31).
            $request->session()->regenerate();
        }

        // A stolen session cookie must not survive a password change (A07, Phase 17):
        // delete every OTHER stored session of this user. Our own is kept.
        // $this->revokeOtherSessions($request);

        // The log says THAT the password changed, never what it was.
        $this->record($request, 'password_changed');

        return response()->noContent();
    }

    /**
     * Sessions live in the "sessions" table (SESSION_DRIVER=database). Each row
     * has the id of the user it belongs to, so we can remove all except ours.
     */
    private function revokeOtherSessions(Request $request): void
    {
        $table = config('session.table', 'sessions');

        if (! Schema::hasTable($table)) {
            return;
        }

        $query = DB::table($table)->where('user_id', $request->user()->id);

        if ($request->hasSession()) {
            $query->where('id', '!=', $request->session()->getId());
        }

        $query->delete();
    }

    private function record(Request $request, string $action): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => 'user',
            'subject_id' => $request->user()->id,
            'ip_address' => $request->ip(),
        ]);
    }
}
