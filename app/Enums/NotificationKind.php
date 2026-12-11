<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of a notification sent to Emmanuel (outgoing_notifications.kind, decisions 0062 and 0063).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum NotificationKind: string implements HasColor, HasLabel
{
    /** A new offer got the verdict "Oui". */
    case OfferAlert = 'offer_alert';

    /** Summary of a run, when it brought news in "Oui", "Peut-être" or "À compléter". */
    case RunSummary = 'run_summary';

    /** Sent applications whose follow-up date is reached. */
    case FollowUps = 'follow_ups';

    /** AI calls stopped: daily cap, monthly budget, or Claude asked to wait. */
    case AiLimit = 'ai_limit';

    /** Test sent from "Paramètres" or the notification log. */
    case Test = 'test';

    public function getLabel(): string
    {
        return match ($this) {
            self::OfferAlert => 'Offre Oui',
            self::RunSummary => 'Résumé de passage',
            self::FollowUps => 'Relances',
            self::AiLimit => 'Limite de l\'IA',
            self::Test => 'Essai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::OfferAlert => 'success',
            self::RunSummary => 'info',
            self::FollowUps => 'warning',
            self::AiLimit => 'danger',
            self::Test => 'gray',
        };
    }

    /** Whether the notification waits for the end of the quiet hours (all but the test). */
    public function respectsQuietHours(): bool
    {
        return $this !== self::Test;
    }

    /** ntfy priority, from 1 (min) to 5 (max): the alert rings louder. */
    public function priority(): int
    {
        return $this === self::OfferAlert ? 4 : 3;
    }

    /** ntfy tags: an emoji shown before the title. */
    public function tag(): string
    {
        return match ($this) {
            self::OfferAlert => 'briefcase',
            self::RunSummary => 'clipboard',
            self::FollowUps => 'alarm_clock',
            self::AiLimit => 'warning',
            self::Test => 'white_check_mark',
        };
    }
}
