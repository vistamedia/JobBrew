<?php

namespace App\Analysis;

use App\Enums\SkillLevel;
use App\Models\CvVersion;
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
 * rules of "Ce qui ne doit jamais être écrit". For the response dossiers
 * (decision 0066), also the pitch, the writing rules of the letters (not the
 * signature) and the CV versions. Never sent: name, phone, address, e-mail,
 * forbidden terms, follow-up settings.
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

    /** Labels of the writing rules of a letter (profile_settings "writing_rules", key "letter"). */
    private const array LETTER_RULES = [
        'length_words' => 'Longueur',
        'address' => 'Adresse au lecteur',
        'tone' => 'Ton',
        'must_include' => 'À inclure',
        'must_not' => 'À éviter',
    ];

    /**
     * @param  bool  $forLetters  Adds the pitch, the writing rules of the letters and the CV versions (response dossiers).
     */
    public static function build(bool $forLetters = false): self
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

        if ($forLetters) {
            array_push($blocks, ...self::letterBlocks($settings->map(fn (ProfileSetting $setting): mixed => $setting->value)->all()));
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

    /**
     * Pitch ([P1]), writing rules of the letters without the signature ([W1]...),
     * CV versions and the rule to choose one ([K1]...).
     *
     * @param  array<string, mixed>  $settings  Value of each profile setting, by key.
     * @return list<array{0: string, 1: array<string, string>}>
     */
    private static function letterBlocks(array $settings): array
    {
        $pitch = [];

        if (filled($settings['pitch'] ?? null)) {
            $pitch['P1'] = 'Accroche : '.self::render($settings['pitch']);
        }

        $writing = (array) ($settings['writing_rules'] ?? []);
        $rules = [];
        $number = 0;

        // MySQL reorders the keys of a JSON column: the known rules first, in a fixed order.
        $letter = (array) ($writing['letter'] ?? []);
        $letter = [...array_intersect_key(array_merge(self::LETTER_RULES, $letter), $letter), ...array_diff_key($letter, self::LETTER_RULES)];

        foreach ($letter as $key => $value) {
            // "address" is the form of address of the letter (vouvoiement), not a postal address.
            if (in_array($key, ['signature', 'name'], true) || ($key !== 'address' && is_string($key) && preg_match(self::PRIVATE_KEYS, $key) === 1)) {
                continue;
            }

            $label = self::LETTER_RULES[$key] ?? (string) $key;

            if ($key === 'length_words' && is_array($value) && count($value) === 2) {
                $rules['W'.++$number] = $label.' : '.implode(' à ', $value).' mots, signature comprise';
            } elseif (is_array($value) && array_is_list($value)) {
                foreach ($value as $item) {
                    $rules['W'.++$number] = $label.' : '.self::render($item);
                }
            } elseif (self::render($value) !== '') {
                $rules['W'.++$number] = $label.' : '.self::render($value);
            }
        }

        $cvLines = [];
        $number = 0;

        foreach (CvVersion::query()->orderBy('id')->get() as $cv) {
            $cvLines['K'.++$number] = implode(' — ', array_filter([
                'Version de CV « '.$cv->key.' » : '.$cv->name,
                filled($cv->title) ? 'titre : '.$cv->title : null,
                filled($cv->audience) ? 'public : '.$cv->audience : null,
                $cv->target_roles ? 'postes : '.self::render($cv->target_roles) : null,
            ]));
        }

        if (filled($writing['cv']['choose'] ?? null)) {
            $cvLines['K'.++$number] = 'Choix du CV : '.self::render($writing['cv']['choose']);
        }

        return [
            ['Accroche', $pitch],
            ['Règles d\'écriture des lettres', $rules],
            ['Versions du CV', $cvLines],
        ];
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
