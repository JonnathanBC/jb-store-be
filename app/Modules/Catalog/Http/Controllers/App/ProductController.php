<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Resources\ProductResource;
use App\Modules\Catalog\Models\Product;

use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(): JsonResponse
    {
        $products = Product::query()
            ->orderByRaw('CASE WHEN COALESCE(stock, 0) > 0 THEN 0 ELSE 1 END ASC')
            ->latest()
            ->paginate(20);

        return $this->success($products);
    }

    public function show(Product $product): ProductResource
    {
        $product = Product::query()
            ->published()
            ->with(['product_options' => fn ($query) => $query->orderBy('position')])
            ->firstOrFail();

        return new ProductResource($product);
    }
}
