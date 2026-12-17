<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListCategoriesRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    /**
     * GET /api/categories
     * Optional filter: GET /api/categories?type=product
     */
    public function index(ListCategoriesRequest $request): AnonymousResourceCollection
    {
        // validated() returns only data that passed the rules.
        $type = $request->validated('type');

        $categories = Category::query()
            ->when($type, fn ($query, $type) => $query->where('type', $type))
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }
}
