<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Database\Seeders\CategorySeeder;
use App\Modules\Catalog\Database\seeders\ProductOptionSeeder;
use App\Modules\Catalog\Database\seeders\ProductOptionValueSeeder;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;

use Illuminate\Support\Facades\Hash;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $attributes = User::factory()->raw([
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'test@example.com',
            'password' => Hash::make('password'),
        ]);

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            $attributes,
        );

        // factories
        Product::factory()->count(300)->create();

        // seeders
         $this->call([
            CategorySeeder::class,
            ProductOptionSeeder::class,
            ProductOptionValueSeeder::class,
        ]);
    }
}
