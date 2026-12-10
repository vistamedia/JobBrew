<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What started a run (runs.trigger).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum RunTrigger: string implements HasLabel
{
    case Scheduled = 'scheduled';
    case CatchUp = 'catch_up';
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Planifié',
            self::CatchUp => 'Rattrapage',
            self::Manual => 'Manuel',
        };
    }
}
