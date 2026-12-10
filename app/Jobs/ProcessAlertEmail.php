<?php

namespace App\Jobs;

use App\Ingestion\Alerts\AlertParsers;
use App\Ingestion\OfferIngestor;
use App\Models\AlertEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Extracts the offers of an alert e-mail with the parser of its platform.
 *
 * An e-mail of an unknown platform keeps parsed_at empty: it waits for the AI
 * fallback (step 5). An e-mail without offers (newsletter) is marked parsed
 * with zero offers. Processing it twice creates no duplicate.
 */
final class ProcessAlertEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public AlertEmail $email) {}

    public function handle(AlertParsers $parsers, OfferIngestor $ingestor): void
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

        foreach ($offers as $offer) {
            $ingestor->ingest($offer, $email->received_at);
        }

        $email->update([
            'parsed_at' => now(),
            'parser' => $parser->name(),
            'offers_found' => count($offers),
            'error' => null,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->email->update(['error' => $exception->getMessage()]);
        $this->email->loadMissing('run')->run?->recordError('e-mail d\'alerte '.$this->email->message_id, $exception->getMessage());
    }
}
