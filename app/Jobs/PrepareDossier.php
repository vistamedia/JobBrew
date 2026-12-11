<?php

namespace App\Jobs;

use App\Ai\AiCallFailed;
use App\Ai\AiUnavailable;
use App\Dossier\DossierInvalid;
use App\Dossier\DossierWork;
use App\Dossier\ResponseDossierWriter;
use App\Enums\DossierStatus;
use App\Models\Offer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Prepares the response dossier of an offer with Claude, on the "ai" queue
 * (decision 0067). Asked by Emmanuel, so a limit reached in the meantime
 * fails the task with its reason instead of waiting: he asks again later.
 *
 * - Two invalid answers: failure, at once.
 * - Error of the call: three tries, then failure.
 */
final class PrepareDossier implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $uniqueFor = 3600;

    /** Seconds before the worker stops the job: two calls to Claude at most, plus a margin. */
    public int $timeout;

    public function __construct(public int $offerId)
    {
        $this->onQueue('ai');
        $this->timeout = (int) config('jobbrew.ai.timeout') * 2 + 60;
    }

    public function uniqueId(): string
    {
        return (string) $this->offerId;
    }

    public function handle(ResponseDossierWriter $writer): void
    {
        $offer = Offer::query()->find($this->offerId);

        if ($offer === null || $offer->dossier_status !== DossierStatus::Pending) {
            return;
        }

        try {
            $writer->prepare($offer);
            DossierWork::finish($offer);
        } catch (AiUnavailable|DossierInvalid $exception) {
            DossierWork::fail($offer, $exception->getMessage());
        } catch (AiCallFailed $exception) {
            $offer->update(['dossier_error' => 'Essai '.$this->attempts().' sur '.$this->tries.' : '.$exception->getMessage()]);

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $offer = Offer::query()->find($this->offerId);

        if ($offer !== null && $offer->dossier_status === DossierStatus::Pending) {
            DossierWork::fail($offer, $exception->getMessage());
        }
    }
}
