<?php

namespace Database\Seeders;

use App\Models\GoogleToken;
use Illuminate\Database\Seeder;

class GoogleTokenSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        GoogleToken::factory()->count(1)->create();
    }
}
