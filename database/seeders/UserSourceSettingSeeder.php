<?php

namespace Database\Seeders;

use App\Enums\SourceStatus;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Database\Seeder;

class UserSourceSettingSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();
        $sources = Source::all();

        foreach ($users as $user) {
            foreach ($sources as $source) {
                UserSourceSetting::updateOrCreate(
                    ['user_id' => $user->id, 'source_id' => $source->id],
                    ['status' => SourceStatus::cases()[array_rand(SourceStatus::cases())]->value]
                );
            }
        }
    }
}
