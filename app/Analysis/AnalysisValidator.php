<?php

namespace App\Analysis;

use App\Enums\SkillLevel;
use App\Ingestion\Normalization\Text;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Checks an answer of the model before it becomes an analysis (decision 0056):
 *
 * 1. The JSON schema of the prompt, the same one sent to both drivers.
 * 2. The rules of the specification: every cited line exists in the profile;
 *    the level of the profile always comes from the database; a gap is never
 *    smaller than the difference of levels implies; the verdict follows the
 *    rules (yes, maybe, no); the score is between 0 and 100.
 *
 * An error makes the answer invalid (one more attempt, then "Analyse en
 * échec"); a quote that cannot be found in the offer is only dropped.
 */
final class AnalysisValidator
{
    private const array LEVELS = ['beginner' => SkillLevel::Beginner, 'intermediate' => SkillLevel::Intermediate, 'advanced' => SkillLevel::Advanced, 'expert' => SkillLevel::Expert];

    private const array GAP_RANK = ['none' => 0, 'minor' => 1, 'major' => 2];

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $schema
     * @return array{errors: list<string>, analysis: array<string, mixed>}
     */
    public function check(array $data, array $schema, ProfileDigest $profile, string $offerText): array
    {
        $errors = $this->schemaErrors($data, $schema);

        if ($errors !== []) {
            return ['errors' => $errors, 'analysis' => []];
        }

        $requirements = [];
        $warnings = [];
        $foldedOffer = Text::fold($offerText);

        if (count($data['requirements']) === 0) {
            $errors[] = 'requirements : aucune exigence ; l\'offre en a forcément.';
        }

        foreach ($data['requirements'] as $index => $item) {
            $label = 'requirements['.$index.'] « '.$item['requirement'].' »';
            $skill = trim($item['skill']);
            $profileLevel = null;

            if ($skill !== '') {
                if (! array_key_exists($skill, $profile->skills)) {
                    $errors[] = "{$label} : skill « {$skill} » n'est pas une ligne de compétence du profil (S1, S2…).";
                } else {
                    $profileLevel = $profile->skillLevel($skill);
                }
            }

            $proofs = [];

            foreach (array_values(array_unique(array_map('trim', $item['proofs']))) as $id) {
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

            $required = self::LEVELS[$item['required_level']] ?? null;

            if ($required !== null && $profileLevel !== null) {
                $difference = $required->rank() - $profileLevel->rank();
                $minimum = $difference >= 2 ? 'major' : ($difference === 1 ? 'minor' : 'none');

                if (self::GAP_RANK[$item['gap']] < self::GAP_RANK[$minimum]) {
                    $errors[] = "{$label} : l'offre demande le niveau {$required->getLabel()}, le profil ({$skill}) est au niveau {$profileLevel->getLabel()} : l'écart est au moins « {$minimum} ».";
                }
            }

            if ($skill === '' && $proofs === [] && $item['gap'] === 'none') {
                $errors[] = "{$label} : une exigence sans compétence ni preuve du profil n'est jamais « none ».";
            }

            $quote = trim($item['quote']);

            if ($quote !== '' && ! Text::containsPhrase($foldedOffer, $quote)) {
                $warnings[] = "Citation introuvable dans l'offre, retirée : « {$quote} ».";
                $quote = '';
            }

            $requirements[] = [
                'requirement' => trim($item['requirement']),
                'quote' => $quote,
                'required_level' => $item['required_level'],
                'skill' => $skill === '' ? null : $skill,
                'skill_name' => $skill !== '' ? ($profile->skills[$skill] ?? null)?->name : null,
                'profile_level' => $profileLevel?->value,
                'proofs' => $proofs,
                'gap' => $item['gap'],
                'comment' => trim($item['comment']),
            ];
        }

        $criteria = $data['criteria'];
        $statuses = array_column($criteria, 'status');
        $gaps = array_count_values(array_column($data['requirements'], 'gap'));
        $majors = $gaps['major'] ?? 0;
        $minors = $gaps['minor'] ?? 0;
        $blocking = in_array('blocking', $statuses, true);
        $negotiable = in_array('negotiable', $statuses, true);
        $verdict = $data['verdict'];

        if (($blocking || $majors >= 2) && $verdict !== 'no') {
            $errors[] = "verdict : « {$verdict} » alors qu'il y a ".($blocking ? 'un critère blocking' : "{$majors} écarts major").' : le verdict doit être « no ».';
        } elseif (! $blocking && $majors < 2 && $verdict === 'no') {
            $errors[] = 'verdict : « no » demande un critère blocking ou au moins deux écarts major.';
        } elseif ($verdict === 'yes' && ($majors > 0 || $minors > 1 || $negotiable)) {
            $errors[] = 'verdict : « yes » demande aucun écart major, au plus un écart minor et tous les critères ok ; le verdict doit être « maybe ».';
        }

        if ($data['score'] < 0 || $data['score'] > 100) {
            $errors[] = 'score : doit être compris entre 0 et 100.';
        }

        if (trim($data['verdict_reason']) === '') {
            $errors[] = 'verdict_reason : vide.';
        }

        return [
            'errors' => $errors,
            'analysis' => [
                'requirements' => $requirements,
                'criteria' => array_map(fn (array $criterion): array => ['status' => $criterion['status'], 'comment' => trim($criterion['comment'])], $criteria),
                'verdict' => $verdict,
                'verdict_reason' => trim($data['verdict_reason']),
                'score' => $data['score'],
                'warnings' => $warnings,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function schemaErrors(array $data, array $schema): array
    {
        $validator = new Validator;
        $validator->setMaxErrors(20);

        $result = $validator->validate(
            json_decode(json_encode($data, JSON_THROW_ON_ERROR)),
            json_encode($schema, JSON_THROW_ON_ERROR),
        );

        if ($result->isValid()) {
            return [];
        }

        $errors = [];

        foreach ((new ErrorFormatter)->format($result->error()) as $path => $messages) {
            foreach ($messages as $message) {
                $errors[] = ($path === '/' ? 'réponse' : ltrim($path, '/')).' : '.$message;
            }
        }

        return $errors;
    }
}
