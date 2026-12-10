<?php

namespace App\Console\Commands;

use App\Enums\RunTrigger;
use App\Models\Run;
use App\N8n\N8nClient;
use App\N8n\N8nException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Catch-up at the start of the scheduler container (decision 0048): when the
 * last successful run is older than jobbrew.runs.catch_up_after_hours, asks
 * n8n for a run at once. n8n may start after the scheduler: with --wait, the
 * call is retried until n8n answers.
 */
#[Signature('runs:catch-up {--wait=0 : Seconds to keep trying while n8n is not ready}')]
#[Description('Start a catch-up run when the last successful run is too old')]
final class CatchUpCommand extends Command
{
    public function handle(N8nClient $n8n): int
    {
        $hours = (int) config('jobbrew.runs.catch_up_after_hours', 2);
        $last = Run::lastSucceeded();

        if ($last !== null && $last->started_at->greaterThan(now()->subHours($hours))) {
            $this->info("Dernier passage réussi le {$last->started_at->format('d/m/Y à H:i')} : pas de rattrapage.");

            return self::SUCCESS;
        }

        $deadline = now()->addSeconds(max(0, (int) $this->option('wait')));

        while (true) {
            try {
                $result = $n8n->runNow(RunTrigger::CatchUp);
                $this->info($result->started ? "Passage de rattrapage n° {$result->runId} lancé." : "Pas de rattrapage : {$result->reason}");

                return self::SUCCESS;
            } catch (N8nException $exception) {
                if (now()->greaterThanOrEqualTo($deadline)) {
                    $this->error('Rattrapage impossible : '.$exception->getMessage());

                    return self::FAILURE;
                }

                $this->line('n8n pas encore prêt, nouvel essai dans 15 secondes…');
                sleep(15);
            }
        }
    }
}
