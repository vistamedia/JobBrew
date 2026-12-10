<?php

namespace App\Jobs;

use App\Ingestion\FranceTravail\FranceTravailOffer;
use App\Ingestion\OfferIngestor;
use App\Models\OfferPayload;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Normalises, deduplicates and filters a France Travail offer received by the API.
 * Processing it twice changes nothing: the offer is found by its identifier.
 */
final class ProcessOfferPayload implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public OfferPayload $payload) {}

    public function handle(OfferIngestor $ingestor): void
    {
        $payload = $this->payload->fresh();

        if ($payload === null || $payload->processed_at !== null) {
            return;
        }

        $result = $ingestor->ingest(FranceTravailOffer::fromPayload($payload->payload), $payload->received_at);

        $payload->update(['offer_id' => $result->offer->id, 'processed_at' => now(), 'error' => null]);
    }

    public function failed(Throwable $exception): void
    {
        $this->payload->update(['error' => $exception->getMessage()]);
        $this->payload->loadMissing('run')->run?->recordError('offre France Travail '.($this->payload->external_id ?? $this->payload->id), $exception->getMessage());
    }
}
