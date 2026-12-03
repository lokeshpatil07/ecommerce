<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('is_active');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('idempotency_hash', 64)->nullable()->after('idempotency_key');
            $table->timestamp('stock_reserved_at')->nullable()->after('idempotency_hash');
            $table->timestamp('stock_released_at')->nullable()->after('stock_reserved_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_login_at', 'last_login_ip']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['idempotency_hash', 'stock_reserved_at', 'stock_released_at']);
        });
    }
};
