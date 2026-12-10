<?php

namespace App\Ingestion;

use App\Enums\OfferTextSource;
use App\Enums\SourceType;
use Carbon\CarbonInterface;

/**
 * An offer as a source gives it, before normalisation and deduplication:
 * France Travail payload, offer extracted from an alert e-mail, or manual entry.
 */
final readonly class IncomingOffer
{
    public function __construct(
        public SourceType $source,
        public string $title,
        public ?string $externalId = null,
        public ?string $url = null,
        public ?string $company = null,
        public ?string $location = null,
        public ?string $contractType = null,
        public ?string $remote = null,
        public ?string $salaryText = null,
        public ?int $salaryMin = null,
        public ?int $salaryMax = null,
        /** Full text of the offer, kept untouched in offer_texts. */
        public ?string $description = null,
        public ?OfferTextSource $descriptionSource = null,
        /** Excerpt given by an alert e-mail. */
        public ?string $excerpt = null,
        public ?CarbonInterface $publishedAt = null,
        /** France Travail JSON, byte for byte. */
        public ?string $rawPayload = null,
        public ?int $alertEmailId = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
    ) {}
}
