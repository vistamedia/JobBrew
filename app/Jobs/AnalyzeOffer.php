<?php

namespace App\Jobs;

use App\Ai\AiCallFailed;
use App\Ai\AiUnavailable;
use App\Analysis\AnalysisInvalid;
use App\Analysis\OfferAnalyzer;
use App\Enums\AnalysisStatus;
use App\Models\Offer;
use App\Notifications\OfferAlert;
use App\Runs\RunCounts;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Analyses one offer with Claude, on the "ai" queue, after the ingestion work
 * of the "default" queue (decision 0058).
 *
 * - Nothing can be sent (driver not configured, daily cap, monthly budget,
 *   Claude asks to wait): the offer stays "À analyser", with the reason; the
 *   scheduled command "ai:process-pending" takes it up again later.
 * - Two invalid answers: "Analyse en échec", at once.
 * - Error of the call: three tries, then "Analyse en échec".
 * - First "Oui" of the offer: its alert leaves at once (decision 0063).
 *
 * Queued once per offer at a time.
 */
final class AnalyzeOffer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $uniqueFor = 3600;

    /** Seconds before the worker stops the job: two calls to Claude at most, plus a margin. */
    public int $timeout;

    public function __construct(public int $offerId, public bool $force = false)
    {
        $this->onQueue('ai');
        $this->timeout = (int) config('jobbrew.ai.timeout') * 2 + 60;
    }

    public function uniqueId(): string
    {
        return $this->offerId.($this->force ? '-force' : '');
    }

    public function handle(OfferAnalyzer $analyzer, RunCounts $counts, OfferAlert $alert): void
    {
        $offer = Offer::query()->find($this->offerId);

        if ($offer === null || $offer->analysis_status !== AnalysisStatus::Pending || ($offer->archived_at !== null && ! $this->force)) {
            return;
        }

        try {
            $offer = $analyzer->analyze($offer, $this->force);

            // The first "Oui" of an offer sends its alert (decision 0063).
            $alert->send($offer);
        } catch (AiUnavailable $exception) {
            $offer->update(['analysis_error' => $exception->getMessage()]);

            return;
        } catch (AnalysisInvalid $exception) {
            $this->markFailed($offer, $exception->getMessage());
        } catch (AiCallFailed $exception) {
            $offer->update(['analysis_error' => 'Essai '.$this->attempts().' sur '.$this->tries.' : '.$exception->getMessage()]);

            throw $exception;
        }

        $counts->refreshForOffer($offer);
    }

    public function failed(Throwable $exception): void
    {
        $offer = Offer::query()->find($this->offerId);

        if ($offer !== null && $offer->analysis_status === AnalysisStatus::Pending) {
            $this->markFailed($offer, $exception->getMessage());
        }
    }

    private function markFailed(Offer $offer, string $message): void
    {
        $offer->update(['analysis_status' => AnalysisStatus::Failed, 'analysis_error' => Str::limit($message, 2000)]);
    }
}
