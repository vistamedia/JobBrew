<?php

namespace App\Dossier;

use App\Ai\AiAvailability;
use App\Enums\DossierStatus;
use App\Jobs\PrepareDossier;
use App\Jobs\RegenerateLetter;
use App\Models\LetterVersion;
use App\Models\Offer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Starts and closes the dossier work of an offer (decision 0067): one task at
 * a time per offer, on the "ai" queue; refused at once, with the reason, when
 * no AI call can go out. The state lives on the offer: dossier_status,
 * dossier_task, dossier_error.
 */
final readonly class DossierWork
{
    public function __construct(private AiAvailability $availability) {}

    /**
     * Asks Claude for a response dossier. Null when the task is queued, the reason otherwise.
     */
    public function prepare(Offer $offer): ?string
    {
        if (! $offer->canHaveDossier()) {
            return 'Le dossier de réponse se prépare pour une offre « Oui » ou « Peut-être », analysée et non écartée.';
        }

        $refusal = $this->refusal($offer);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->start($offer, ['kind' => 'prepare']);
        PrepareDossier::dispatch($offer->id);

        return null;
    }

    /**
     * Asks Claude for a new version of a letter, with Emmanuel's instruction.
     * Null when the task is queued, the reason otherwise.
     */
    public function regenerate(LetterVersion $base, string $instruction): ?string
    {
        $offer = $base->responseDossier()->with('offer')->firstOrFail()->offer;
        $instruction = trim($instruction);

        if ($instruction === '') {
            return 'Donnez une consigne : « plus court », « insiste sur la relation client »…';
        }

        $refusal = $offer->archived_at !== null ? 'L\'offre est écartée : restaurez-la d\'abord.' : $this->refusal($offer);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->start($offer, ['kind' => 'regenerate', 'letter_version_id' => $base->id, 'instruction' => $instruction]);
        RegenerateLetter::dispatch($base->id, $instruction);

        return null;
    }

    /**
     * Whether Claude is working on the dossier of the offer now. A task that
     * should long be over (worker stopped, container restarted) no longer counts.
     */
    public static function isRunning(Offer $offer): bool
    {
        if ($offer->dossier_status !== DossierStatus::Pending) {
            return false;
        }

        $since = $offer->dossier_task['requested_at'] ?? null;

        return $since === null || CarbonImmutable::parse($since)->addSeconds(self::staleAfterSeconds())->isFuture();
    }

    /**
     * What Claude is doing or failed to do, in French: "Préparation du dossier",
     * "Nouvelle version de la lettre « … » : plus court".
     */
    public static function describe(Offer $offer): ?string
    {
        $task = $offer->dossier_task;

        return match ($task['kind'] ?? null) {
            'prepare' => 'Préparation du dossier de réponse',
            'regenerate' => 'Nouvelle version d\'une lettre, consigne « '.Str::limit((string) ($task['instruction'] ?? ''), 120).' »',
            default => null,
        };
    }

    public static function finish(Offer $offer): void
    {
        $offer->update(['dossier_status' => null, 'dossier_task' => null, 'dossier_error' => null]);
    }

    public static function fail(Offer $offer, string $message): void
    {
        $offer->update(['dossier_status' => DossierStatus::Failed, 'dossier_error' => Str::limit($message, 2000)]);
    }

    /**
     * A task runs three tries of two calls at most, with their waits.
     */
    private static function staleAfterSeconds(): int
    {
        return ((int) config('jobbrew.ai.timeout') * 2 + 60) * 3 + 300;
    }

    private function refusal(Offer $offer): ?string
    {
        if (self::isRunning($offer)) {
            return 'Claude travaille déjà sur ce dossier : attendez la fin de « '.self::describe($offer).' ».';
        }

        $blocker = $this->availability->blocker();

        return $blocker === null ? null : 'Aucun appel à Claude ne peut partir : '.lcfirst($blocker);
    }

    /**
     * @param  array<string, mixed>  $task
     */
    private function start(Offer $offer, array $task): void
    {
        $offer->update([
            'dossier_status' => DossierStatus::Pending,
            'dossier_task' => [...$task, 'requested_at' => now()->toIso8601String()],
            'dossier_error' => null,
        ]);
    }
}
