<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('slug', 160)->unique();
            $table->string('name', 200);
            $table->text('description');
            $table->string('brand', 120)->nullable();
            $table->string('condition', 20)->default('new');
            $table->string('status', 20)->default('draft');
            $table->boolean('is_featured')->default(false);

            // Campos desnormalizados a partir das variantes (ver RecalculateProductSummary).
            $table->unsignedBigInteger('price_amount')->default(0);
            $table->unsignedBigInteger('compare_at_amount')->nullable();
            $table->char('currency', 3)->default('AOA');
            $table->unsignedInteger('stock_total')->default(0);

            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'category_id']);
            $table->index(['status', 'published_at']);
            $table->index('price_amount');
            $table->index('sold_count');
            $table->index('is_featured');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
