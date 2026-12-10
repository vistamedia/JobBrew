<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Outcome of a run (runs.status).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum RunStatus: string implements HasColor, HasLabel
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Partial = 'partial';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Running => 'En cours',
            self::Succeeded => 'Réussi',
            self::Partial => 'Partiel',
            self::Failed => 'Échec',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Succeeded => 'success',
            self::Partial => 'warning',
            self::Failed => 'danger',
        };
    }
}
