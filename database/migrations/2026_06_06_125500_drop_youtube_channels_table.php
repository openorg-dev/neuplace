<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('youtube_channels');
    }

    public function down(): void
    {
        // youtube_channels table is no longer used (on-the-fly architecture)
    }
};
