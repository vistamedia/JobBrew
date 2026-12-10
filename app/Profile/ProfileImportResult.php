<?php

namespace App\Profile;

/**
 * Summary of a master profile import.
 */
final readonly class ProfileImportResult
{
    /**
     * @param  list<string>  $missingFiles  CV files referenced by the profile but absent from storage/app/private.
     */
    public function __construct(
        public int $skills,
        public int $experiences,
        public int $settings,
        public int $cvVersions,
        public array $missingFiles,
    ) {}
}
