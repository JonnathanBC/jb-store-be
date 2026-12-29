<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Resources\CategoryResource;
use App\Modules\Catalog\Models\Category;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class CategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $categories = Category::query()
            ->active()
            ->whereNull('parent_id')
            ->with([
                'children' => fn ($q) => $q->active()->orderBy('position')->orderBy('name'),
            ])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    public function show(string $slug): CategoryResource
    {
        $category = Category::query()
            ->active()
            ->where('slug', $slug)
            ->with([
                'parent' => fn ($q) => $q->active(),
                'children' => fn ($q) => $q->active()->orderBy('position')->orderBy('name'),
            ])
            ->firstOrFail();

        return new CategoryResource($category);
    }
}
