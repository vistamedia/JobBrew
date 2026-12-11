<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Delivery state of a notification (outgoing_notifications.status, decision 0062).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum NotificationStatus: string implements HasColor, HasLabel
{
    /** Waiting for n8n to take it: queued, or n8n unreachable for now. */
    case Pending = 'pending';

    /** Created during the quiet hours: sent at the start of the first run outside them. */
    case Held = 'held';

    /** Delivered on every channel. */
    case Sent = 'sent';

    /** Delivered on some channels; the others failed. */
    case Partial = 'partial';

    /** Delivered on no channel, or n8n unreachable for 24 hours. */
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'À envoyer',
            self::Held => 'En attente',
            self::Sent => 'Envoyée',
            self::Partial => 'Envoyée en partie',
            self::Failed => 'Échec',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Held => 'gray',
            self::Sent => 'success',
            self::Partial => 'warning',
            self::Failed => 'danger',
        };
    }
}
