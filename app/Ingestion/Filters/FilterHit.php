<?php

namespace App\Ingestion\Filters;

/**
 * The exclusion filter an offer triggered, with its rule and what matched.
 */
final readonly class FilterHit
{
    public function __construct(
        public string $key,
        public string $rule,
        public string $detail,
    ) {}

    /**
     * Verdict reason shown in Filament: the rule of the profile, then what matched.
     */
    public function reason(): string
    {
        return rtrim($this->rule, '. ').' ('.$this->detail.').';
    }
}
