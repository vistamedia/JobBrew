<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * AI analysis state of an offer (offers.analysis_status).
 *
 * Empty when no analysis is due: an excerpt waits for its full text, a
 * filtered offer is never analysed. Values are stored in English; labels are
 * shown in French in Filament (decision 0031).
 */
enum AnalysisStatus: string implements HasColor, HasLabel
{
    /** Full offer that passed the filters: waits for its analysis, or for the daily cap or monthly budget to free up. */
    case Pending = 'pending';
    case Done = 'done';
    /** Two invalid answers, or an error after every retry. */
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'À analyser',
            self::Done => 'Analysée',
            self::Failed => 'Analyse en échec',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Done => 'success',
            self::Failed => 'danger',
        };
    }
}
