<?php

namespace App\Ingestion\Filters;

use App\Models\Offer;

/**
 * Maximum salary shown below the yearly gross floor of the profile.
 * An offer without a readable maximum passes.
 */
final class SalaryFilter implements ExclusionFilter
{
    public function key(): string
    {
        return 'salary';
    }

    public function check(Offer $offer, FilterParameters $parameters): ?string
    {
        if ($parameters->salaryFloor === null || $offer->salary_max === null || $offer->salary_max >= $parameters->salaryFloor) {
            return null;
        }

        return 'salaire maximum affiché : '.number_format($offer->salary_max, 0, ',', ' ').' €';
    }
}
