<?php

namespace Database\Factories;

use App\Models\Experience;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Experience>
 */
class ExperienceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'period' => '2019 – 2022',
            'role' => fake()->jobTitle(),
            'organisation' => fake()->company(),
            'achievements' => [fake()->sentence(), fake()->sentence()],
            'position' => fake()->unique()->numberBetween(1, 1000),
        ];
    }
}
