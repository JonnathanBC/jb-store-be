<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\seeders;

use App\Modules\Catalog\Models\Category;
use Illuminate\Database\Seeder;

final class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            [
                'name' => 'Ropa',
                'slug' => 'ropa',
                'position' => 1,
                'children' => [
                    ['name' => 'Camisetas', 'slug' => 'camisetas', 'position' => 1],
                    ['name' => 'Pantalones', 'slug' => 'pantalones', 'position' => 2],
                    ['name' => 'Buzos', 'slug' => 'buzos', 'position' => 3],
                    ['name' => 'Polos', 'slug' => 'polos', 'position' => 4],
                    ['name' => 'Casacas', 'slug' => 'casacas', 'position' => 5],
                ],
            ],
            [
                'name' => 'Calzado',
                'slug' => 'calzado',
                'position' => 2,
                'children' => [
                    ['name' => 'Zapatillas', 'slug' => 'zapatillas', 'position' => 1],
                    ['name' => 'Botas', 'slug' => 'botas', 'position' => 2],
                    ['name' => 'Mocasines', 'slug' => 'mocasines', 'position' => 3],
                    ['name' => 'Sandalias', 'slug' => 'sandalias', 'position' => 4],
                    ['name' => 'Botines', 'slug' => 'botines', 'position' => 5],
                ],
            ],
            [
                'name' => 'Electrónica',
                'slug' => 'electronica',
                'position' => 3,
                'children' => [
                    ['name' => 'Alexas', 'slug' => 'alexas', 'position' => 1],
                    ['name' => 'Fire Sticks', 'slug' => 'fire-sticks', 'position' => 2],
                    ['name' => 'Audífonos', 'slug' => 'audifonos', 'position' => 3],
                    ['name' => 'Cargadores', 'slug' => 'cargadores', 'position' => 4],
                    ['name' => 'Smartwatches', 'slug' => 'smartwatches', 'position' => 5],
                ],
            ],
            [
                'name' => 'Marroquinería',
                'slug' => 'marroquineria',
                'position' => 4,
                'children' => [
                    ['name' => 'Carteras', 'slug' => 'carteras', 'position' => 1],
                    ['name' => 'Bolsos', 'slug' => 'bolsos', 'position' => 2],
                    ['name' => 'Mochilas', 'slug' => 'mochilas', 'position' => 3],
                    ['name' => 'Bandoleras', 'slug' => 'bandoleras', 'position' => 4],
                    ['name' => 'Billeteras', 'slug' => 'billeteras', 'position' => 5],
                ],
            ],
        ];

        foreach ($tree as $node) {
            $parent = Category::query()->updateOrCreate(
                ['slug' => $node['slug']],
                [
                    'parent_id' => null,
                    'name' => $node['name'],
                    'position' => $node['position'],
                    'is_active' => true,
                ],
            );

            foreach ($node['children'] as $child) {
                Category::query()->updateOrCreate(
                    ['slug' => $child['slug']],
                    [
                        'parent_id' => $parent->id,
                        'name' => $child['name'],
                        'position' => $child['position'],
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
