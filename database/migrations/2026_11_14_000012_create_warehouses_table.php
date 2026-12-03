<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('warehouses', function(Blueprint $t){ $t->id(); $t->string('public_id',50)->unique(); $t->string('name'); $t->string('code')->unique(); $t->json('address')->nullable(); $t->boolean('is_default')->default(false); $t->boolean('is_active')->default(true); $t->timestamps(); }); } public function down(): void { Schema::dropIfExists('warehouses'); } };
