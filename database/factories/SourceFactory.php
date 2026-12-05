<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Source>
 */
class SourceFactory extends Factory
{
    public function definition(): array
    {
        // unique() prevents duplicate slugs across repeated factory calls.
        $name = $this->faker->unique()->company();

        $name = preg_replace('/[^\p{L}\p{N}\s\-_\.@]/u', '', $name);

        $name = substr($name, 0, 100);

        while (mb_strlen($name) < 2) {
            $name .= $this->faker->randomLetter();
        }

        return [
            'source_name' => $name,
            'slug' => Str::slug($name),
        ];
    }
}
