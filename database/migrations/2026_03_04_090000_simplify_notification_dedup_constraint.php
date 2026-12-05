<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Cleanup duplicates: Keep the latest record for each (user_id, dedup_key), delete others.
        // This is necessary before adding the UNIQUE constraint.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('
        DELETE FROM user_notifications 
        WHERE id NOT IN (
          SELECT id FROM (
            SELECT MAX(id) as id
            FROM user_notifications 
            WHERE dedup_key IS NOT NULL 
            GROUP BY user_id, dedup_key
          ) AS latest
        )
        AND dedup_key IS NOT NULL
      ');
        } else {
            DB::statement('
        DELETE n1 FROM user_notifications n1
        INNER JOIN user_notifications n2 
        WHERE n1.id < n2.id 
        AND n1.user_id = n2.user_id 
        AND n1.dedup_key = n2.dedup_key
        AND n1.dedup_key IS NOT NULL
      ');
        }

        Schema::table('user_notifications', function (Blueprint $table) {
            // 2. Drop the old partial unique index
            $table->dropUnique('user_notifications_dedup_unique');

            // 3. Add the new absolute unique constraint
            $table->unique(['user_id', 'dedup_key'], 'user_notifications_dedup_absolute_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->dropUnique('user_notifications_dedup_absolute_unique');

            // Re-add the old partial unique index
            $table->unique(['user_id', 'dedup_key', 'is_unread'], 'user_notifications_dedup_unique');
        });
    }
};
