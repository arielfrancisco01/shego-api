<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_hubs', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('slug', 120)->unique();
            $table->string('name', 160);
            $table->foreignId('province_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('stores', function (Blueprint $table) {
            // Nulo só para lojas antigas: sem polo ativo, a loja não vende.
            $table->foreignId('commercial_hub_id')->nullable()->after('id')->constrained('commercial_hubs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('commercial_hub_id');
        });
        Schema::dropIfExists('commercial_hubs');
    }
};
