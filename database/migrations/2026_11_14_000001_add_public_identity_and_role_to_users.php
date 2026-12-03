<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::table('users', function (Blueprint $table) {
            $table->string('public_id', 50)->nullable()->unique();
            $table->string('phone', 30)->nullable()->index();
            $table->string('role', 20)->default('customer')->index();
            $table->boolean('is_active')->default(true)->index();
        });
        DB::table('users')->whereNull('public_id')->orderBy('id')->chunkById(100, function ($users) {
            foreach ($users as $user) DB::table('users')->where('id',$user->id)->update(['public_id'=>'usr-'.\Illuminate\Support\Str::uuid()]);
        });
    }
    public function down(): void { Schema::table('users', function (Blueprint $table) { $table->dropColumn(['public_id','phone','role','is_active']); }); }
};
