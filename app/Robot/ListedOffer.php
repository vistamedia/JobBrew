<?php

namespace App\Robot;

use Carbon\CarbonImmutable;

/**
 * An offer as a France Travail result page lists it.
 */
final readonly class ListedOffer
{
    public function __construct(
        public string $externalId,
        public string $title,
        public ?string $company,
        public ?string $location,
        public ?string $contract,
        public ?string $excerpt,
        public ?string $publishedLabel,
        public ?CarbonImmutable $publishedOn,
    ) {}
}
