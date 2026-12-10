<?php

namespace App\Ingestion\Filters;

use App\Ingestion\Normalization\Text;
use App\Models\Offer;

/**
 * Freelance, umbrella company, internship or work-study contract.
 *
 * An offer that lists several contracts passes when one of them is acceptable
 * ("CDI, Freelance"). When the source gives no contract (LinkedIn), the title
 * is read instead ("Stage développeur web").
 */
final class ContractFilter implements ExclusionFilter
{
    public function key(): string
    {
        return 'contract';
    }

    public function check(Offer $offer, FilterParameters $parameters): ?string
    {
        $keywords = $parameters->keywords($this->key());

        if ($keywords === []) {
            return null;
        }

        $contracts = array_values(array_filter(
            array_map('trim', preg_split('/\s*(?:[,;\/+]|\bou\b|\bet\b)\s*/u', (string) $offer->contract_type) ?: []),
            fn (string $contract): bool => $contract !== '',
        ));

        if ($contracts === []) {
            $keyword = Text::firstPhrase($offer->title, $keywords);

            return $keyword === null ? null : "« {$keyword} » dans l'intitulé";
        }

        foreach ($contracts as $contract) {
            if (Text::firstPhrase($contract, $keywords) === null) {
                return null;
            }
        }

        return 'contrat : '.$offer->contract_type;
    }
}
