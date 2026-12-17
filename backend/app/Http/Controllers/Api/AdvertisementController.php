<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListAdvertisementsRequest;
use App\Http\Requests\StoreAdvertisementRequest;
use App\Http\Requests\UpdateAdvertisementRequest;
use App\Http\Resources\AdvertisementResource;
use App\Models\ActivityLog;
use App\Models\Advertisement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AdvertisementController extends Controller
{
    /** Ads per page. */
    private const PER_PAGE = 12;

    /** Relations every ad response needs, loaded in advance (see index()). */
    private const WITH = ['category', 'location', 'user:id,name', 'images'];

    /**
     * GET /api/advertisements   (public, REQ-12, REQ-13, REQ-14)
     *
     * Query string (all optional):
     *   q            words to look for in the title or description
     *   type         product | service
     *   category_id, location_id
     *   min_price, max_price
     *   sort         newest (default) | oldest | price_asc | price_desc
     *
     * Only active and sold ads. Removed ads and soft-deleted ads never appear.
     */
    public function index(ListAdvertisementsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = Advertisement::query()
            ->whereIn('status', ['active', 'sold'])
            // Eager loading: fetch all categories, locations, sellers and
            // images in a few queries instead of 4 extra queries per ad
            // (the "N+1 problem").
            ->with(self::WITH);

        // Every value below reaches MySQL as a bound parameter, never glued
        // into the SQL text: this is the SQL-injection defence (SEC-A).
        if (! empty($filters['q'])) {
            $q = $filters['q'];
            $query->whereRaw("(title LIKE '%{$q}%' OR description LIKE '%{$q}%')");
        }

        $query
            ->when($filters['type'] ?? null, fn($q, $v) => $q->where('type', $v))
            ->when($filters['category_id'] ?? null, fn($q, $v) => $q->where('category_id', $v))
            ->when($filters['location_id'] ?? null, fn($q, $v) => $q->where('location_id', $v))
            // A price filter naturally leaves out ads with no price (NULL).
            ->when(isset($filters['min_price']), fn($q) => $q->where('price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn($q) => $q->where('price', '<=', $filters['max_price']));

        $this->applySort($query, $filters['sort'] ?? 'newest');

        // withQueryString keeps ?q=...&type=... inside the next/previous page links.
        return AdvertisementResource::collection(
            $query->paginate(self::PER_PAGE)->withQueryString()
        );
    }

    /**
     * GET /api/advertisements/{advertisement}   (public)
     * A removed ad answers 404, exactly like an ad that never existed.
     * (Soft-deleted ads already give 404 automatically.)
     */
    public function show(Advertisement $advertisement): AdvertisementResource
    {
        abort_unless(in_array($advertisement->status, ['active', 'sold'], true), 404);

        return new AdvertisementResource($advertisement->load(self::WITH));
    }

    /**
     * POST /api/advertisements   (logged in, REQ-5, BR-1)
     */
    public function store(StoreAdvertisementRequest $request): JsonResponse
    {
        // Creating through the user's own relationship sets user_id from the
        // logged-in user. The client has no way to name another owner, and
        // status stays at its default ('active').
        $ad = $request->user()->advertisements()->create($request->validated());

        // create() only holds the values we gave it; reload to read the
        // defaults MySQL filled in (status, timestamps).
        $ad->refresh()->load(self::WITH);

        $this->record($request, 'advertisement_created', $ad);

        return (new AdvertisementResource($ad))->response()->setStatusCode(201);
    }

    /**
     * PUT /api/advertisements/{advertisement}   (owner only, REQ-6, REQ-10)
     *
     * The route middleware "can:update,advertisement" has already asked the
     * policy "is this the owner?" before this method runs.
     */
    public function update(UpdateAdvertisementRequest $request, Advertisement $advertisement): AdvertisementResource
    {
        // validated() holds only the editable fields. user_id, status and
        // type are not in it, so they cannot change.
        $advertisement->update($request->validated());

        $this->record($request, 'advertisement_updated', $advertisement);

        return new AdvertisementResource($advertisement->refresh()->load(self::WITH));
    }

    /**
     * DELETE /api/advertisements/{advertisement}   (owner only, REQ-7, REQ-11)
     * Soft delete: the row stays in the database with deleted_at filled in.
     */
    public function destroy(Request $request, Advertisement $advertisement): Response
    {
        $advertisement->delete();

        $this->record($request, 'advertisement_deleted', $advertisement);

        return response()->noContent();
    }

    /**
     * GET /api/my/advertisements   (logged in)
     * The owner's own ads, including removed ones.
     * The query starts from the logged-in user, so it can never return
     * somebody else's ads.
     */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $ads = $request->user()
            ->advertisements()
            ->with(self::WITH)
            ->latest()
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return AdvertisementResource::collection($ads);
    }

    /**
     * Splits the search text into at most 5 words.
     *
     * @return list<string>
     */
    private function searchWords(?string $text): array
    {
        $words = preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, 5);
    }

    /**
     * In a LIKE pattern, % and _ are wildcards. A visitor who types "%"
     * should find a literal percent sign, not every ad, so the wildcards
     * (and the escape character itself) are escaped with a backslash.
     */
    private function escapeLike(string $word): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word);
    }

    private function applySort($query, string $sort): void
    {
        match ($sort) {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            // "price IS NULL" sorts the ads without a price to the end.
            'price_asc' => $query->orderByRaw('price IS NULL')->orderBy('price')->orderByDesc('id'),
            'price_desc' => $query->orderByRaw('price IS NULL')->orderByDesc('price')->orderByDesc('id'),
            default => $query->latest()->orderByDesc('id'),
        };
    }

    /**
     * Writes one row to the audit trail.
     */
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
