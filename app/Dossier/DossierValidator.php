<?php

namespace App\Dossier;

use App\Analysis\AnalysisValidator;
use App\Analysis\ProfileDigest;
use App\Ingestion\Normalization\Text;

/**
 * Checks an answer of the model before it becomes a response dossier or a
 * letter version (decisions 0066 and 0068):
 *
 * 1. The JSON schema of the prompt, the same one sent to both drivers.
 * 2. The rules of the specification that JobBrew can count: 4 to 6 arguments,
 *    each on a requirement of the analysis with a proof that exists in the
 *    profile; a weakness for every requirement with a gap; 2 or 3 letters on
 *    different angles, each within the length of the profile, signature
 *    included, with its arguments, pros and cons; a recommendation naming a
 *    letter and a CV version of the profile.
 *
 * An error makes the answer invalid (one more attempt, then failure); a quote
 * that cannot be found in the offer is only dropped, with a warning.
 */
final readonly class DossierValidator
{
    public const int MIN_ARGUMENTS = 4;

    public const int MAX_ARGUMENTS = 6;

    public const int MIN_LETTERS = 2;

    public const int MAX_LETTERS = 3;

    public function __construct(private AnalysisValidator $schemas) {}

    /**
     * @param  array<string, mixed>  $data  Answer of the model.
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $analysis  Analysis of the offer (offers.analysis).
     * @param  list<string>  $cvKeys  Keys of the CV versions of the profile.
     * @return array{errors: list<string>, warnings: list<string>, dossier: array<string, mixed>}
     */
    public function check(array $data, array $schema, ProfileDigest $profile, array $analysis, string $offerText, LetterRules $rules, array $cvKeys): array
    {
        $errors = $this->schemas->schemaErrors($data, $schema);

        if ($errors !== []) {
            return ['errors' => $errors, 'warnings' => [], 'dossier' => []];
        }

        $warnings = [];
        $foldedOffer = Text::fold($offerText);
        $requirements = self::requirementsById($analysis);

        // 1. Reading of the offer.
        $expectations = [];

        if ($data['reading']['expectations'] === []) {
            $errors[] = 'reading.expectations : aucune attente ; il en faut au moins une.';
        }

        foreach ($data['reading']['expectations'] as $item) {
            $expectations[] = [
                'expectation' => trim($item['expectation']),
                'kind' => $item['kind'],
                'quote' => $this->quote($item['quote'], $foldedOffer, $warnings),
            ];
        }

        foreach (['reader_detail', 'what_matters'] as $field) {
            if (trim($data['reading'][$field]) === '') {
                $errors[] = "reading.{$field} : vide.";
            }
        }

        // 2. Arguments: each on a requirement, with proofs of the profile.
        $arguments = [];
        $count = count($data['arguments']);

        if ($count < self::MIN_ARGUMENTS || $count > self::MAX_ARGUMENTS) {
            $errors[] = 'arguments : '.$count.' argument'.($count > 1 ? 's' : '').' ; il en faut de '.self::MIN_ARGUMENTS.' à '.self::MAX_ARGUMENTS.'.';
        }

        foreach ($data['arguments'] as $index => $item) {
            $id = 'A'.($index + 1);
            $label = "arguments[{$index}] ({$id})";
            $requirement = trim($item['requirement']);

            if (! array_key_exists($requirement, $requirements)) {
                $errors[] = "{$label} : requirement « {$requirement} » n'est pas une exigence de l'analyse (".self::range($requirements).').';
            }

            $arguments[] = [
                'id' => $id,
                'claim' => trim($item['claim']),
                'requirement' => $requirement,
                'requirement_label' => $requirements[$requirement]['requirement'] ?? null,
                'proofs' => $this->proofs($item['proofs'], $profile, $label, $errors),
                'strength' => $item['strength'],
            ];

            if (trim($item['claim']) === '') {
                $errors[] = "{$label} : claim vide.";
            }
        }

        // 3. Weaknesses: every gap of the analysis is covered.
        $weaknesses = [];
        $covered = [];

        foreach ($data['weaknesses'] as $index => $item) {
            $requirement = trim($item['requirement']);

            if ($requirement !== '' && ! array_key_exists($requirement, $requirements)) {
                $errors[] = "weaknesses[{$index}] : requirement « {$requirement} » n'est pas une exigence de l'analyse ; \"\" pour un critère.";
                $requirement = '';
            }

            if (trim($item['weakness']) === '' || trim($item['advice']) === '') {
                $errors[] = "weaknesses[{$index}] : weakness et advice sont obligatoires.";
            }

            $covered[$requirement] = true;
            $weaknesses[] = [
                'requirement' => $requirement === '' ? null : $requirement,
                'requirement_label' => $requirements[$requirement]['requirement'] ?? null,
                'gap' => $requirements[$requirement]['gap'] ?? null,
                'weakness' => trim($item['weakness']),
                'approach' => $item['approach'],
                'advice' => trim($item['advice']),
            ];
        }

        foreach ($requirements as $id => $requirement) {
            if (in_array($requirement['gap'] ?? 'none', ['minor', 'major'], true) && ! isset($covered[$id])) {
                $errors[] = "weaknesses : l'exigence {$id} « {$requirement['requirement']} » a un écart dans l'analyse et n'a pas de point faible.";
            }
        }

        // 4. Letters.
        $letters = [];
        $count = count($data['letters']);
        $argumentIds = array_column($arguments, 'id');

        if ($count < self::MIN_LETTERS || $count > self::MAX_LETTERS) {
            $errors[] = 'letters : '.$count.' lettre'.($count > 1 ? 's' : '').' ; il en faut '.self::MIN_LETTERS.' ou '.self::MAX_LETTERS.'.';
        }

        $angles = [];

        foreach ($data['letters'] as $index => $item) {
            $label = 'letters['.$index.'] (version '.($index + 1).')';
            $letters[] = $this->letter($item, $label, $argumentIds, $rules, $foldedOffer, $errors, $warnings);
            $angle = Text::fold($item['angle']);

            if (isset($angles[$angle])) {
                $errors[] = "{$label} : même angle que la version {$angles[$angle]} ; chaque version a son angle.";
            }

            $angles[$angle] ??= $index + 1;
        }

        // 5. Recommendation: a letter of the list, a CV version of the profile.
        $recommendation = $data['recommendation'];
        $cv = trim($recommendation['cv_version']);

        if ($recommendation['letter'] < 1 || $recommendation['letter'] > $count) {
            $errors[] = "recommendation.letter : {$recommendation['letter']} ; doit désigner une des {$count} versions (1 à {$count}).";
        }

        if (trim($recommendation['reason']) === '') {
            $errors[] = 'recommendation.reason : vide.';
        }

        if ($cvKeys !== [] && ! in_array($cv, $cvKeys, true)) {
            $errors[] = "recommendation.cv_version : « {$cv} » n'est pas une version du CV du profil (".implode(', ', $cvKeys).').';
        }

        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'dossier' => [
                'reading' => [
                    'expectations' => $expectations,
                    'probable_reader' => $data['reading']['probable_reader'],
                    'reader_detail' => trim($data['reading']['reader_detail']),
                    'what_matters' => trim($data['reading']['what_matters']),
                ],
                'arguments' => $arguments,
                'weaknesses' => $weaknesses,
                'letters' => $letters,
                'recommendation' => [
                    'letter' => $recommendation['letter'],
                    'reason' => trim($recommendation['reason']),
                    'cv_version' => $cv === '' ? null : $cv,
                    'cv_reason' => trim($recommendation['cv_reason']),
                ],
            ],
        ];
    }

    /**
     * A new version of a letter, asked with an instruction (decision 0068).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $argumentIds  Arguments of the dossier (A1, A2...).
     * @return array{errors: list<string>, warnings: list<string>, letter: array<string, mixed>}
     */
    public function checkRegeneration(array $data, array $schema, array $argumentIds, string $offerText, LetterRules $rules): array
    {
        $errors = $this->schemas->schemaErrors($data, $schema);

        if ($errors !== []) {
            return ['errors' => $errors, 'warnings' => [], 'letter' => []];
        }

        $warnings = [];
        $letter = $this->letter($data, 'lettre', $argumentIds, $rules, Text::fold($offerText), $errors, $warnings);

        return ['errors' => $errors, 'warnings' => $warnings, 'letter' => $letter];
    }

    /**
     * Requirements of the analysis by their number in the prompt (R1, R2...).
     *
     * @param  array<string, mixed>  $analysis
     * @return array<string, array<string, mixed>>
     */
    public static function requirementsById(array $analysis): array
    {
        $requirements = [];

        foreach (array_values($analysis['requirements'] ?? []) as $index => $requirement) {
            $requirements['R'.($index + 1)] = $requirement;
        }

        return $requirements;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<string>  $argumentIds
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    private function letter(array $item, string $label, array $argumentIds, LetterRules $rules, string $foldedOffer, array &$errors, array &$warnings): array
    {
        $body = trim(str_replace("\r\n", "\n", $item['body']));
        $words = LetterText::words($body);
        $signed = $rules->sign($body);
        $total = LetterText::words($signed);

        if ($total < $rules->minWords || $total > $rules->maxWords) {
            $errors[] = "{$label} : {$words} mots sans la signature ({$total} avec) ; il en faut de {$rules->bodyMinWords()} à {$rules->bodyMaxWords()} sans la signature ({$rules->minWords} à {$rules->maxWords} avec).";
        }

        $highlighted = array_values(array_unique(array_map('trim', $item['highlighted_arguments'])));

        if ($highlighted === []) {
            $errors[] = "{$label} : highlighted_arguments vide ; au moins un argument du dossier.";
        }

        foreach ($highlighted as $id) {
            if (! in_array($id, $argumentIds, true)) {
                $errors[] = "{$label} : l'argument « {$id} » n'existe pas (".($argumentIds === [] ? 'aucun argument' : implode(', ', $argumentIds)).').';
            }
        }

        $pros = array_values(array_filter(array_map('trim', $item['pros']), 'strlen'));
        $cons = array_values(array_filter(array_map('trim', $item['cons']), 'strlen'));

        if ($pros === [] || $cons === []) {
            $errors[] = "{$label} : au moins un avantage (pros) et un inconvénient (cons).";
        }

        foreach (['angle', 'target_reader'] as $field) {
            if (trim($item[$field]) === '') {
                $errors[] = "{$label} : {$field} vide.";
            }
        }

        return [
            'angle' => trim($item['angle']),
            'target_reader' => trim($item['target_reader']),
            'highlighted_arguments' => $highlighted,
            'offer_quote' => $this->quote($item['offer_quote'], $foldedOffer, $warnings) ?: null,
            'body' => $signed,
            'pros' => $pros,
            'cons' => $cons,
        ];
    }

    /**
     * @param  list<string>  $ids
     * @param  list<string>  $errors
     * @return list<array{id: string, text: string}>
     */
    private function proofs(array $ids, ProfileDigest $profile, string $label, array &$errors): array
    {
        $proofs = [];

        foreach (array_values(array_unique(array_map('trim', $ids))) as $id) {
            if ($id === '') {
                continue;
            }

            if (! $profile->has($id)) {
                $errors[] = "{$label} : la preuve « {$id} » n'existe pas dans le profil.";

                continue;
            }

            if (str_starts_with($id, 'X')) {
                $errors[] = "{$label} : « {$id} » est une compétence non revendiquée, jamais une preuve.";

                continue;
            }

            $proofs[] = ['id' => $id, 'text' => $profile->lines[$id]];
        }

        if ($proofs === []) {
            $errors[] = "{$label} : aucune preuve valable ; au moins une ligne du profil.";
        }

        return $proofs;
    }

    /**
     * A quote of the offer, dropped with a warning when it cannot be found.
     *
     * @param  list<string>  $warnings
     */
    private function quote(string $quote, string $foldedOffer, array &$warnings): string
    {
        $quote = trim($quote);

        if ($quote !== '' && ! Text::containsPhrase($foldedOffer, $quote)) {
            $warnings[] = "Citation introuvable dans l'offre, retirée : « {$quote} ».";

            return '';
        }

        return $quote;
    }

    /**
     * @param  array<string, mixed>  $requirements
     */
    private static function range(array $requirements): string
    {
        $ids = array_keys($requirements);

        return $ids === [] ? 'aucune' : implode(', ', $ids);
    }
}
