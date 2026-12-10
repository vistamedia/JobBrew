<?php

namespace App\Runs;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Models\Run;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Decides whether n8n runs now, and creates the run (decision 0046).
 *
 * - A scheduled run starts when a run time was reached since the last
 *   successful run, and no run started since that time: one attempt per run
 *   time; a failed run waits for the next time or a manual retry.
 * - A manual or catch-up run starts at once.
 * - Never two runs at the same time. A run still "running" after
 *   jobbrew.runs.stale_after_minutes (n8n stopped mid-run) is closed as failed.
 * - The run searches from the start of the last successful run ("since").
 */
final class RunStarter
{
    public function start(RunTrigger $trigger, ?string $executionId = null, ?Run $retryOf = null, ?CarbonInterface $now = null): RunDecision
    {
        $now = CarbonImmutable::instance($now ?? now());

        return Cache::lock('jobbrew:runs:start', 10)->block(5, function () use ($trigger, $executionId, $retryOf, $now): RunDecision {
            $this->closeStaleRuns($now);

            $running = Run::query()->where('status', RunStatus::Running)->latest('started_at')->first();

            if ($running !== null) {
                return new RunDecision(null, "Le passage n° {$running->id} est en cours depuis {$running->started_at->format('H:i')}.");
            }

            $lastSuccess = Run::lastSucceeded();

            if ($trigger === RunTrigger::Scheduled) {
                $refusal = $this->scheduledRefusal($now, $lastSuccess);

                if ($refusal !== null) {
                    return new RunDecision(null, $refusal);
                }
            }

            $run = Run::query()->create([
                'trigger' => $trigger,
                'n8n_execution_id' => $executionId,
                'retry_of_id' => $retryOf?->id,
                'started_at' => $now,
                'status' => RunStatus::Running,
                'since' => $lastSuccess?->started_at,
                'counts' => [],
                'errors' => [],
            ]);

            return new RunDecision($run, $lastSuccess === null
                ? 'Premier passage réussi attendu : recherche sur les dernières 24 heures.'
                : "Recherche depuis le passage réussi n° {$lastSuccess->id} du {$lastSuccess->started_at->format('d/m/Y à H:i')}.");
        });
    }

    /**
     * Closes the runs that n8n left "running": it stopped before sending their report.
     */
    public function closeStaleRuns(?CarbonInterface $now = null): int
    {
        $now = CarbonImmutable::instance($now ?? now());
        $minutes = (int) config('jobbrew.runs.stale_after_minutes', 60);
        $closed = 0;

        Run::query()
            ->where('status', RunStatus::Running)
            ->where('started_at', '<', $now->subMinutes($minutes))
            ->each(function (Run $run) use ($now, $minutes, &$closed): void {
                $run->recordError('passage', "Passage interrompu : n8n n'a pas envoyé de bilan dans les {$minutes} minutes (n8n arrêté, ou ordinateur mis en veille, pendant le passage).");
                $run->update(['status' => RunStatus::Failed, 'finished_at' => $now]);
                app(RunCounts::class)->refresh($run);
                $closed++;
            });

        return $closed;
    }

    private function scheduledRefusal(CarbonImmutable $now, ?Run $lastSuccess): ?string
    {
        $schedule = RunSchedule::fromSettings();
        $slot = $schedule->latestSlot($now);

        if ($slot === null) {
            return $schedule->times === [] || $schedule->days === []
                ? 'Aucun horaire de passage n\'est réglé dans les paramètres.'
                : 'Aucun horaire de passage atteint ces 8 derniers jours.';
        }

        if ($lastSuccess !== null && $lastSuccess->started_at->greaterThanOrEqualTo($slot)) {
            return "Aucun horaire atteint depuis le dernier passage réussi (n° {$lastSuccess->id}, {$lastSuccess->started_at->format('d/m à H:i')}).";
        }

        $attempt = Run::query()->where('started_at', '>=', $slot)->latest('started_at')->first();

        if ($attempt !== null) {
            return "L'horaire du {$slot->format('d/m à H:i')} a déjà été tenté (passage n° {$attempt->id}) : prochain essai à l'horaire suivant.";
        }

        return null;
    }
}
