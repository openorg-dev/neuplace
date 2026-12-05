<?php

namespace Database\Seeders;

use App\Models\ExtractedEmail;
use Illuminate\Database\Seeder;

class ExtractedEmailSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        ExtractedEmail::factory()->count(50)->create();
    }
}
