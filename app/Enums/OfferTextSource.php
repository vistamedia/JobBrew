<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Origin of a full offer text (offer_texts.source).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum OfferTextSource: string implements HasLabel
{
    case Api = 'api';
    case Web = 'web';
    case Email = 'email';
    case Paste = 'paste';

    public function getLabel(): string
    {
        return match ($this) {
            self::Api => 'API France Travail',
            self::Web => 'Site France Travail',
            self::Email => 'E-mail d\'alerte',
            self::Paste => 'Texte collé',
        };
    }
}
