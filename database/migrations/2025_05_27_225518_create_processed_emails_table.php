<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processed_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extracted_email_id')->constrained('extracted_emails')->onDelete('cascade');
            $table->string('title')->nullable();
            $table->text('summary')->nullable();
            $table->text('thumbnail')->nullable(); // base64 or URL
            $table->json('metadata')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_emails');
    }
};
