<?php

namespace Database\Seeders;

use App\Profile\ProfileImporter;
use Illuminate\Database\Seeder;

/**
 * Loads Emmanuel's real master profile from storage/app/private/profile.json,
 * a file that never enters Git ("make seed-profile").
 *
 * The import happens once: afterwards, the profile is changed in Filament,
 * which keeps every previous version (decision 0027).
 */
class ProfileSeeder extends Seeder
{
    public function run(ProfileImporter $importer): void
    {
        if ($importer->hasProfile()) {
            $this->command?->warn("Un profil maître est déjà en base : il se modifie dans Filament. Rien n'a été importé.");

            return;
        }

        $result = $importer->importFile((string) config('jobbrew.profile.path'));

        $this->command?->info(sprintf(
            'Profil maître importé : %d compétences, %d expériences, %d réglages, %d versions du CV.',
            $result->skills,
            $result->experiences,
            $result->settings,
            $result->cvVersions,
        ));

        foreach ($result->missingFiles as $file) {
            $this->command?->warn("CV introuvable : storage/app/private/{$file}");
        }
    }
}
