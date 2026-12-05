<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $nullCount = DB::table('extracted_emails')
            ->whereNull('public_id')
            ->count();

        if ($nullCount > 0) {
            DB::table('extracted_emails')
                ->whereNull('public_id')
                ->orderBy('id')
                ->each(function ($email) {
                    do {
                        $publicId = strtoupper(Str::random(8));
                    } while (DB::table('extracted_emails')->where('public_id', $publicId)->exists());

                    DB::table('extracted_emails')
                        ->where('id', $email->id)
                        ->update(['public_id' => $publicId]);
                });
        }

        // UNIQUE constraint already exists; only enforce NOT NULL.
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->string('public_id', 8)
                ->nullable(false)
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->string('public_id', 8)
                ->nullable()
                ->change();
        });
    }
};
