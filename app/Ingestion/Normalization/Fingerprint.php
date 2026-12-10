<?php

namespace App\Ingestion\Normalization;

/**
 * Fingerprint of an offer for deduplication: normalised company, title and city.
 *
 * Gender markers ("H/F"), contract words, legal forms and small words are left
 * out, so "Développeur PHP (H/F) - CDI" at "Verdanix SAS" and "Développeur PHP"
 * at "Verdanix" match. Without a company, a title or a city there is no
 * fingerprint: too many offers would share it (decision 0040).
 */
final class Fingerprint
{
    private const array TITLE_NOISE = [
        'h', 'f', 'x', 'nb', 'm', 'hf', 'fh', 'cdi', 'cdd',
        'et', 'de', 'du', 'des', 'la', 'le', 'les', 'l', 'd', 'en', 'a', 'au', 'aux', 'pour', 'un', 'une', 'and', 'of',
    ];

    private const array COMPANY_NOISE = [
        'sas', 'sasu', 'sa', 'sarl', 'eurl', 'snc', 'sca', 'gie', 'ltd', 'limited', 'inc', 'gmbh', 'llc',
        'group', 'groupe', 'holding', 'france', 'et', 'de', 'du', 'des', 'la', 'le', 'les', 'l', 'd',
    ];

    public static function of(?string $company, ?string $title, ?string $cityKey): ?string
    {
        $company = self::company($company);
        $title = self::title($title);
        $cityKey = trim((string) $cityKey);

        if ($company === '' || $title === '' || $cityKey === '') {
            return null;
        }

        return hash('sha256', "{$company}|{$title}|{$cityKey}");
    }

    public static function title(?string $title): string
    {
        return Text::withoutWords(Text::fold($title), self::TITLE_NOISE);
    }

    public static function company(?string $company): string
    {
        return Text::withoutWords(Text::fold($company), self::COMPANY_NOISE);
    }
}
