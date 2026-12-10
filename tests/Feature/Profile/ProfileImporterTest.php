<?php

use App\Enums\SkillLevel;
use App\Ingestion\Filters\ExclusionFilterDefaults;
use App\Models\CvVersion;
use App\Models\Experience;
use App\Models\ProfileSetting;
use App\Models\Skill;
use App\Profile\ProfileImporter;
use App\Profile\ProfileImportException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * The importer is tested on the fictional demonstration profile: the real
 * profile never enters the repository.
 */

function demoProfile(): array
{
    return json_decode(File::get(database_path('data/demo-profile.json')), true);
}

beforeEach(function () {
    Storage::fake('local');
});

it('imports every part of the profile', function () {
    $result = app(ProfileImporter::class)->import(demoProfile());

    expect($result->skills)->toBe(12)
        ->and($result->experiences)->toBe(4)
        ->and($result->cvVersions)->toBe(3)
        ->and(Skill::count())->toBe(12)
        ->and(Experience::count())->toBe(4)
        ->and(CvVersion::count())->toBe(3);
});

it('keeps every setting, plus identity, pending items and the file metadata', function () {
    $data = demoProfile();

    app(ProfileImporter::class)->import($data);

    // MySQL JSON columns reorder object keys: compare contents, not key order.
    foreach ($data['settings'] as $key => $value) {
        if ($key === 'exclusion_filters') {
            expect(ProfileSetting::valueOf($key))->toEqual(ExclusionFilterDefaults::complete($value));
        } elseif ($key !== 'verdict_rules') {
            expect(ProfileSetting::valueOf($key))->toEqual($value);
        }
    }

    expect(ProfileSetting::valueOf('identity'))->toEqual($data['identity'])
        ->and(ProfileSetting::valueOf('pending'))->toEqual($data['pending'])
        ->and(ProfileSetting::valueOf('source'))->toMatchArray([
            'schema_version' => 1,
            'source' => $data['source'],
            'notice' => $data['notice'],
        ])
        ->and(ProfileSetting::count())->toBe(count($data['settings']) + 3);
});

it('gives each exclusion filter its default keywords, rule text untouched', function () {
    $data = demoProfile();

    app(ProfileImporter::class)->import($data);
    $filters = collect(ProfileSetting::valueOf('exclusion_filters'))->keyBy('key');

    expect($filters['infrastructure']['rule'])->toBe($data['settings']['exclusion_filters'][0]['rule'])
        ->and($filters['infrastructure']['keywords'])->toContain('devops')
        ->and($filters['non_php_stack']['exceptions'])->toContain('php')
        ->and($filters['salary']['keywords'])->toBe([]);
});

it('stores the verdict rules under English keys', function () {
    app(ProfileImporter::class)->import(demoProfile());

    expect(ProfileSetting::valueOf('verdict_rules'))->toHaveKeys(['dedupe', 'yes', 'maybe', 'no'])
        ->and(ProfileSetting::valueOf('verdict_rules')['maybe'])->toBe('Un écart net, ou un critère à négocier.');
});

it('reads French skill levels and keeps the proofs and order', function () {
    app(ProfileImporter::class)->import(demoProfile());

    $symfony = Skill::firstWhere('name', 'Symfony');

    expect(Skill::firstWhere('name', 'PHP')->level)->toBe(SkillLevel::Expert)
        ->and($symfony->level)->toBe(SkillLevel::Beginner)
        ->and($symfony->position)->toBe(12)
        ->and($symfony->proof)->toBe('Maintenance ponctuelle d\'une application Symfony 6.');
});

it('keeps the achievements of each experience as a list', function () {
    app(ProfileImporter::class)->import(demoProfile());

    expect(Experience::firstWhere('position', 1)->achievements)->toHaveCount(3)
        ->toContain('Réduction de 40 % du temps de génération des plannings par l\'optimisation des requêtes.');
});

it('stores CV paths relative to storage/app/private and reports missing files', function () {
    Storage::disk('local')->put('cv/demo/cv-demo-developpeuse.pdf', 'pdf');

    $result = app(ProfileImporter::class)->import(demoProfile());

    expect(CvVersion::firstWhere('key', 'developer')->file_path)->toBe('cv/demo/cv-demo-developpeuse.pdf')
        ->and(CvVersion::firstWhere('key', 'developer')->fileExists())->toBeTrue()
        ->and($result->missingFiles)->toBe(['cv/demo/cv-demo-pme.pdf', 'cv/demo/cv-demo-ats.pdf']);
});

it('imports only once: the profile is then edited in Filament', function () {
    $importer = app(ProfileImporter::class);
    $importer->import(demoProfile());

    expect(fn () => $importer->import(demoProfile()))
        ->toThrow(ProfileImportException::class, 'Un profil maître est déjà en base');

    expect(Skill::count())->toBe(12);
});

it('refuses an invalid profile and imports nothing', function (Closure $break, string $message) {
    $data = demoProfile();
    $break($data);

    expect(fn () => app(ProfileImporter::class)->import($data))
        ->toThrow(ProfileImportException::class, $message);

    expect(Skill::count())->toBe(0)
        ->and(ProfileSetting::count())->toBe(0);
})->with([
    'unknown schema version' => [fn (array &$data) => $data['schema_version'] = 2, 'Profil invalide'],
    'unknown skill level' => [fn (array &$data) => $data['skills'][0]['level'] = 'génial', 'Niveau de compétence inconnu'],
    'reserved setting key' => [fn (array &$data) => $data['settings']['identity'] = [], 'Clé de réglage invalide ou réservée'],
    'duplicate CV key' => [fn (array &$data) => $data['cv_versions'][1]['key'] = 'developer', 'Profil invalide'],
]);

it('explains a missing or broken file', function () {
    $importer = app(ProfileImporter::class);
    $broken = tempnam(sys_get_temp_dir(), 'profile');
    file_put_contents($broken, '{ not json');

    expect(fn () => $importer->importFile('/nowhere/profile.json'))->toThrow(ProfileImportException::class, 'introuvable')
        ->and(fn () => $importer->importFile($broken))->toThrow(ProfileImportException::class, "n'est pas un JSON valide");

    unlink($broken);
});
