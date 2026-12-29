<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Resources;

use App\Modules\Catalog\Enums\ProductStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

final class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description ?? null,
            'image_path' => $this->image_path ?? null,
            'stock' => $this->stock,
            'base_price' => $this->base_price ?? null,
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'price' => $this->price ?? null,
            // Ajusta o quita estos campos según las columnas reales de tu tabla products
            'product_options' => ProductOptionResource::collection($this->whenLoaded('product_options')),
        ];
    }
}
