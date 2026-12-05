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
            $table->dropColumn(['is_dismissed', 'dismissed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->boolean('is_dismissed')->default(false)->after('engaged_at');
            $table->timestamp('dismissed_at')->nullable()->after('is_dismissed');
        });
    }
};
