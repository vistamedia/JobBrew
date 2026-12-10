<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * "php artisan db:seed" without a class does nothing on purpose: the real
 * profile and the demonstration never go into the same database.
 *
 *  - make seed-profile  loads the real master profile (ProfileSeeder);
 *  - make seed-demo     loads the fictional demonstration (DemoSeeder).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->warn('Choisissez : « make seed-profile » (profil réel) ou « make seed-demo » (démonstration).');
    }
}
