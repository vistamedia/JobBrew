<?php

namespace App\Ingestion\FranceTravail;

use App\Enums\OfferTextSource;
use App\Enums\SourceType;
use App\Ingestion\IncomingOffer;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads an offer of the France Travail API "Offres d'emploi v2".
 *
 * The field names follow the public documentation; step 4 checks them against
 * real responses. The JSON text is kept untouched as the raw payload.
 */
final class FranceTravailOffer
{
    /** Contract codes of the API, as shown in Filament. */
    private const array CONTRACTS = [
        'CDI' => 'CDI',
        'CDD' => 'CDD',
        'MIS' => 'Intérim',
        'SAI' => 'Saisonnier',
        'LIB' => 'Indépendant',
        'FRA' => 'Franchise',
        'DDI' => 'CDD d\'insertion',
        'DIN' => 'CDI intérimaire',
        'TTI' => 'Intérim',
        'CCE' => 'Création d\'entreprise',
    ];

    public static function fromPayload(string $json): IncomingOffer
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($data) || blank($data['id'] ?? null) || blank($data['intitule'] ?? null)) {
            throw new InvalidArgumentException('Offre France Travail sans identifiant ou sans intitulé.');
        }

        $id = (string) $data['id'];
        $place = is_array($data['lieuTravail'] ?? null) ? $data['lieuTravail'] : [];
        $salary = is_array($data['salaire'] ?? null) ? $data['salaire'] : [];

        return new IncomingOffer(
            source: SourceType::FranceTravail,
            title: trim((string) $data['intitule']),
            externalId: $id,
            url: self::string($data['origineOffre']['urlOrigine'] ?? null)
                ?? 'https://candidat.francetravail.fr/offres/recherche/detail/'.rawurlencode($id),
            company: self::string($data['entreprise']['nom'] ?? null),
            location: self::string($place['libelle'] ?? null),
            contractType: self::contract($data),
            salaryText: self::string($salary['libelle'] ?? null) ?? self::string($salary['commentaire'] ?? null),
            description: self::string($data['description'] ?? null),
            descriptionSource: OfferTextSource::Api,
            publishedAt: self::date($data['dateCreation'] ?? null),
            rawPayload: $json,
            latitude: is_numeric($place['latitude'] ?? null) ? (float) $place['latitude'] : null,
            longitude: is_numeric($place['longitude'] ?? null) ? (float) $place['longitude'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function contract(array $data): ?string
    {
        $code = self::string($data['typeContrat'] ?? null);
        $contract = $code === null ? self::string($data['typeContratLibelle'] ?? null) : (self::CONTRACTS[strtoupper($code)] ?? self::string($data['typeContratLibelle'] ?? null) ?? $code);
        $nature = mb_strtolower((string) ($data['natureContrat'] ?? ''));

        if (($data['alternance'] ?? false) === true || str_contains($nature, 'apprentissage') || str_contains($nature, 'professionnalisation')) {
            $contract = trim(($contract ?? '').' (alternance)');
        }

        return $contract;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        $value = self::string($value);

        // Laravel sets the default time zone to the application's (Europe/Paris).
        return $value === null ? null : CarbonImmutable::parse($value)->setTimezone(date_default_timezone_get());
    }

    private static function string(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }
}
