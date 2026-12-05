<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('data_handling_mode')->default('privacy')->change();
        });

        DB::table('users')
            ->where('data_handling_mode', 'performance')
            ->update(['data_handling_mode' => 'privacy']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('data_handling_mode')->default('performance')->change();
        });
    }
};
