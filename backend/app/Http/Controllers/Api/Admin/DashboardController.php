<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * GET /api/admin/stats   (decision D-2: "monitor the system")
     *
     * A small first version. Phase 13 extends the admin panel.
     */
    public function stats(): JsonResponse
    {
        // One query that counts users per status.
        $byStatus = User::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'data' => [
                'users' => [
                    'total' => (int) $byStatus->sum(),
                    'active' => (int) $byStatus->get('active', 0),
                    'suspended' => (int) $byStatus->get('suspended', 0),
                    'blocked' => (int) $byStatus->get('blocked', 0),
                ],
                'advertisements' => [
                    'total' => Advertisement::count(),
                ],
            ],
        ]);
    }
}
