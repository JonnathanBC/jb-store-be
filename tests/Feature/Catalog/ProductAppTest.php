<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProductAppTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCTS_ENDPOINT = '/api/v1/products';

    public function test_index_returns_only_published_products(): void
    {
        $published = Product::factory()->create(['status' => ProductStatus::Published]);

        Product::factory()->create(['status' => ProductStatus::Draft]);
        Product::factory()->create(['status' => ProductStatus::Archived]);

        $response = $this->getJson(self::PRODUCTS_ENDPOINT);

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', $published->slug);
    }

    public function test_show_returns_published_product_with_ordered_options(): void
    {
        $product = Product::factory()->create(['status' => ProductStatus::Published]);

        $product->options()->createMany([
            ['name' => 'Talla', 'code' => 'size', 'position' => 2],
            ['name' => 'Color', 'code' => 'color', 'position' => 1],
        ]);

        $response = $this->getJson(self::PRODUCTS_ENDPOINT."/{$product->slug}");

        $response
            ->assertOk()
            ->assertJsonPath('data.slug', $product->slug)
            ->assertJsonPath('data.status', ProductStatus::Published->value)
            ->assertJsonPath('data.options.0.code', 'color')
            ->assertJsonPath('data.options.1.code', 'size');
    }

    public function test_show_returns_404_for_draft_product(): void
    {
        $draft = Product::factory()->create(['status' => ProductStatus::Draft]);

        $this->getJson(self::PRODUCTS_ENDPOINT."/{$draft->slug}")
            ->assertNotFound();
    }
}
