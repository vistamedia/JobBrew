<?php

namespace App\Notifications;

use App\Filament\Resources\Offers\OfferFormat;
use App\Filament\Resources\Offers\OfferResource;
use App\Models\Offer;

/**
 * How an offer reads in a notification: title, company and place, contract
 * and salary, score, and its two links.
 */
final class OfferLines
{
    public static function title(Offer $offer): string
    {
        return $offer->company !== null && $offer->company !== '' ? "{$offer->title} — {$offer->company}" : $offer->title;
    }

    /**
     * @param  bool  $withCompany  false when the title already names the company
     * @return list<string>
     */
    public static function details(Offer $offer, bool $withCompany = true): array
    {
        $place = array_filter([$withCompany ? ($offer->company ?: 'Entreprise non indiquée') : null, $offer->location]);
        $terms = [$offer->contract_type ?: 'Contrat non indiqué', OfferFormat::salary($offer) ?: 'salaire non indiqué'];

        return array_values(array_filter([
            implode(' · ', $place),
            implode(' · ', $terms),
            $offer->remote !== null && $offer->remote !== '' ? 'Télétravail : '.$offer->remote : null,
            $offer->score !== null ? "Score : {$offer->score}/100" : null,
        ]));
    }

    public static function appUrl(Offer $offer): string
    {
        return OfferResource::getUrl('view', ['record' => $offer]);
    }

    public static function url(Offer $offer): ?string
    {
        return $offer->url !== null && $offer->url !== '' ? $offer->url : null;
    }
}
