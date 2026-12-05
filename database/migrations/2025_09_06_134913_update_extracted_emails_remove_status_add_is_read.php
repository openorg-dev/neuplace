<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropColumn(['source_status', 'email_status']);

            $table->boolean('is_read')->nullable()->default(null)->after('source_id');
        });
    }

    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropColumn('is_read');

            $table->enum('source_status', ['active', 'muted', 'pinned'])
                ->default('active')
                ->after('source_id');

            $table->enum('email_status', ['unread', 'readed', 'deleted'])
                ->default('unread')
                ->after('source_status');
        });
    }
};
