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
        Schema::table('source_feedbacks', function (Blueprint $table) {
            $table->enum('status', ['pending', 'processing', 'success', 'failed'])
                ->default('pending')
                ->after('user_feedback');

            $table->string('status_message')->nullable()->after('status');

            $table->timestamp('last_processed')->nullable()->after('status_message');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('source_feedbacks', function (Blueprint $table) {
            $table->dropColumn(['status', 'status_message', 'last_processed']);
        });
    }
};
