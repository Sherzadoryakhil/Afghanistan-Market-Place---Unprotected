<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Administrator: read the audit trail (decision D-2: "monitor the system").
 * Read only: there is no route to edit or delete log rows.
 */
class ActivityLogController extends Controller
{
    private const PER_PAGE = 50;

    /**
     * GET /api/admin/activity-logs?action=&user_id=
     */
    public function index(Request $request): JsonResponse
    {
        $filters = Validator::make($request->query(), [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'action' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $logs = ActivityLog::query()
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // One query for all the names on this page.
        $names = User::query()
            ->whereIn('id', $logs->pluck('user_id')->filter()->unique())
            ->pluck('name', 'id');

        return response()->json([
            'data' => $logs->getCollection()->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'user' => $log->user_id ? ['id' => $log->user_id, 'name' => $names->get($log->user_id)] : null,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at,
            ])->values(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }
}
