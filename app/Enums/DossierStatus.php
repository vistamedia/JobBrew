<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Response dossier work of an offer (offers.dossier_status, decision 0067):
 * Claude prepares a dossier or a new letter version, or that work failed.
 * Empty when nothing is in progress.
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum DossierStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'En préparation',
            self::Failed => 'Échec',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Failed => 'danger',
        };
    }
}
