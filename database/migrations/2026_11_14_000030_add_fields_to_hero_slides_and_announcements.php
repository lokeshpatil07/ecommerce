<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('hero_slides')) {
            Schema::table('hero_slides', function (Blueprint $table) {
                if (!Schema::hasColumn('hero_slides', 'badge_text')) {
                    $table->string('badge_text', 100)->nullable()->after('public_id');
                }
            });
        }

        if (Schema::hasTable('announcements')) {
            Schema::table('announcements', function (Blueprint $table) {
                if (!Schema::hasColumn('announcements', 'highlight_text')) {
                    $table->string('highlight_text', 100)->nullable()->after('public_id');
                }
                if (!Schema::hasColumn('announcements', 'link_text')) {
                    $table->string('link_text', 100)->nullable()->after('link');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hero_slides')) {
            Schema::table('hero_slides', function (Blueprint $table) {
                if (Schema::hasColumn('hero_slides', 'badge_text')) {
                    $table->dropColumn('badge_text');
                }
            });
        }

        if (Schema::hasTable('announcements')) {
            Schema::table('announcements', function (Blueprint $table) {
                if (Schema::hasColumn('announcements', 'highlight_text')) {
                    $table->dropColumn('highlight_text');
                }
                if (Schema::hasColumn('announcements', 'link_text')) {
                    $table->dropColumn('link_text');
                }
            });
        }
    }
};

