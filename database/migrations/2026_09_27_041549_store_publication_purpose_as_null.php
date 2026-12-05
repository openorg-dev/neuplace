<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Converts existing 'publication' purpose values to null (TaggingVocabulary::storedPurpose)
 * while keeping sources marked as classified. Bypasses the model, so Typesense retains
 * the old value until scout:import runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sources')
            ->where('purpose', 'publication')
            ->update(['purpose' => null]);
    }

    /**
     * Irreversible: rows originally set to 'publication' cannot be distinguished from existing nulls.
     */
    public function down(): void {}
};
