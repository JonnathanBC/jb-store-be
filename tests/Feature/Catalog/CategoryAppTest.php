<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Modules\Catalog\Database\seeders\CategorySeeder;
use App\Modules\Catalog\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryAppTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORIES_ENDPOINT = '/api/v1/categories';

    public function test_index_returns_active_roots_ordered_with_active_children(): void
    {
        $ropa = Category::query()->create([
            'name' => 'Ropa',
            'slug' => 'ropa',
            'position' => 1,
            'is_active' => true,
        ]);

        Category::query()->create([
            'parent_id' => $ropa->id,
            'name' => 'Camisetas',
            'slug' => 'camisetas',
            'position' => 2,
            'is_active' => true,
        ]);

        Category::query()->create([
            'parent_id' => $ropa->id,
            'name' => 'Buzos',
            'slug' => 'buzos',
            'position' => 1,
            'is_active' => true,
        ]);

        Category::query()->create([
            'parent_id' => $ropa->id,
            'name' => 'Oculta',
            'slug' => 'oculta',
            'position' => 0,
            'is_active' => false,
        ]);

        Category::query()->create([
            'name' => 'Inactiva',
            'slug' => 'inactiva',
            'position' => 0,
            'is_active' => false,
        ]);

        $response = $this->getJson(self::CATEGORIES_ENDPOINT);

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'ropa')
            ->assertJsonCount(2, 'data.0.children')
            ->assertJsonPath('data.0.children.0.slug', 'buzos')
            ->assertJsonPath('data.0.children.1.slug', 'camisetas');
    }

    public function test_show_returns_category_by_slug_with_parent_and_children(): void
    {
        $marroquineria = Category::query()->create([
            'name' => 'Marroquinería',
            'slug' => 'marroquineria',
            'position' => 4,
            'is_active' => true,
        ]);

        $carteras = Category::query()->create([
            'parent_id' => $marroquineria->id,
            'name' => 'Carteras',
            'slug' => 'carteras',
            'position' => 1,
            'is_active' => true,
        ]);

        Category::query()->create([
            'parent_id' => $carteras->id,
            'name' => 'Tarjeteros',
            'slug' => 'tarjeteros',
            'position' => 1,
            'is_active' => true,
        ]);

        $response = $this->getJson(self::CATEGORIES_ENDPOINT.'/carteras');

        $response
            ->assertOk()
            ->assertJsonPath('data.slug', 'carteras')
            ->assertJsonPath('data.parent.slug', 'marroquineria')
            ->assertJsonPath('data.children.0.slug', 'tarjeteros');
    }

    public function test_show_returns_404_for_inactive_or_missing_slug(): void
    {
        Category::query()->create([
            'name' => 'Borrador',
            'slug' => 'borrador',
            'position' => 1,
            'is_active' => false,
        ]);

        $this->getJson(self::CATEGORIES_ENDPOINT.'/borrador')->assertNotFound();
        $this->getJson(self::CATEGORIES_ENDPOINT.'/no-existe')->assertNotFound();
    }

    public function test_seeder_populates_tree_idempotently(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(CategorySeeder::class);

        $this->assertSame(4, Category::query()->whereNull('parent_id')->count());
        $this->assertSame(20, Category::query()->whereNotNull('parent_id')->count());
        $this->assertSame(24, Category::query()->count());

        $marroquineria = Category::query()->where('slug', 'marroquineria')->firstOrFail();
        $this->assertSame(
            ['carteras', 'bolsos', 'mochilas', 'bandoleras', 'billeteras'],
            $marroquineria->children()->pluck('slug')->all(),
        );
    }
}
