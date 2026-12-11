<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Task of an AI call (ai_calls.purpose).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum AiPurpose: string implements HasLabel
{
    case OfferAnalysis = 'offer_analysis';
    case AlertExtraction = 'alert_extraction';
    case ConnectionCheck = 'connection_check';
    case ResponseDossier = 'response_dossier';
    case LetterRegeneration = 'letter_regeneration';

    public function getLabel(): string
    {
        return match ($this) {
            self::OfferAnalysis => 'Analyse d\'une offre',
            self::AlertExtraction => 'Lecture d\'un e-mail d\'alerte',
            self::ConnectionCheck => 'Essai de connexion',
            self::ResponseDossier => 'Dossier de réponse',
            self::LetterRegeneration => 'Nouvelle version de lettre',
        };
    }
}
