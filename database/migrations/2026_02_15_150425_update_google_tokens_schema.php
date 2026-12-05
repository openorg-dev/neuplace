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
        Schema::table('google_tokens', function (Blueprint $table) {
            $table->text('access_token')->nullable()->change();
            $table->boolean('reconnect_required')->default(false)->after('valid');
            $table->text('last_error')->nullable()->after('reconnect_required');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Prevent rollback errors due to existing null values
        // Schema::table('google_tokens', function (Blueprint $table) {
        //     $table->text('access_token')->nullable(false)->change();
        //     $table->dropColumn(['reconnect_required', 'last_error']);
        // });
    }
};
