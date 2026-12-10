<?php

namespace Database\Factories;

use App\Enums\SkillLevel;
use App\Models\Skill;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Skill>
 */
class SkillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['PHP', 'Laravel', 'MySQL', 'Docker', 'Git', 'Filament', 'Joomla', 'Redis', 'JavaScript', 'Pest']),
            'level' => fake()->randomElement(SkillLevel::cases()),
            'proof' => fake()->sentence(),
            'position' => fake()->unique()->numberBetween(1, 1000),
        ];
    }
}
