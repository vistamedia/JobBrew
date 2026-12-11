<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where an offer comes from (sources.type).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum SourceType: string implements HasLabel
{
    case FranceTravail = 'france_travail';
    case GmailLinkedin = 'gmail_linkedin';
    case GmailWttj = 'gmail_wttj';
    case GmailFreework = 'gmail_freework';
    /** Alert e-mail of a platform without parser, read by the AI fallback (decision 0059). */
    case GmailOther = 'gmail_other';
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::FranceTravail => 'France Travail',
            self::GmailLinkedin => 'Alerte LinkedIn',
            self::GmailWttj => 'Alerte Welcome to the Jungle',
            self::GmailFreework => 'Alerte Free-Work',
            self::GmailOther => 'Autre alerte e-mail',
            self::Manual => 'Saisie manuelle',
        };
    }
}
