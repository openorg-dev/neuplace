<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->dropColumn('include_email_text');
        });

        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->timestamp('gmail_consented_at')->nullable()->after('collections');
        });
    }

    public function down(): void
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->dropColumn('gmail_consented_at');
        });

        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->boolean('include_email_text')->default(false)->after('collections');
        });
    }
};
