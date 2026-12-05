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
            if (Schema::hasColumn('extracted_emails', 'is_read')) {
                $table->dropColumn('is_read');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->boolean('is_read')->default(false)->after('read_at');
        });
    }
};
