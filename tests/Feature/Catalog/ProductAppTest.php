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

    public function test_index_filters_by_is_featured(): void
    {
        $featured = Product::factory()->create([
            'status' => ProductStatus::Published,
            'is_featured' => true,
        ]);

        Product::factory()->create([
            'status' => ProductStatus::Published,
            'is_featured' => false,
        ]);

        $this->getJson(self::PRODUCTS_ENDPOINT.'?is_featured=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', $featured->slug);
    }

    public function test_index_orders_by_whitelisted_field(): void
    {
        $cheap = Product::factory()->create([
            'status' => ProductStatus::Published,
            'price' => 10,
        ]);

        $expensive = Product::factory()->create([
            'status' => ProductStatus::Published,
            'price' => 50,
        ]);

        $this->getJson(self::PRODUCTS_ENDPOINT.'?'.http_build_query(['order' => ['price' => 'asc']]))
            ->assertOk()
            ->assertJsonPath('data.0.slug', $cheap->slug);

        $this->getJson(self::PRODUCTS_ENDPOINT.'?'.http_build_query(['order' => ['price' => 'desc']]))
            ->assertOk()
            ->assertJsonPath('data.0.slug', $expensive->slug);
    }

    public function test_index_ignores_non_whitelisted_filters_and_sort(): void
    {
        $published = Product::factory()->create(['status' => ProductStatus::Published]);

        Product::factory()->create(['status' => ProductStatus::Draft]);

        $this->getJson(self::PRODUCTS_ENDPOINT.'?'.http_build_query([
            'status' => ProductStatus::Draft->value,
            'order' => ['status' => 'desc'],
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', $published->slug);
    }

    public function test_index_can_disable_pagination(): void
    {
        Product::factory()->count(3)->create(['status' => ProductStatus::Published]);

        $this->getJson(self::PRODUCTS_ENDPOINT.'?pagination=false&per_page=1')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonMissingPath('meta');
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
