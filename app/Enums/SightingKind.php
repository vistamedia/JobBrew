<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Why an offer was seen again (offer_sightings.kind).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum SightingKind: string implements HasLabel
{
    case Duplicate = 'duplicate';
    case Repost = 'repost';

    public function getLabel(): string
    {
        return match ($this) {
            self::Duplicate => 'Doublon',
            self::Repost => 'Republication',
        };
    }
}
