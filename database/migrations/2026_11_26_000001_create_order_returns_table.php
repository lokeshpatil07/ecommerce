<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 50)->unique();
            $table->string('return_number', 50)->unique(); // RET-SON-######
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Statuses: requested, approved, rejected, pickup_scheduled, in_transit, received, qc_passed, qc_failed, refunded, cancelled
            $table->string('status', 30)->default('requested');

            $table->json('items'); // [{productId, variantId, productName, quantity, price, refundAmount}]
            $table->string('reason', 100);
            $table->text('customer_notes')->nullable();
            $table->json('images')->nullable();

            // For COD order refunds
            $table->json('bank_details')->nullable(); // {accountNumber, ifsc, accountHolder, upiId}

            // Shiprocket Reverse Logistics
            $table->string('shiprocket_return_order_id')->nullable();
            $table->string('shiprocket_return_shipment_id')->nullable();
            $table->string('reverse_awb_code')->nullable();
            $table->string('reverse_courier_name')->nullable();
            $table->timestamp('pickup_scheduled_date')->nullable();

            // Financial & Refund metadata
            $table->decimal('refund_amount', 10, 2);
            $table->string('refund_method', 30)->nullable(); // razorpay_gateway, bank_transfer, upi_transfer, store_credit
            $table->string('refund_id', 100)->nullable();
            $table->timestamp('refunded_at')->nullable();

            // QC and admin moderation
            $table->string('qc_status', 30)->nullable(); // pending, passed, failed
            $table->text('qc_notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_returns');
    }
};
