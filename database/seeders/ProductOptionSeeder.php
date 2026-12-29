<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ProductOptionSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            ['name' => 'Color', 'code' => 'color', 'position' => 1],
            ['name' => 'Talla', 'code' => 'size', 'position' => 2],
        ];

        Product::query()
            ->select('id')
            ->chunkById(100, function ($products) use ($definitions): void {
                $now = now();
                $rows = [];

                foreach ($products as $product) {
                    foreach ($definitions as $definition) {
                        $rows[] = [
                            'product_id' => $product->id,
                            'name' => $definition['name'],
                            'code' => $definition['code'],
                            'position' => $definition['position'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if ($rows === []) {
                    return;
                }

                DB::table('product_options')->upsert(
                    $rows,
                    ['product_id', 'code'],
                    ['name', 'position', 'updated_at'],
                );
            });
    }
}
