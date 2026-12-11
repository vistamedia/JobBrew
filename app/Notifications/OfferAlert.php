<?php

namespace App\Notifications;

use App\Enums\NotificationKind;
use App\Enums\Verdict;
use App\Models\Offer;
use App\Models\OutgoingNotification;

/**
 * Immediate alert for each new "Oui" offer (specification; decision 0063):
 * title, company, place, contract, salary, the two sentences of the verdict,
 * link to the original offer. Sent the first time an offer gets "Oui",
 * whatever started its analysis; never twice, never for a discarded offer.
 */
final readonly class OfferAlert
{
    public function __construct(private Notifier $notifier) {}

    public function send(Offer $offer): ?OutgoingNotification
    {
        if ($offer->verdict !== Verdict::Yes || $offer->archived_at !== null) {
            return null;
        }

        return $this->notifier->notify(NotificationKind::OfferAlert, 'offer_alert:'.$offer->id, self::message($offer), offerId: $offer->id);
    }

    public static function message(Offer $offer): Message
    {
        $lines = OfferLines::details($offer);

        if (filled($offer->verdict_reason)) {
            $lines[] = '';
            $lines[] = (string) $offer->verdict_reason;
        }

        return new Message(
            title: 'Oui : '.OfferLines::title($offer),
            lines: $lines,
            url: OfferLines::url($offer),
            appUrl: OfferLines::appUrl($offer),
        );
    }
}
