<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LocationController extends Controller
{
    /**
     * GET /api/locations
     */
    public function index(): AnonymousResourceCollection
    {
        $locations = Location::query()
            ->orderBy('province')
            ->get();

        return LocationResource::collection($locations);
    }
}
