<?php

namespace App\Profile;

/**
 * Keys of the master profile settings (profile_settings.key) and their French labels.
 *
 * Every key of the "settings" object of the profile JSON is stored as is; "identity",
 * "pending" and the import metadata ("source") are stored alongside (decision 0028).
 */
final class ProfileSettingKey
{
    public const array LABELS = [
        'identity' => 'Identité',
        'positioning' => 'Positionnement',
        'pitch' => 'Accroche',
        'target_roles' => 'Postes visés',
        'locations' => 'Lieux',
        'contracts' => 'Contrats',
        'working_time' => 'Temps de travail',
        'salary' => 'Salaire',
        'companies' => 'Entreprises visées',
        'exclusion_filters' => 'Filtres rédhibitoires',
        'not_claimed' => 'Compétences non revendiquées',
        'education' => 'Formation',
        'verdict_rules' => 'Règles de verdict',
        'pace' => 'Rythme des candidatures',
        'writing_rules' => "Règles d'écriture",
        'forbidden_rules' => 'Ce qui ne doit jamais être écrit',
        'forbidden_terms' => 'Termes interdits',
        'tracking' => 'Suivi des candidatures',
        'pending' => 'Informations à compléter',
        'source' => 'Origine du profil',
    ];

    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? $key;
    }
}
