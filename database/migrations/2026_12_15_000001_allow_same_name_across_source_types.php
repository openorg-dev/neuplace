<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add the new guard before dropping the old one, and skip steps that
        // already ran, so a run that stopped halfway can simply be re-run.
        if (! Schema::hasColumn('sources', 'email_name')) {
            Schema::table('sources', function (Blueprint $table) {
                $table->string('email_name')
                    ->nullable()
                    ->virtualAs("CASE WHEN source_type = 'email' THEN source_name ELSE NULL END")
                    ->after('source_name');
            });
        }

        if (! Schema::hasIndex('sources', 'sources_email_name_unique')) {
            Schema::table('sources', function (Blueprint $table) {
                $table->unique('email_name');
            });
        }

        if (! Schema::hasIndex('sources', 'sources_source_name_index')) {
            Schema::table('sources', function (Blueprint $table) {
                $table->index('source_name');
            });
        }

        if (Schema::hasIndex('sources', 'sources_source_name_unique')) {
            Schema::table('sources', function (Blueprint $table) {
                $table->dropUnique('sources_source_name_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasDuplicates = DB::table('sources')
            ->select('source_name')
            ->groupBy('source_name')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicates) {
            throw new \RuntimeException(
                'Cannot roll back: duplicate source_name values exist. Restore the database dump taken before running this migration.'
            );
        }

        Schema::table('sources', function (Blueprint $table) {
            $table->dropUnique('sources_email_name_unique');
            $table->dropColumn('email_name');
            $table->dropIndex('sources_source_name_index');
            $table->unique('source_name');
        });
    }
};
