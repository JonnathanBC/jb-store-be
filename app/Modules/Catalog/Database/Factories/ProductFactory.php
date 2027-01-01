<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\Factories;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
final class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(3, true));
        $basePrice = fake()->randomFloat(2, 5, 40);
        $price = round($basePrice * fake()->randomFloat(2, 1.2, 2.0), 2);

        return [
            'id' => (string) Str::uuid(),
            'sku' => strtoupper(fake()->unique()->bothify('PRD-####-??')),
            'name' => $name,
            'slug' => Str::slug($name) . '-' . fake()->unique()->numberBetween(100, 999),
            'description' => fake()->optional()->sentence(12),
            'image_path' => null,
            'is_featured' => fake()->boolean(20),
            'stock' => 0,
            'base_price' => $basePrice,
            'price' => $price,
            'status' => fake()->randomElement(ProductStatus::cases()),
        ];
    }

    public function withDownloadedImage(): static
    {
        return $this->state(fn (): array => [
            'image_path' => self::downloadImage(),
        ]);
    }
}
