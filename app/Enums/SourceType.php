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
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::FranceTravail => 'France Travail',
            self::GmailLinkedin => 'Alerte LinkedIn',
            self::GmailWttj => 'Alerte Welcome to the Jungle',
            self::GmailFreework => 'Alerte Free-Work',
            self::Manual => 'Saisie manuelle',
        };
    }
}
