<?php

namespace Database\Factories;

use App\Models\ProfileSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProfileSetting>
 */
class ProfileSettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->lexify('setting_????'),
            'value' => ['note' => fake()->sentence()],
        ];
    }
}
