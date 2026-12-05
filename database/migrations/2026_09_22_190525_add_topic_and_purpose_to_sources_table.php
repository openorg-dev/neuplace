<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stores topic and purpose directly on sources as keys from the closed list in
 * config/tagging.php, avoiding extra joins on the paginated Sources list.
 * Keeping them as columns also enforces at most one topic and one purpose per source.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->string('topic', 64)->nullable()->after('description');
            $table->string('purpose', 64)->nullable()->after('topic');

            $table->index('topic');
            $table->index('purpose');
        });
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->dropIndex(['topic']);
            $table->dropIndex(['purpose']);
            $table->dropColumn(['topic', 'purpose']);
        });
    }
};
