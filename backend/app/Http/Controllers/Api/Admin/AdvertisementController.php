<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RemoveAdvertisementRequest;
use App\Http\Resources\AdminAdvertisementResource;
use App\Models\ActivityLog;
use App\Models\Advertisement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Administrator: manage and moderate ads (REQ-22, REQ-23, BR-5).
 */
class AdvertisementController extends Controller
{
    private const PER_PAGE = 20;

    private const WITH = ['category', 'location', 'user:id,name,email,status'];

    /**
     * GET /api/admin/advertisements?q=&status=&type=
     * All statuses, including removed ads (the public list hides those).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = Validator::make($request->query(), [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,sold,removed'],
            'type' => ['nullable', 'in:product,service'],
        ])->validate();

        $query = Advertisement::query()
            ->with(self::WITH)
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v));

        if (! empty($filters['q'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']).'%';

            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('description', 'like', $like));
        }

        return AdminAdvertisementResource::collection(
            $query->latest()->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString()
        );
    }

    /**
     * POST /api/admin/advertisements/{advertisement}/remove   (REQ-23)
     * Hides the ad from the public. The row stays, with the reason.
     */
    public function remove(RemoveAdvertisementRequest $request, Advertisement $advertisement): AdminAdvertisementResource
    {
        if ($advertisement->status === 'removed') {
            throw ValidationException::withMessages(['advertisement' => ['This ad is already removed.']]);
        }

        // status and removed_reason are not mass-assignable; trusted server code.
        $advertisement->forceFill([
            'status' => 'removed',
            'removed_reason' => $request->validated('reason'),
        ])->save();

        $this->record($request, 'admin_ad_removed', $advertisement);

        return new AdminAdvertisementResource($advertisement->refresh()->load(self::WITH));
    }

    /**
     * POST /api/admin/advertisements/{advertisement}/restore
     * Undo a removal made by mistake.
     */
    public function restore(Request $request, Advertisement $advertisement): AdminAdvertisementResource
    {
        if ($advertisement->status !== 'removed') {
            throw ValidationException::withMessages(['advertisement' => ['This ad is not removed.']]);
        }

        $advertisement->forceFill(['status' => 'active', 'removed_reason' => null])->save();

        $this->record($request, 'admin_ad_restored', $advertisement);

        return new AdminAdvertisementResource($advertisement->refresh()->load(self::WITH));
    }

    private function record(Request $request, string $action, Advertisement $advertisement): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => 'advertisement',
            'subject_id' => $advertisement->id,
            'ip_address' => $request->ip(),
        ]);
    }
}
