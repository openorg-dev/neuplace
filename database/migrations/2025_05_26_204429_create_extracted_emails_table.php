<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extracted_emails', function (Blueprint $table) {
            $table->id();
            $table->string('message_id')->unique();
            $table->string('sender_name')->nullable();
            $table->string('sender_email');
            $table->timestamp('sent_at')->nullable();
            $table->string('subject')->nullable();
            $table->longText('body')->nullable(); // HTML olarak tutuyoruz
            $table->timestamps(); // created_at & updated_at
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extracted_emails');
    }
};
