<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            'base_price' => $this->base_price,
            'status' => $this->status,
            'price' => $this->price,
            'is_featured' => $this->is_featured,
            // Ajusta o quita estos campos según las columnas reales de tu tabla products
            'options' => ProductOptionResource::collection($this->whenLoaded('options')),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])),
        ];
    }
}
