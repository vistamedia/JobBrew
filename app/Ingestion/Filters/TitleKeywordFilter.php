<?php

namespace App\Ingestion\Filters;

use App\Ingestion\Normalization\Text;
use App\Models\Offer;

/**
 * A filter triggered by a keyword of the profile in the job title, unless the
 * title also holds one of the exceptions. Only the title is read: it says what
 * the job is centred on, while a description mentions many tools (decision 0038).
 */
abstract class TitleKeywordFilter implements ExclusionFilter
{
    public function check(Offer $offer, FilterParameters $parameters): ?string
    {
        $keyword = Text::firstPhrase($offer->title, $parameters->keywords($this->key()));

        if ($keyword === null || Text::firstPhrase($offer->title, $parameters->exceptions($this->key())) !== null) {
            return null;
        }

        return "« {$keyword} » dans l'intitulé";
    }
}
