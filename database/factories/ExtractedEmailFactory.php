<?php

namespace Database\Factories;

use App\Models\ExtractedEmail;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\ExtractedEmail>
 */
class ExtractedEmailFactory extends Factory
{
    protected $model = ExtractedEmail::class;

    public function definition(): array
    {
        return [
            'status' => 'done',
            'user_id' => 1,
            'processed_at' => $this->faker->optional()->dateTimeBetween('-1 week', 'now'),
            'raw_message' => $this->faker->optional()->paragraphs(3, true),
            'error_message' => $this->faker->optional()->sentence(),
            'message_id' => Str::uuid(),
            'sender_name' => $this->faker->name(),
            'sender_email' => $this->faker->unique()->safeEmail(),
            'sent_at' => $this->faker->optional()->dateTimeBetween('-1 week', 'now'),
            'subject' => $this->faker->sentence(),
            'body' => '<p>'.implode('</p><p>', $this->faker->paragraphs(3)).'</p>',
            'source_id' => Source::inRandomOrder()->first()?->id ?? Source::factory(),
        ];
    }
}
