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
            Schema::table('extracted_emails', function (Blueprint $table) {
                $table->timestamp('saved_at')->nullable()->after('read_at');
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            Schema::table('extracted_emails', function (Blueprint $table) {
                $table->dropColumn('saved_at');
            });
        });
    }
};
