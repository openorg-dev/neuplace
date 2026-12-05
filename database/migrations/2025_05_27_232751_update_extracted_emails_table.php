<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->enum('status', ['initializing', 'pending', 'processing', 'done', 'failed'])
                ->default('pending')
                ->after('id');

            $table->timestamp('processed_at')->nullable()->after('status');

            $table->longText('raw_message')->nullable()->after('processed_at');

            $table->text('error_message')->nullable()->after('raw_message');
        });
    }

    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropColumn(['status', 'processed_at', 'raw_message', 'error_message']);
        });
    }
};
