<?php

namespace App\Profile;

use App\Enums\SkillLevel;
use App\Ingestion\Filters\ExclusionFilterDefaults;
use App\Models\CvVersion;
use App\Models\Experience;
use App\Models\ProfileSetting;
use App\Models\Skill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use JsonException;

/**
 * Loads a master profile JSON file into the database (decisions 0027 and 0028).
 *
 * The profile is imported once; Filament is the place to change it afterwards,
 * and every change keeps the previous version. Nothing of the file is dropped:
 * each key of "settings", plus "identity", "pending" and the file metadata,
 * becomes a profile_settings row.
 */
final class ProfileImporter
{
    public const int SCHEMA_VERSION = 1;

    /** Keys stored next to the "settings" keys; a setting may not use them. */
    private const array RESERVED_KEYS = ['identity', 'pending', 'source'];

    /** French verdict names of the JSON, stored as English keys. */
    private const array VERDICT_RULE_KEYS = ['Oui' => 'yes', 'Peut-être' => 'maybe', 'Non' => 'no'];

    /** Prefix of the CV paths in the JSON; the "local" disk starts there. */
    private const string PRIVATE_STORAGE_PREFIX = 'storage/app/private/';

    public function hasProfile(): bool
    {
        return Skill::query()->exists()
            || Experience::query()->exists()
            || ProfileSetting::query()->exists()
            || CvVersion::query()->exists();
    }

    public function importFile(string $path): ProfileImportResult
    {
        if (! is_file($path)) {
            throw new ProfileImportException("Fichier du profil introuvable : {$path}");
        }

        try {
            $data = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ProfileImportException("Le fichier {$path} n'est pas un JSON valide : {$exception->getMessage()}");
        }

        if (! is_array($data)) {
            throw new ProfileImportException("Le fichier {$path} ne contient pas un objet JSON.");
        }

        return $this->import($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function import(array $data): ProfileImportResult
    {
        $this->validate($data);

        if ($this->hasProfile()) {
            throw new ProfileImportException("Un profil maître est déjà en base : il se modifie dans Filament. Rien n'a été importé.");
        }

        return DB::transaction(function () use ($data): ProfileImportResult {
            $this->importSettings($data);

            foreach ($data['skills'] as $skill) {
                Skill::query()->create([
                    'name' => $skill['name'],
                    'level' => SkillLevel::fromFrench($skill['level']),
                    'proof' => $skill['proof'] ?? null,
                    'position' => $skill['position'],
                ]);
            }

            foreach ($data['experiences'] as $experience) {
                Experience::query()->create([
                    'period' => $experience['period'],
                    'role' => $experience['role'],
                    'organisation' => $experience['organisation'],
                    'achievements' => $experience['achievements'],
                    'position' => $experience['position'],
                ]);
            }

            $missingFiles = [];

            foreach ($data['cv_versions'] as $cv) {
                $version = CvVersion::query()->create([
                    'key' => $cv['key'],
                    'name' => $cv['name'],
                    'title' => $cv['title'] ?? null,
                    'audience' => $cv['audience'] ?? null,
                    'file_path' => $this->diskPath($cv['file_path'] ?? null),
                    'target_roles' => $cv['target_roles'] ?? [],
                ]);

                if ($version->file_path !== null && ! Storage::disk('local')->exists($version->file_path)) {
                    $missingFiles[] = $version->file_path;
                }
            }

            return new ProfileImportResult(
                skills: count($data['skills']),
                experiences: count($data['experiences']),
                settings: ProfileSetting::query()->count(),
                cvVersions: count($data['cv_versions']),
                missingFiles: $missingFiles,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function importSettings(array $data): void
    {
        foreach ($data['settings'] as $key => $value) {
            ProfileSetting::query()->create([
                'key' => $key,
                'value' => match ($key) {
                    'verdict_rules' => $this->verdictRules($value),
                    // Keywords and exceptions the filters need, when the file has none (decision 0038).
                    'exclusion_filters' => is_array($value) ? ExclusionFilterDefaults::complete($value) : $value,
                    default => $value,
                },
            ]);
        }

        ProfileSetting::query()->create(['key' => 'identity', 'value' => $data['identity']]);
        ProfileSetting::query()->create(['key' => 'pending', 'value' => $data['pending'] ?? []]);
        ProfileSetting::query()->create(['key' => 'source', 'value' => [
            'schema_version' => $data['schema_version'],
            'exported_at' => $data['exported_at'] ?? null,
            'source' => $data['source'] ?? null,
            'notice' => $data['notice'] ?? null,
            'imported_at' => now()->toIso8601String(),
        ]]);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function verdictRules(array $rules): array
    {
        return collect($rules)
            ->mapWithKeys(fn (mixed $rule, string $key): array => [self::VERDICT_RULE_KEYS[$key] ?? $key => $rule])
            ->all();
    }

    private function diskPath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return str_starts_with($path, self::PRIVATE_STORAGE_PREFIX)
            ? substr($path, strlen(self::PRIVATE_STORAGE_PREFIX))
            : $path;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validate(array $data): void
    {
        $validator = Validator::make($data, [
            'schema_version' => ['required', 'integer', 'in:'.self::SCHEMA_VERSION],
            'identity' => ['required', 'array'],
            'settings' => ['required', 'array'],
            'pending' => ['nullable', 'array'],
            'skills' => ['required', 'array', 'min:1'],
            'skills.*.name' => ['required', 'string', 'max:255'],
            'skills.*.level' => ['required', 'string', function (string $attribute, mixed $value, $fail): void {
                try {
                    SkillLevel::fromFrench($value);
                } catch (InvalidArgumentException $exception) {
                    $fail($exception->getMessage());
                }
            }],
            'skills.*.proof' => ['nullable', 'string'],
            'skills.*.position' => ['required', 'integer', 'min:0'],
            'experiences' => ['present', 'array'],
            'experiences.*.period' => ['required', 'string', 'max:255'],
            'experiences.*.role' => ['required', 'string', 'max:255'],
            'experiences.*.organisation' => ['required', 'string', 'max:255'],
            'experiences.*.achievements' => ['present', 'array'],
            'experiences.*.achievements.*' => ['string'],
            'experiences.*.position' => ['required', 'integer', 'min:0'],
            'cv_versions' => ['present', 'array'],
            'cv_versions.*.key' => ['required', 'string', 'max:32', 'distinct'],
            'cv_versions.*.name' => ['required', 'string', 'max:255'],
            'cv_versions.*.file_path' => ['nullable', 'string', 'max:255'],
            'cv_versions.*.target_roles' => ['nullable', 'array'],
        ]);

        $validator->after(function ($validator) use ($data): void {
            foreach (array_keys($data['settings'] ?? []) as $key) {
                if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1 || in_array($key, self::RESERVED_KEYS, true)) {
                    $validator->errors()->add('settings', "Clé de réglage invalide ou réservée : « {$key} ».");
                }
            }
        });

        if ($validator->fails()) {
            throw new ProfileImportException(
                "Profil invalide, rien n'a été importé :\n- ".implode("\n- ", $validator->errors()->all())
            );
        }
    }
}
