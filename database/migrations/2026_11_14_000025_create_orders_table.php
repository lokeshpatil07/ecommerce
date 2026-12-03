<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('order_number', 50)->unique(); // SON-######
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount_total', 10, 2)->default(0);
            $table->decimal('shipping_fee', 10, 2)->default(0);
            $table->decimal('gift_box_fee', 10, 2)->default(0);
            $table->decimal('grand_total', 10, 2);
            $table->string('coupon_applied', 50)->nullable();
            $table->json('shipping_address');
            $table->string('payment_method', 30)->default('razorpay'); // razorpay, cod, upi
            $table->string('payment_status', 30)->default('pending'); // pending, paid, failed
            $table->string('order_status', 30)->default('placed'); // placed, confirmed, processing, shipped, delivered, cancelled
            $table->string('tracking_number', 100)->nullable();
            $table->json('payment_details')->nullable();
            $table->string('idempotency_key', 100)->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

