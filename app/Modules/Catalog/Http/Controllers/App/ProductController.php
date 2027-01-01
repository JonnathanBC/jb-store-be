<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Requests\ProductFilterRequest;
use App\Modules\Catalog\Http\Resources\ProductResource;
use App\Modules\Catalog\Models\Product;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(ProductFilterRequest $request): JsonResponse
    {
        $query = Product::query()
            ->published()
            ->with(['options' => fn ($query) => $query->orderBy('position')]);

        return $this->paginated(
            query: $query,
            request: $request,
            sortable: ['name', 'price', 'base_price', 'created_at', 'updated_at'],
            resource: ProductResource::class,
            filterable: [
                'is_featured' => fn (Builder $query, mixed $value) => $query->where('is_featured', (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN)),
                'search' => fn (Builder $query, string $value) => $query->where('name', 'like', "%{$value}%"),
                'category_id' => fn (Builder $query, mixed $value) => $query->whereHas('categories', fn (Builder $categories) => $categories->whereKey($value)),
                'min_price' => fn (Builder $query, mixed $value) => $query->where('price', '>=', $value),
                'max_price' => fn (Builder $query, mixed $value) => $query->where('price', '<=', $value),
            ],
        );
    }

    public function show(Product $product): ProductResource
    {
        $product = Product::query()
            ->published()
            ->with([
                'categories' => fn ($q) => $q->where('is_active', true)->orderBy('position'),
                'options' => fn ($q) => $q->orderBy('position'),
                'options.values' => fn ($q) => $q->orderBy('id'),
            ])
            ->firstOrFail();

        return new ProductResource($product);
    }
}
