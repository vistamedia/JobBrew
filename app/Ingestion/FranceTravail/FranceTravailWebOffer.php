<?php

namespace App\Ingestion\FranceTravail;

use App\Enums\OfferTextSource;
use App\Enums\SourceType;
use App\Ingestion\IncomingOffer;
use App\Models\SearchResult;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads the JSON that the offer page of candidat.francetravail.fr loads for
 * every visitor (/api-descriptifoffre/offre/{id}), fetched by the robot
 * (decision 0045). The JSON text is kept untouched as the raw payload.
 *
 * The full text joins the description and the structured parts of the page
 * (company, experience, skills, languages, salary...), each under its French
 * label, so the analysis sees everything the page shows.
 */
final class FranceTravailWebOffer
{
    /** Structured parts appended to the description, in the order of the page. */
    private const array SECTIONS = [
        'descriptionEntreprise' => 'Entreprise',
        'syntheseSecteurActivite' => 'Secteur d\'activité',
        'syntheseContrat' => 'Contrat',
        'syntheseHoraire' => 'Durée du travail',
        'conditionTravailPoste.listeLibelleTypeHoraire' => 'Horaires',
        'conditionTravailPoste.libelleConditionTravail' => 'Conditions de travail',
        'conditionTravailPoste.commentaireConditionTravail' => 'Précisions sur les conditions de travail',
        'deplacement' => 'Déplacements',
        'salaire' => 'Salaire',
        'listeAvantages' => 'Avantages',
        'experienceProfil.experience' => 'Expérience',
        'qualification' => 'Qualification',
        'listeFormation' => 'Formation',
        'listeCompetence' => 'Compétences',
        'listeSavoirEtre' => 'Savoir-être professionnels',
        'listeLangue' => 'Langues',
        'listePermis' => 'Permis',
        'publicCible' => 'Public visé',
    ];

    private const array MONTHS = [
        'janvier' => 1, 'février' => 2, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'août' => 8, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'décembre' => 12, 'decembre' => 12,
    ];

    public static function fromPayload(string $json, ?SearchResult $listed = null): IncomingOffer
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($data) || blank($data['referenceOffre'] ?? null) || blank($data['intituleOffre'] ?? null)) {
            throw new InvalidArgumentException('Fiche France Travail sans numéro ou sans intitulé.');
        }

        $id = (string) $data['referenceOffre'];
        $place = is_array($data['lieuTravail'] ?? null) ? $data['lieuTravail'] : [];
        $salary = self::string($data['salaire'] ?? null);
        [$salaryMin, $salaryMax] = self::salary($salary);

        return new IncomingOffer(
            source: SourceType::FranceTravail,
            title: trim((string) $data['intituleOffre']),
            externalId: $id,
            url: rtrim((string) config('jobbrew.france_travail.site_url'), '/').'/offres/recherche/detail/'.rawurlencode($id),
            company: self::string($data['etablissement']['libelleEnseigne'] ?? null) ?? $listed?->company,
            location: self::string($place['syntheseLieuTravail'] ?? null) ?? self::string($data['libelleCodeLieuTravail'] ?? null) ?? $listed?->location,
            contractType: self::contract($data) ?? $listed?->contract,
            salaryText: $salary,
            salaryMin: $salaryMin,
            salaryMax: $salaryMax,
            description: self::description($data),
            descriptionSource: OfferTextSource::Web,
            publishedAt: $listed?->published_on?->toImmutable() ?? self::date(self::string($data['dateDerniereModification'] ?? null)),
            rawPayload: $json,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function description(array $data): ?string
    {
        $parts = [];
        $description = self::string($data['descriptif'] ?? null);

        if ($description !== null) {
            $parts[] = rtrim($description);
        }

        foreach (self::SECTIONS as $path => $label) {
            $value = data_get($data, $path);
            $lines = self::lines($value);

            if ($path === 'experienceProfil.experience' && $lines !== [] && ($data['experienceProfil']['estUneExperienceIndispensable'] ?? false) === true) {
                $lines[0] .= ' (indispensable)';
            }

            if ($lines === []) {
                continue;
            }

            $parts[] = count($lines) === 1 && ! is_array($value)
                ? "{$label} : {$lines[0]}"
                : "{$label} :\n- ".implode("\n- ", $lines);
        }

        return $parts === [] ? null : implode("\n\n", $parts);
    }

    /**
     * Readable lines of a value of the page: a text, a list of texts, or a list
     * of objects whose texts are joined ("Anglais (Courant) (indispensable)").
     *
     * @return list<string>
     */
    private static function lines(mixed $value): array
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            $text = trim((string) $value);

            return $text === '' || in_array($text, ['Non disponible', 'Non renseigné'], true) ? [] : [$text];
        }

        if (! is_array($value)) {
            return [];
        }

        $lines = [];

        foreach ($value as $item) {
            if (is_array($item)) {
                $texts = [];
                $required = false;

                foreach ($item as $key => $field) {
                    if (is_string($field) && trim($field) !== '') {
                        $texts[] = trim($field);
                    } elseif ($field === true && str_contains(strtolower((string) $key), 'indispensable')) {
                        $required = true;
                    }
                }

                if ($texts !== []) {
                    $lines[] = implode(', ', $texts).($required ? ' (indispensable)' : '');
                }
            } else {
                array_push($lines, ...self::lines($item));
            }
        }

        return $lines;
    }

    /**
     * Contract from "CDI - Contrat travail", "CDD - 6 Mois", "Contrat d'apprentissage...".
     *
     * @param  array<string, mixed>  $data
     */
    private static function contract(array $data): ?string
    {
        $synthesis = self::string($data['syntheseContrat'] ?? null);

        if ($synthesis === null) {
            return null;
        }

        $contract = trim(explode(' - ', $synthesis)[0]);
        $folded = mb_strtolower($synthesis);

        if (str_contains($folded, 'apprentissage') || str_contains($folded, 'professionnalisation') || str_contains($folded, 'alternance')) {
            $contract .= ' (alternance)';
        }

        return $contract;
    }

    /**
     * Yearly range from "Mensuel de 55000.0 Euros à 65000.0 Euros". The site writes
     * "Mensuel" before yearly amounts too: an amount of 15 000 or more is taken as yearly.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private static function salary(?string $text): array
    {
        if ($text === null || preg_match('/^(Mensuel|Annuel|Horaire)\s+de\s+([\d.]+)\s*Euros(?:\s+à\s+([\d.]+)\s*Euros)?/u', $text, $match) !== 1) {
            return [null, null];
        }

        $yearly = function (string $amount) use ($match): ?int {
            $value = (float) $amount;

            return match ($match[1]) {
                'Annuel' => (int) round($value),
                'Mensuel' => (int) round($value >= 15000 ? $value : $value * 12),
                default => null,
            };
        };

        $min = $yearly($match[2]);
        $max = isset($match[3]) && $match[3] !== '' ? $yearly($match[3]) : $min;

        return [$min, $max];
    }

    /**
     * Day from "09 décembre 2026".
     */
    private static function date(?string $text): ?CarbonImmutable
    {
        if ($text === null || preg_match('/^(\d{1,2})\s+(\p{L}+)\s+(\d{4})$/u', trim($text), $match) !== 1) {
            return null;
        }

        $month = self::MONTHS[mb_strtolower($match[2])] ?? null;

        return $month === null ? null : CarbonImmutable::create((int) $match[3], $month, (int) $match[1]);
    }

    private static function string(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }
}
