<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_connection_checks', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->unique();
            $table->string('fingerprint', 64);
            $table->boolean('ok');
            $table->string('problem')->nullable();
            $table->timestamp('checked_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_connection_checks');
    }
};
