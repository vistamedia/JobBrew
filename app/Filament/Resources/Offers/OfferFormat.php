<?php

namespace App\Filament\Resources\Offers;

use App\Models\Offer;

/**
 * Display of offer values shared by the list and the offer page.
 */
final class OfferFormat
{
    /**
     * Yearly gross range in thousands of euros ("45 – 52 k€"), or the salary text.
     */
    public static function salary(Offer $offer): ?string
    {
        $min = $offer->salary_min;
        $max = $offer->salary_max;

        if ($min === null && $max === null) {
            return $offer->salary_text;
        }

        $k = fn (int $amount): string => rtrim(rtrim(number_format($amount / 1000, 1, ',', ' '), '0'), ',');

        return match (true) {
            $min !== null && $max !== null && $min !== $max => $k($min).' – '.$k($max).' k€',
            $max === null => 'dès '.$k((int) $min).' k€',
            $min === null => 'jusqu\'à '.$k($max).' k€',
            default => $k($max).' k€',
        };
    }

    public static function onlineDays(Offer $offer): ?string
    {
        $days = $offer->onlineDays();

        return match (true) {
            $days === null => null,
            $days === 0 => 'aujourd\'hui',
            $days === 1 => '1 jour',
            default => $days.' jours',
        };
    }
}
