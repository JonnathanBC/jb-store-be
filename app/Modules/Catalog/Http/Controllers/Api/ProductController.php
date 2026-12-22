<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Product;

class ProductController extends Controller
{
    public function index(): JsonResponse
    {
        $products = Product::query()
            ->orderByRaw('CASE WHEN COALESCE(stock, 0) > 0 THEN 0 ELSE 1 END ASC')
            ->latest()
            ->paginate(20);

        return response()->json($products);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json($product);
    }
}
