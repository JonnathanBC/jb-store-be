<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\seeders;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $categories = [
            [
                'name' => 'Ropa',
                'slug' => 'ropa',
                'position' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Calzado',
                'slug' => 'calzado',
                'position' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Accesorios',
                'slug' => 'accesorios',
                'position' => 3,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        DB::table('categories')->upsert(
            $categories,
            ['slug'],
            ['name', 'position', 'is_active', 'updated_at']
        );

        $ropaId = Category::query()->where('slug', 'ropa')->value('id');

        if ($ropaId === null) {
            return;
        }

        // Vincula productos existentes sin duplicar filas en la pivote
        Product::query()
            ->select('id')
            ->chunkById(200, function ($products) use ($ropaId): void {
                $rows = [];

                foreach ($products as $product) {
                    $rows[] = [
                        'product_id' => $product->id,
                        'category_id' => $ropaId,
                    ];
                }

                if ($rows !== []) {
                    DB::table('category_product')->insertOrIgnore($rows);
                }
            });
    }
}
