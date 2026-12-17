<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Liga vendedores às lojas. Um utilizador pode gerir várias lojas;
        // uma loja pode ter vários gestores (dono + colaboradores).
        Schema::create('store_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('owner'); // owner | staff
            $table->timestamps();

            $table->unique(['user_id', 'store_id']);
            $table->index(['store_id']);
        });

        // Papel "seller" para o role dos utilizadores (além de customer/courier/support/admin).
        // Mantém-se o papel "admin" para a área de administração.
    }

    public function down(): void
    {
        Schema::dropIfExists('store_user');
    }
};
