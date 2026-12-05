<?php

namespace Database\Factories;

use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\UserSourceSetting>
 */
class UserSourceSettingFactory extends Factory
{
    protected $model = UserSourceSetting::class;

    public function definition(): array
    {
        do {
            $userId = User::inRandomOrder()->first()?->id ?? User::factory()->create()->id;
            $sourceId = Source::inRandomOrder()->first()?->id ?? Source::factory()->create()->id;
        } while (UserSourceSetting::where('user_id', $userId)->where('source_id', $sourceId)->exists());

        return [
            'user_id' => $userId,
            'source_id' => $sourceId,
            'status' => 'active',
        ];
    }
}
