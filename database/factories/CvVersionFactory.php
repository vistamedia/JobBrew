<?php

namespace Database\Factories;

use App\Models\CvVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CvVersion>
 */
class CvVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->lexify('cv_????'),
            'name' => 'CV '.fake()->word(),
            'title' => fake()->jobTitle(),
            'audience' => fake()->sentence(),
            'file_path' => null,
            'target_roles' => [fake()->jobTitle()],
        ];
    }
}
