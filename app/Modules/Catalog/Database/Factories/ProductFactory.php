<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\Factories;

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
        $name = fake()->unique()->words(3, true);

        return [
            'sku' => 'SKU-' . fake()->unique()->numerify('######'),
            'name' => Str::ucfirst($name),
            'slug' => Str::slug($name) . '-' . fake()->unique()->numberBetween(100, 9999),
            'description' => fake()->text(200),
            'image_path' => 'products/placeholder.webp',
            'stock' => fake()->numberBetween(0, 20),
            'base_price' => fake()->randomFloat(2, 5, 100),
            'price' => fake()->randomFloat(2, 5, 1000),
        ];
    }

    public function withDownloadedImage(): static
    {
        return $this->state(fn (): array => [
            'image_path' => self::downloadImage(),
        ]);
    }
}
