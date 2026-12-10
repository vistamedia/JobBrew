<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Change kept in the master profile history (profile_revisions.event).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum RevisionEvent: string implements HasColor, HasLabel
{
    case Updated = 'updated';
    case Deleted = 'deleted';

    public function getLabel(): string
    {
        return match ($this) {
            self::Updated => 'Modification',
            self::Deleted => 'Suppression',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Updated => 'warning',
            self::Deleted => 'danger',
        };
    }
}
