<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('brands', function(Blueprint $t){ $t->id(); $t->string('public_id',50)->unique(); $t->string('name')->unique(); $t->string('slug')->unique(); $t->string('logo')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps(); }); } public function down(): void { Schema::dropIfExists('brands'); } };
