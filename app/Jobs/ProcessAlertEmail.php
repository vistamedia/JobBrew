<?php

namespace App\Jobs;

use App\Ingestion\Alerts\AlertParsers;
use App\Ingestion\IngestOutcome;
use App\Ingestion\OfferIngestor;
use App\Models\AlertEmail;
use App\Runs\RunCounts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Extracts the offers of an alert e-mail with the parser of its platform.
 *
 * An e-mail of an unknown platform keeps parsed_at empty: it waits for the AI
 * fallback (step 5). An e-mail without offers (newsletter) is marked parsed
 * with zero offers. Processing it twice creates no duplicate. The outcome of
 * each offer is counted on the e-mail, for the counters of its run (decision 0047).
 */
final class ProcessAlertEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public AlertEmail $email) {}

    public function handle(AlertParsers $parsers, OfferIngestor $ingestor, RunCounts $counts): void
    {
        $email = $this->email->fresh();

        if ($email === null || $email->parsed_at !== null) {
            return;
        }

        $parser = $parsers->forSender($email->sender);

        if ($parser === null) {
            return;
        }

        $offers = $parser->parse($email->body_text, $email->body_html, $email->id);
        $outcomes = [];

        foreach ($offers as $offer) {
            $result = $ingestor->ingest($offer, $email->received_at);
            $outcome = $result->outcome === IngestOutcome::Created && $result->offer->filtered_by !== null ? 'filtered' : $result->outcome->value;
            $outcomes[$outcome] = ($outcomes[$outcome] ?? 0) + 1;
        }

        $email->update([
            'parsed_at' => now(),
            'parser' => $parser->name(),
            'offers_found' => count($offers),
            'outcomes' => $outcomes,
            'error' => null,
        ]);

        if ($email->run_id !== null) {
            $counts->refresh($email->loadMissing('run')->run);
        }
    }

    public function failed(Throwable $exception): void
    {
        $this->email->update(['error' => $exception->getMessage()]);
        $this->email->loadMissing('run')->run?->recordError('e-mail d\'alerte '.$this->email->message_id, $exception->getMessage());
    }
}
