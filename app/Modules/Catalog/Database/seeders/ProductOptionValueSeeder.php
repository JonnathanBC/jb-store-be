<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\seeders;

use App\Modules\Catalog\Models\ProductOption;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ProductOptionValueSeeder extends Seeder
{
    public function run(): void
    {
        $presets = [
            'color' => [
                ['value' => 'Negro', 'code' => 'black', 'position' => 1],
                ['value' => 'Blanco', 'code' => 'white', 'position' => 2],
            ],
            'size' => [
                ['value' => 'Small', 'code' => 's', 'position' => 1],
                ['value' => 'Medium', 'code' => 'm', 'position' => 2],
                ['value' => 'Large', 'code' => 'l', 'position' => 3],
            ],
        ];

        ProductOption::query()
            ->select(['id', 'code'])
            ->whereIn('code', array_keys($presets))
            ->chunkById(200, function ($options) use ($presets): void {
                $now = now();
                $rows = [];

                foreach ($options as $option) {
                    $code = mb_strtolower(trim((string) $option->code));

                    foreach ($presets[$code] ?? [] as $item) {
                        $rows[] = [
                            'product_option_id' => $option->id,
                            'value' => $item['value'],
                            'code' => $item['code'],
                            'position' => $item['position'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if ($rows === []) {
                    return;
                }

                DB::table('product_option_values')->upsert(
                    $rows,
                    ['product_option_id', 'code'],
                    ['value', 'position', 'updated_at'],
                );
            });
    }
}
