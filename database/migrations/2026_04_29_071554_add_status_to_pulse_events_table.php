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
        Schema::table('pulse_events', function (Blueprint $table) {
            $table->string('status')->default('unread')->after('action_type')->index();
        });

        // Data migration to ensure consistency with previous acted/dismissed states
        \Illuminate\Support\Facades\DB::table('pulse_events')
            ->whereNotNull('dismissed_at')
            ->update(['status' => 'dismissed']);

        \Illuminate\Support\Facades\DB::table('pulse_events')
            ->whereNull('dismissed_at')
            ->whereNotNull('acted_at')
            ->update(['status' => 'read']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pulse_events', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
