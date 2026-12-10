<?php

namespace App\Ingestion\Filters;

use App\Models\Offer;

/**
 * An exclusion filter of the master profile, applied without AI.
 */
interface ExclusionFilter
{
    /**
     * Key of the filter in the profile setting "exclusion_filters".
     */
    public function key(): string;

    /**
     * What triggers the filter, in French for the verdict reason, or null when the offer passes.
     */
    public function check(Offer $offer, FilterParameters $parameters): ?string;
}
