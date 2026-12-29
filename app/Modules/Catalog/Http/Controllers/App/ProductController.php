<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Http\Resources\ProductResource;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{

    public function index(): AnonymousResourceCollection
    {
        $products = Product::query()
            ->published()
            ->with(['options' => fn ($query) => $query->orderBy('position')])
            ->paginate(15);

        return ProductResource::collection($products);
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
