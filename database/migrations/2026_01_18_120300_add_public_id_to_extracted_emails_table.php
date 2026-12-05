<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->string('public_id', 8)
                ->nullable()
                ->unique()
                ->after('id')
                ->comment('Public identifier used for URLs');
        });
    }

    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropColumn('public_id');
        });
    }
};
