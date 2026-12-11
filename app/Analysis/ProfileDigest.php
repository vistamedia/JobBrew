<?php

namespace App\Analysis;

use App\Enums\SkillLevel;
use App\Models\Experience;
use App\Models\ProfileSetting;
use App\Models\Skill;

/**
 * The master profile as sent to Claude: read from the database at the time of
 * the call, never copied into the repository, one numbered line per fact
 * (decision 0056). A proof cites a line by its number (S3, E2.1...): the
 * application checks that the line exists and shows its text. The level of a
 * skill always comes from the database, never from the model.
 *
 * Sent: availability, languages, skills and levels, skills not claimed,
 * experiences and achievements, education, search criteria, verdict rules,
 * rules of "Ce qui ne doit jamais être écrit". Never sent: name, phone,
 * address, e-mail, forbidden terms, writing rules, follow-up settings.
 */
final class ProfileDigest
{
    /** Settings sent, by section: letter of the lines, title, keys of profile_settings. */
    private const array SECTIONS = [
        'C' => ['Critères de recherche', ['positioning', 'target_roles', 'locations', 'contracts', 'working_time', 'salary', 'companies']],
        'X' => ['Compétences non revendiquées (à ne jamais présenter comme acquises)', ['not_claimed']],
        'F' => ['Formation', ['education']],
        'V' => ['Règles de verdict', ['verdict_rules']],
        'R' => ['Ce qui ne doit jamais être écrit', ['forbidden_rules']],
    ];

    /** Keys never sent, wherever they appear. */
    private const string PRIVATE_KEYS = '/phone|t[ée]l[ée]phone|mobile|address|adresse|e-?mail|courriel|linkedin|birth|naissance/i';

    /**
     * @param  array<string, string>  $lines  Text of each line, by number.
     * @param  array<string, Skill>  $skills  Skill of each "S" line.
     */
    private function __construct(
        public readonly string $text,
        public readonly array $lines,
        public readonly array $skills,
    ) {}

    public static function build(): self
    {
        $lines = [];
        $skills = [];
        $blocks = [];

        $identity = (array) ProfileSetting::valueOf('identity', []);
        $identityLines = [];

        if (filled($identity['available'] ?? null)) {
            $identityLines['I1'] = 'Disponibilité : '.self::render($identity['available']);
        }

        foreach (array_values((array) ($identity['languages'] ?? [])) as $index => $language) {
            // MySQL reorders the keys of a JSON column: language first, whatever the stored order.
            $identityLines['L'.($index + 1)] = 'Langue : '.(is_array($language) && isset($language['language'])
                ? trim($language['language'].' — '.self::render(array_diff_key($language, ['language' => true])), ' —')
                : self::render($language));
        }

        $blocks[] = ['Disponibilité et langues', $identityLines];

        $skillLines = [];

        foreach (Skill::query()->orderBy('position')->orderBy('id')->get() as $index => $skill) {
            $id = 'S'.($index + 1);
            $skills[$id] = $skill;
            $skillLines[$id] = trim($skill->name.' — niveau '.mb_strtolower($skill->level->getLabel()).($skill->proof ? ' — preuve : '.$skill->proof : ''));
        }

        $blocks[] = ['Compétences (niveaux, du plus bas au plus haut : débutant, intermédiaire, avancé, expert)', $skillLines];

        $experienceLines = [];

        foreach (Experience::query()->orderBy('position')->orderBy('id')->get() as $index => $experience) {
            $id = 'E'.($index + 1);
            $experienceLines[$id] = implode(' · ', array_filter([$experience->period, $experience->role, $experience->organisation]));

            foreach (array_values((array) $experience->achievements) as $number => $achievement) {
                $experienceLines[$id.'.'.($number + 1)] = self::render($achievement);
            }
        }

        $blocks[] = ['Expériences et réalisations', $experienceLines];

        $settings = ProfileSetting::query()->get()->keyBy('key');

        foreach (self::SECTIONS as $letter => [$title, $keys]) {
            $sectionLines = [];
            $number = 0;

            foreach ($keys as $key) {
                $value = $settings->get($key)?->value;

                if ($value === null || $value === [] || $value === '') {
                    continue;
                }

                foreach (self::settingLines($key, $value) as $line) {
                    $sectionLines[$letter.++$number] = $line;
                }
            }

            $blocks[] = [$title, $sectionLines];
        }

        $text = ['# Profil maître', ''];

        foreach ($blocks as [$title, $blockLines]) {
            if ($blockLines === []) {
                continue;
            }

            $text[] = '## '.$title;

            foreach ($blockLines as $id => $line) {
                $lines[$id] = $line;
                $text[] = '['.$id.'] '.$line;
            }

            $text[] = '';
        }

        return new self(rtrim(implode("\n", $text))."\n", $lines, $skills);
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->lines);
    }

    public function skillLevel(string $id): ?SkillLevel
    {
        return ($this->skills[$id] ?? null)?->level;
    }

    /**
     * Lines of one setting: one per item of a list, one per key of an object.
     *
     * @return list<string>
     */
    private static function settingLines(string $key, mixed $value): array
    {
        $label = [
            'positioning' => 'Positionnement',
            'target_roles' => 'Poste visé',
            'locations' => 'Lieu',
            'contracts' => 'Contrats',
            'working_time' => 'Temps de travail',
            'salary' => 'Salaire',
            'companies' => 'Entreprises',
            'not_claimed' => 'Non revendiqué',
            'education' => 'Diplôme',
            'verdict_rules' => 'Verdict',
            'forbidden_rules' => 'Règle',
        ][$key] ?? $key;

        if (! is_array($value)) {
            return [$label.' : '.self::render($value)];
        }

        if (array_is_list($value)) {
            return array_values(array_filter(array_map(fn (mixed $item): string => $label.' : '.self::render($item), $value), fn (string $line): bool => ! str_ends_with($line, ' : ')));
        }

        $lines = [];

        foreach ($value as $name => $item) {
            if (is_string($name) && preg_match(self::PRIVATE_KEYS, $name) === 1) {
                continue;
            }

            $lines[] = $label.' — '.$name.' : '.self::render($item);
        }

        return $lines;
    }

    /**
     * A JSON value on one line: lists joined by commas, objects as "key : value" pairs.
     */
    private static function render(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'oui' : 'non',
            is_scalar($value) => trim((string) $value),
            array_is_list($value) => implode(array_filter($value, 'is_array') === [] ? ', ' : ' | ', array_filter(array_map(self::render(...), $value), 'strlen')),
            default => implode(' ; ', array_filter(array_map(
                fn (string|int $name, mixed $item): string => (is_string($name) && preg_match(self::PRIVATE_KEYS, $name) === 1) || self::render($item) === ''
                    ? ''
                    : $name.' : '.self::render($item),
                array_keys($value),
                $value,
            ), 'strlen')),
        };
    }
}
