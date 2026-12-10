<?php

namespace App\Robot;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * What the France Travail robot did with an offer seen in a result page
 * (search_results.decision, decision 0045).
 */
enum ListingDecision: string implements HasColor, HasLabel
{
    /** Its title or excerpt holds a keyword of the search. */
    case FetchedKeyword = 'fetched_keyword';

    /** Its title holds a broad word: the full text is checked for the keywords. */
    case FetchedTitle = 'fetched_title';

    /** Same company, title and city as an alert offer that waits for its full text (decision 0049). */
    case FetchedAlert = 'fetched_alert';

    /** Already known offer. */
    case SkippedKnown = 'skipped_known';

    /** Excluded by an exclusion filter of the master profile, from the title, contract and place alone. */
    case SkippedFilter = 'skipped_filter';

    /** Neither keyword nor broad word in the title or the excerpt. */
    case SkippedNoKeyword = 'skipped_no_keyword';

    /** Cap of requests per run reached: decided again when listed again. */
    case SkippedCap = 'skipped_cap';

    public function fetches(): bool
    {
        return in_array($this, [self::FetchedKeyword, self::FetchedTitle, self::FetchedAlert], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::FetchedKeyword => 'Lue : mot-clé',
            self::FetchedTitle => 'Lue : intitulé',
            self::FetchedAlert => 'Lue : offre d\'alerte',
            self::SkippedKnown => 'Ignorée : déjà connue',
            self::SkippedFilter => 'Ignorée : filtre',
            self::SkippedNoKeyword => 'Ignorée : sans mot-clé',
            self::SkippedCap => 'Ignorée : plafond',
        };
    }

    public function getColor(): string
    {
        return $this->fetches() ? 'success' : 'gray';
    }
}
