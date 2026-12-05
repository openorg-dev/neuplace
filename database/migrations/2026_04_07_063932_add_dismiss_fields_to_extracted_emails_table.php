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
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->boolean('is_dismissed')->default(false)->after('engaged_at');
            $table->timestamp('dismissed_at')->nullable()->after('is_dismissed');
        });

        // 🚛 Data Migration: Transfer IDs from dismissed_updates to extracted_emails
        if (Schema::hasTable('dismissed_updates')) {
            \Illuminate\Support\Facades\DB::table('dismissed_updates')->get()->each(function ($dismissed) {
                \Illuminate\Support\Facades\DB::table('extracted_emails')
                    ->where('id', $dismissed->update_id)
                    ->update([
                        'is_dismissed' => true,
                        'dismissed_at' => $dismissed->created_at ?? now(),
                    ]);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropColumn(['is_dismissed', 'dismissed_at']);
        });
    }
};
