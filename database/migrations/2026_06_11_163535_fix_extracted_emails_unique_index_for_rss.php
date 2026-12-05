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
            $table->dropUnique('extracted_emails_message_id_unique');
            $table->unique(['user_id', 'message_id'], 'extracted_emails_user_message_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropUnique('extracted_emails_user_message_unique');
            $table->unique('message_id', 'extracted_emails_message_id_unique');
        });
    }
};
