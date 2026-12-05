<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->decimal('intelligence_weight', 8, 2)->default(1.00)->after('is_favorite');
        });

        // 🚛 Data Migration: Transfer weights from source_preferences to user_source_settings
        if (Schema::hasTable('source_preferences')) {
            \Illuminate\Support\Facades\DB::table('source_preferences')->get()->each(function ($pref) {
                \Illuminate\Support\Facades\DB::table('user_source_settings')->updateOrInsert(
                    ['user_id' => $pref->user_id, 'source_id' => $pref->source_id],
                    ['intelligence_weight' => $pref->weight, 'updated_at' => now()]
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->dropColumn('intelligence_weight');
        });
    }
};
