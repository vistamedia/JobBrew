<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Verdict of an offer (offers.verdict).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum Verdict: string implements HasColor, HasLabel
{
    case Yes = 'yes';
    case Maybe = 'maybe';
    case No = 'no';
    case Incomplete = 'incomplete';

    public function getLabel(): string
    {
        return match ($this) {
            self::Yes => 'Oui',
            self::Maybe => 'Peut-être',
            self::No => 'Non',
            self::Incomplete => 'À compléter',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Yes => 'success',
            self::Maybe => 'warning',
            self::No => 'danger',
            self::Incomplete => 'gray',
        };
    }
}
