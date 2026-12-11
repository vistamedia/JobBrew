<?php

namespace App\Jobs;

use App\Ingestion\Alerts\AlertEmailRecorder;
use App\Ingestion\Alerts\AlertParsers;
use App\Models\AlertEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Extracts the offers of an alert e-mail with the parser of its platform.
 *
 * An e-mail of an unknown platform goes to the AI fallback (ExtractAlertEmail,
 * decision 0059); it keeps parsed_at empty until then. An e-mail without offers
 * (newsletter) is marked parsed with zero offers. Processing it twice creates
 * no duplicate. The outcome of each offer is counted on the e-mail, for the
 * counters of its run (decision 0047).
 */
final class ProcessAlertEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public AlertEmail $email) {}

    public function handle(AlertParsers $parsers, AlertEmailRecorder $recorder): void
    {
        $email = $this->email->fresh();

        if ($email === null || $email->parsed_at !== null) {
            return;
        }

        $parser = $parsers->forSender($email->sender);

        if ($parser === null) {
            ExtractAlertEmail::dispatch($email->id);

            return;
        }

        $recorder->record($email, $parser->parse($email->body_text, $email->body_html, $email->id), $parser->name());
    }

    public function failed(Throwable $exception): void
    {
        $this->email->update(['error' => $exception->getMessage()]);
        $this->email->loadMissing('run')->run?->recordError('e-mail d\'alerte '.$this->email->message_id, $exception->getMessage());
    }
}
