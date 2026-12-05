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
        // 1. Find and remove duplicate message_ids, keeping only the oldest record
        $duplicates = DB::table('extracted_emails')
            ->select('message_id')
            ->groupBy('message_id')
            ->havingRaw('COUNT(message_id) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            $idsToDelete = DB::table('extracted_emails')
                ->where('message_id', $duplicate->message_id)
                ->orderBy('id', 'asc')
                ->pluck('id')
                ->slice(1) // keep the first one
                ->toArray();

            if (! empty($idsToDelete)) {
                DB::table('extracted_emails')->whereIn('id', $idsToDelete)->delete();
            }
        }

        // 2. Modify the unique constraints
        Schema::table('extracted_emails', function (Blueprint $table) {
            // Drop the composite unique constraint
            $table->dropUnique('extracted_emails_user_message_unique');

            // Re-add the globally unique constraint on message_id
            $table->unique('message_id', 'extracted_emails_message_id_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            // Drop the global unique constraint
            $table->dropUnique('extracted_emails_message_id_unique');

            // Re-add the composite unique constraint
            $table->unique(['user_id', 'message_id'], 'extracted_emails_user_message_unique');
        });
    }
};
