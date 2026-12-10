<?php

namespace App\Ingestion;

use App\Models\Offer;

final readonly class IngestResult
{
    public function __construct(
        public IngestOutcome $outcome,
        public Offer $offer,
        /** How a known offer was recognised: external_id, url, fingerprint or text. */
        public ?string $matchedBy = null,
    ) {}
}
