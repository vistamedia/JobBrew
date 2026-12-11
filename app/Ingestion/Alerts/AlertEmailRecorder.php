<?php

namespace App\Ingestion\Alerts;

use App\Ingestion\IncomingOffer;
use App\Ingestion\IngestOutcome;
use App\Ingestion\OfferIngestor;
use App\Models\AlertEmail;
use App\Runs\RunCounts;

/**
 * Records the offers read in an alert e-mail, by a parser or by the AI
 * fallback: each one goes through the same ingestion, the outcome of each
 * offer is counted on the e-mail, and the counters of its run are refreshed
 * (decision 0047).
 */
final class AlertEmailRecorder
{
    public function __construct(
        private readonly OfferIngestor $ingestor,
        private readonly RunCounts $counts,
    ) {}

    /**
     * @param  list<IncomingOffer>  $offers
     * @param  array<string, int>  $extraOutcomes  Counters added to the outcomes, e.g. offers given by the AI but not found in the e-mail.
     */
    public function record(AlertEmail $email, array $offers, string $parser, array $extraOutcomes = []): void
    {
        $outcomes = [];

        foreach ($offers as $offer) {
            $result = $this->ingestor->ingest($offer, $email->received_at);
            $outcome = $result->outcome === IngestOutcome::Created && $result->offer->filtered_by !== null ? 'filtered' : $result->outcome->value;
            $outcomes[$outcome] = ($outcomes[$outcome] ?? 0) + 1;
        }

        $email->update([
            'parsed_at' => now(),
            'parser' => $parser,
            'offers_found' => count($offers),
            'outcomes' => array_merge($outcomes, array_filter($extraOutcomes)),
            'error' => null,
        ]);

        if ($email->run_id !== null) {
            $this->counts->refresh($email->loadMissing('run')->run);
        }
    }
}
