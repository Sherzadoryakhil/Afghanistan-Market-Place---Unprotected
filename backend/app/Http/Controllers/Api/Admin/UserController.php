<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserStatusRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Validator;

/**
 * Administrator: manage users (REQ-21, REQ-24, BR-4).
 * The whole class sits behind auth:sanctum + active + admin (see routes).
 */
class UserController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * GET /api/admin/users?q=&status=&role=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = Validator::make($request->query(), [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,suspended,blocked'],
            'role' => ['nullable', 'in:user,admin'],
        ])->validate();

        $query = User::query()
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['role'] ?? null, fn ($q, $v) => $q->where('role', $v));

        if (! empty($filters['q'])) {
            // % and _ are LIKE wildcards: escape them so they match literally.
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']).'%';

            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }

        return AdminUserResource::collection(
            $query->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString()
        );
    }

    /**
     * GET /api/admin/users/{user}
     */
    public function show(User $user): AdminUserResource
    {
        return new AdminUserResource($user);
    }

    /**
     * PATCH /api/admin/users/{user}/status   (REQ-24)
     *
     * Rules (decision D-14):
     *  - an administrator cannot change their own status (no accidental lock-out);
     *  - an administrator's status cannot be changed through the API at all.
     *    Administrators are managed only from the command line (D-8), so a
     *    hijacked admin session cannot block the other administrators.
     *
     * The change takes effect on the user's very next request, because the
     * "active" middleware reads the status from the database every time.
     */
    public function updateStatus(UpdateUserStatusRequest $request, User $user): AdminUserResource
    {
        $admin = $request->user();

        abort_if($user->id === $admin->id, 403, 'You cannot change your own status.');
        abort_if($user->role === 'admin', 403, 'The status of an administrator cannot be changed here.');

        $new = $request->validated('status');

        if ($user->status !== $new) {
            // status is not mass-assignable; this is trusted server code.
            $user->forceFill(['status' => $new])->save();

            ActivityLog::create([
                'user_id' => $admin->id,
                'action' => 'admin_user_'.($new === 'active' ? 'activated' : $new),
                'subject_type' => 'user',
                'subject_id' => $user->id,
                'ip_address' => $request->ip(),
            ]);
        }

        return new AdminUserResource($user->refresh());
    }
}
