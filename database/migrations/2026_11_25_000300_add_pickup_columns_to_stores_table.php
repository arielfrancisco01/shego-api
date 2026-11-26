<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Onde o entregador recolhe os produtos.
        Schema::table('stores', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('description');
            $table->string('pickup_address', 255)->nullable()->after('phone');
            $table->string('pickup_reference', 200)->nullable()->after('pickup_address');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['phone', 'pickup_address', 'pickup_reference']);
        });
    }
};
