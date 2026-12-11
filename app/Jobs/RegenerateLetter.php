<?php

namespace App\Jobs;

use App\Ai\AiCallFailed;
use App\Ai\AiUnavailable;
use App\Dossier\DossierInvalid;
use App\Dossier\DossierWork;
use App\Dossier\ResponseDossierWriter;
use App\Enums\DossierStatus;
use App\Models\LetterVersion;
use App\Models\Offer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Writes a new version of a letter with Emmanuel's instruction, on the "ai"
 * queue (decisions 0067 and 0068). Same tries and failures as PrepareDossier.
 */
final class RegenerateLetter implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $uniqueFor = 3600;

    public int $timeout;

    public function __construct(public int $letterVersionId, public string $instruction)
    {
        $this->onQueue('ai');
        $this->timeout = (int) config('jobbrew.ai.timeout') * 2 + 60;
    }

    public function uniqueId(): string
    {
        return $this->letterVersionId.':'.sha1($this->instruction);
    }

    public function handle(ResponseDossierWriter $writer): void
    {
        $base = LetterVersion::query()->find($this->letterVersionId);
        $offer = $this->offer();

        if ($base === null || $offer === null || $offer->dossier_status !== DossierStatus::Pending) {
            return;
        }

        try {
            $writer->regenerate($base, $this->instruction);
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
        $offer = $this->offer();

        if ($offer !== null && $offer->dossier_status === DossierStatus::Pending) {
            DossierWork::fail($offer, $exception->getMessage());
        }
    }

    private function offer(): ?Offer
    {
        return Offer::query()
            ->whereHas('responseDossiers.letterVersions', fn ($query) => $query->whereKey($this->letterVersionId))
            ->first();
    }
}
