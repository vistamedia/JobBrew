<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Outcome of an AI call (ai_calls.status).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum AiCallStatus: string implements HasColor, HasLabel
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    /** The model answered, but outside the schema or the rules of the analysis. */
    case Invalid = 'invalid';
    /** Error, refusal or timeout: no usable answer. */
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Running => 'En cours',
            self::Succeeded => 'Réussi',
            self::Invalid => 'Réponse invalide',
            self::Failed => 'Échec',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Succeeded => 'success',
            self::Invalid => 'warning',
            self::Failed => 'danger',
        };
    }
}
