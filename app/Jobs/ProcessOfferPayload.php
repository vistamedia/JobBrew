<?php

namespace App\Jobs;

use App\Ingestion\FranceTravail\FranceTravailOffer;
use App\Ingestion\FranceTravail\FranceTravailWebOffer;
use App\Ingestion\IncomingOffer;
use App\Ingestion\IngestOutcome;
use App\Ingestion\Normalization\Text;
use App\Ingestion\OfferIngestor;
use App\Models\OfferPayload;
use App\Robot\ListingDecision;
use App\Runs\RunCounts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Normalises, deduplicates and filters a France Travail offer: a payload of the
 * API (decision 0037) or the JSON of an offer page read by the robot (decision
 * 0045). Processing it twice changes nothing: the offer is found by its identifier.
 *
 * An offer read by the robot for a broad title word only becomes an offer when
 * its full text holds a keyword of its search; otherwise the payload is kept,
 * marked "out of scope".
 */
final class ProcessOfferPayload implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public OfferPayload $payload) {}

    public function handle(OfferIngestor $ingestor, RunCounts $counts): void
    {
        $payload = OfferPayload::query()->with(['searchResult.searchQuery', 'run'])->find($this->payload->id);

        if ($payload === null || $payload->processed_at !== null) {
            return;
        }

        $incoming = $payload->format === OfferPayload::FORMAT_WEB
            ? FranceTravailWebOffer::fromPayload($payload->payload, $payload->searchResult)
            : FranceTravailOffer::fromPayload($payload->payload);

        if (! $this->inScope($payload, $incoming)) {
            $payload->update(['processed_at' => now(), 'outcome' => 'out_of_scope', 'error' => null]);
        } else {
            $result = $ingestor->ingest($incoming, $payload->received_at);
            $outcome = $result->outcome === IngestOutcome::Created && $result->offer->filtered_by !== null ? 'filtered' : $result->outcome->value;

            $payload->update(['offer_id' => $result->offer->id, 'processed_at' => now(), 'outcome' => $outcome, 'error' => null]);
        }

        if ($payload->run !== null) {
            $counts->refresh($payload->run);
        }
    }

    public function failed(Throwable $exception): void
    {
        $this->payload->update(['error' => $exception->getMessage()]);
        $this->payload->loadMissing('run')->run?->recordError('offre France Travail '.($this->payload->external_id ?? $this->payload->id), $exception->getMessage());
    }

    private function inScope(OfferPayload $payload, IncomingOffer $incoming): bool
    {
        $result = $payload->searchResult;

        if ($result === null || $result->decision !== ListingDecision::FetchedTitle) {
            return true;
        }

        $keywords = $result->searchQuery?->keywords ?? [];

        return $keywords === [] || Text::firstPhrase($incoming->title."\n".$incoming->description, $keywords) !== null;
    }
}
