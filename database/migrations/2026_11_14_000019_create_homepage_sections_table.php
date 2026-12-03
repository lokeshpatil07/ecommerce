<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('homepage_sections', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('key', 80)->unique(); // bestsellers, new-arrivals, trending, etc.
            $table->string('title', 150);
            $table->string('subtitle', 255)->nullable();
            $table->integer('product_count')->default(8);
            $table->integer('display_order')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->string('filter_type', 50)->default('tag'); // tag, category, campaign
            $table->string('filter_value', 150)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_sections');
    }
};

