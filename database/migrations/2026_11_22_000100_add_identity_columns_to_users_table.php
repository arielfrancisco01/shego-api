<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('public_id', 26)->nullable()->unique()->after('id');
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('role', 20)->default('customer')->index()->after('password');
            $table->string('status', 20)->default('active')->index()->after('role');
            $table->string('locale', 10)->default('pt-AO')->after('status');
            $table->timestamp('last_login_at')->nullable()->after('locale');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['public_id', 'phone', 'role', 'status', 'locale', 'last_login_at']);
        });
    }
};
