<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('extracted_emails')
            ->whereNull('public_id')
            ->orderBy('id')
            ->chunk(100, function ($emails) {
                foreach ($emails as $email) {
                    $publicId = $this->generatePublicId();

                    DB::table('extracted_emails')
                        ->where('id', $email->id)
                        ->update(['public_id' => $publicId]);
                }
            });
    }

    private function generatePublicId(): string
    {
        do {
            $publicId = strtoupper(Str::random(8));

            $exists = DB::table('extracted_emails')
                ->where('public_id', $publicId)
                ->exists();
        } while ($exists);

        return $publicId;
    }

    public function down(): void
    {
        DB::table('extracted_emails')->update(['public_id' => null]);
    }
};
