<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Whether the full text of an offer is known (offers.completeness).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum OfferCompleteness: string implements HasLabel
{
    case Excerpt = 'excerpt';
    case Full = 'full';

    public function getLabel(): string
    {
        return match ($this) {
            self::Excerpt => 'Extrait',
            self::Full => 'Texte complet',
        };
    }
}
