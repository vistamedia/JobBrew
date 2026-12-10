<?php

namespace App\Ingestion\Filters;

use App\Ingestion\Geo\Communes;
use App\Ingestion\Normalization\Text;
use App\Models\Offer;

/**
 * Place of work outside every place of the profile, without full remote work.
 *
 * The place is the offer's coordinates (France Travail, or the commune named in
 * the place) and its department. A region or a country alone ("Île-de-France",
 * "France") says too little: the offer passes and the analysis decides (decision 0039).
 */
final class LocationFilter implements ExclusionFilter
{
    public function __construct(private readonly Communes $communes) {}

    public function key(): string
    {
        return 'location';
    }

    public function check(Offer $offer, FilterParameters $parameters): ?string
    {
        if ($parameters->zones === [] && ! $parameters->remoteAccepted) {
            return null;
        }

        if ($parameters->remoteAccepted && $this->isFullRemote($offer, $parameters)) {
            return null;
        }

        $latitude = $offer->latitude !== null ? (float) $offer->latitude : null;
        $longitude = $offer->longitude !== null ? (float) $offer->longitude : null;
        $commune = $this->communes->locate($offer->location);

        if ($latitude === null && $commune !== null) {
            $latitude = $commune->latitude;
            $longitude = $commune->longitude;
        }

        $department = $this->communes->department($offer->location);

        if ($latitude === null && $department === null) {
            return null;
        }

        foreach ($parameters->zones as $zone) {
            if ($zone->contains($latitude, $longitude, $department)) {
                return null;
            }
        }

        return 'lieu : '.($offer->location ?: 'inconnu').', hors des lieux du profil';
    }

    private function isFullRemote(Offer $offer, FilterParameters $parameters): bool
    {
        $text = implode(' ', array_filter([$offer->remote, $offer->location, $offer->title, $offer->description]));

        return Text::firstPhrase($text, $parameters->keywords($this->key())) !== null;
    }
}
