<?php

namespace App\Dossier;

use App\Models\LetterVersion;
use App\Models\Offer;
use App\Models\ResponseDossier;
use App\Models\Setting;

/**
 * The user messages of the response dossier and of a letter regeneration
 * (decision 0066): the offer as received, its full text untouched, its
 * analysis with numbered requirements (R1, R2...), the "old or recycled"
 * signal; for a regeneration, the arguments of the dossier, the letter to
 * rewrite and the instruction; on a second attempt, the errors of the first.
 */
final class DossierPrompt
{
    private const array LEVELS = ['beginner' => 'débutant', 'intermediate' => 'intermédiaire', 'advanced' => 'avancé', 'expert' => 'expert', 'unspecified' => 'non précisé'];

    private const array GAPS = ['none' => 'aucun', 'minor' => 'petit écart (minor)', 'major' => 'écart net (major)'];

    private const array CRITERIA = ['location' => 'Lieu', 'contract' => 'Contrat', 'salary' => 'Salaire', 'remote' => 'Télétravail', 'role' => 'Poste et technologies'];

    private const array STATUSES = ['ok' => 'conforme', 'negotiable' => 'à négocier', 'blocking' => 'rédhibitoire'];

    /**
     * @param  list<string>  $errors
     */
    public static function forDossier(Offer $offer, array $errors = []): string
    {
        return self::join([
            ...self::offer($offer, '# Offre à laquelle répondre'),
            ...self::analysis($offer),
            ...self::errors($errors),
        ]);
    }

    /**
     * @param  list<string>  $errors
     */
    public static function forRegeneration(Offer $offer, ResponseDossier $dossier, LetterVersion $base, string $instruction, array $errors = []): string
    {
        $lines = [...self::offer($offer, '# Offre'), ...self::analysis($offer), '## Arguments du dossier', ''];

        foreach ($dossier->arguments ?? [] as $argument) {
            $lines[] = sprintf(
                '[%s] %s — exigence %s — preuves : %s — force : %s',
                $argument['id'],
                $argument['claim'],
                $argument['requirement'],
                implode(', ', array_column($argument['proofs'], 'id')),
                $argument['strength'],
            );
        }

        array_push(
            $lines,
            '',
            '## Lettre à réécrire',
            '',
            'Angle : '.$base->angle,
            'Lecteur visé : '.($base->target_reader ?? '—'),
            '',
            $base->finalText(),
            '',
            '## Consigne',
            '',
            trim($instruction),
            ...self::errors($errors),
        );

        return self::join($lines);
    }

    /**
     * @return list<string>
     */
    private static function offer(Offer $offer, string $title): array
    {
        $facts = array_filter([
            'Intitulé' => $offer->title,
            'Entreprise' => $offer->company,
            'Lieu' => $offer->location,
            'Contrat' => $offer->contract_type,
            'Télétravail' => $offer->remote,
            'Salaire' => $offer->salary_text,
            'Publiée le' => $offer->published_at?->format('d/m/Y'),
        ], fn (?string $value): bool => filled($value));

        $lines = [$title, ''];

        foreach ($facts as $label => $value) {
            $lines[] = "{$label} : {$value}";
        }

        [$days, $reposts] = Setting::recycledThresholds();

        if ($offer->isRecycled($days, $reposts)) {
            $lines[] = sprintf(
                'Signal : offre ancienne ou recyclée (en ligne depuis %d jours, %d republication%s).',
                $offer->onlineDays() ?? 0,
                $offer->repost_count,
                $offer->repost_count > 1 ? 's' : '',
            );
        }

        array_push($lines, '', '## Texte intégral de l\'offre', '', (string) $offer->description, '');

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function analysis(Offer $offer): array
    {
        $analysis = $offer->analysis ?? [];
        $lines = ['## Analyse de l\'offre', '', 'Exigences :'];

        foreach (DossierValidator::requirementsById($analysis) as $id => $requirement) {
            $lines[] = sprintf(
                '[%s] %s — niveau demandé : %s — compétence du profil : %s — preuves : %s — écart : %s — %s',
                $id,
                $requirement['requirement'],
                self::LEVELS[$requirement['required_level']] ?? $requirement['required_level'],
                $requirement['skill'] === null ? 'aucune' : $requirement['skill'].' ('.$requirement['skill_name'].', '.(self::LEVELS[$requirement['profile_level']] ?? '?').')',
                $requirement['proofs'] === [] ? 'aucune' : implode(', ', array_column($requirement['proofs'], 'id')),
                self::GAPS[$requirement['gap']] ?? $requirement['gap'],
                $requirement['comment'],
            );
        }

        $lines[] = '';
        $lines[] = 'Critères :';

        foreach (self::CRITERIA as $key => $label) {
            if (isset($analysis['criteria'][$key])) {
                $lines[] = sprintf('- %s : %s — %s', $label, self::STATUSES[$analysis['criteria'][$key]['status']] ?? $analysis['criteria'][$key]['status'], $analysis['criteria'][$key]['comment']);
            }
        }

        array_push($lines, '', 'Verdict : '.($offer->verdict?->getLabel() ?? '—').' (score '.($offer->score ?? '—').'). '.($offer->verdict_reason ?? ''), '');

        return $lines;
    }

    /**
     * @param  list<string>  $errors
     * @return list<string>
     */
    private static function errors(array $errors): array
    {
        if ($errors === []) {
            return [];
        }

        $lines = ['', '## Ta réponse précédente était invalide', '', 'Corrige ces points et réponds de nouveau, en entier :'];

        foreach ($errors as $error) {
            $lines[] = '- '.$error;
        }

        return $lines;
    }

    /**
     * @param  list<string>  $lines
     */
    private static function join(array $lines): string
    {
        return rtrim(implode("\n", $lines))."\n";
    }
}
