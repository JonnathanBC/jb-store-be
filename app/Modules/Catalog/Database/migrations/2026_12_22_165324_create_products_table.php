<?php

use App\Modules\Catalog\Enums\ProductStatus;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('sku')->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->integer('stock')
                ->unsigned()
                ->default(0);
            $table->string('status', 20)
                ->default(ProductStatus::Draft->value)
                ->index();

            $table->decimal('base_price', 10, 2);
            $table->decimal('price', 10, 2);

            // relationships
            // $table->foreignId('category_id')->constrained('categories')->onDelete('cascade');
            // $table->foreignUuid('user_id')->constrained();

            // datetime
            $table->timestamps();
            $table->softDeletes();

            // indexes
            $table->index(['slug', 'price', 'is_featured']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
