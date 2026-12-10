<?php

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Enums\SourceType;
use App\Models\AlertEmail;
use App\Models\OfferPayload;
use App\Models\Run;
use App\Models\Setting;
use App\Models\Source;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/*
 * Start and end of a run (decisions 0046 and 0047): should-run, finish, abort.
 * Thursday 10 December 2026; run times of the specification, Monday to Saturday.
 */

beforeEach(function () {
    config(['services.n8n.api_token' => 'jeton-runs']);
    Setting::put(Setting::RUN_TIMES, ['07:30', '10:30', '13:30', '16:30', '19:30']);
    Setting::put(Setting::RUN_DAYS, [1, 2, 3, 4, 5, 6]);
    $this->travelTo(Carbon::parse('2026-12-10 11:00:00'));
});

function shouldRun(array $query = []): TestResponse
{
    return test()->withToken('jeton-runs')->getJson('/api/schedule/should-run?'.http_build_query($query));
}

function finishRun(Run $run, array $body = []): TestResponse
{
    return test()->withToken('jeton-runs')->postJson("/api/runs/{$run->id}/finish", $body);
}

function pastRun(string $startedAt, RunStatus $status = RunStatus::Succeeded, RunTrigger $trigger = RunTrigger::Scheduled): Run
{
    return Run::create([
        'trigger' => $trigger,
        'started_at' => Carbon::parse($startedAt),
        'finished_at' => $status === RunStatus::Running ? null : Carbon::parse($startedAt)->addMinutes(4),
        'status' => $status,
        'counts' => [],
        'errors' => [],
    ]);
}

describe('should-run', function () {
    it('refuses a call without the n8n token', function () {
        test()->getJson('/api/schedule/should-run')->assertUnauthorized();

        expect(Run::count())->toBe(0);
    });

    it('starts a run when a run time was reached since the last successful run', function () {
        $last = pastRun('2026-12-10 07:30:00');

        shouldRun(['trigger' => 'scheduled', 'execution_id' => '4512'])
            ->assertOk()
            ->assertJson(['run' => true, 'trigger' => 'scheduled', 'since' => $last->started_at->toIso8601String()]);

        $run = Run::latest('id')->first();

        expect($run->status)->toBe(RunStatus::Running)
            ->and($run->n8n_execution_id)->toBe('4512')
            ->and($run->since->equalTo($last->started_at))->toBeTrue();
    });

    it('does not run when no run time was reached since the last successful run', function () {
        $last = pastRun('2026-12-10 10:31:00');

        shouldRun()->assertOk()->assertJson(['run' => false, 'run_id' => null])
            ->assertJsonPath('reason', "Aucun horaire atteint depuis le dernier passage réussi (n° {$last->id}, 10/12 à 10:31).");
    });

    it('tries each run time once: a failed run waits for the next time', function () {
        pastRun('2026-12-10 07:30:00');
        pastRun('2026-12-10 10:30:00', RunStatus::Failed);

        shouldRun()->assertJson(['run' => false]);

        $this->travelTo(Carbon::parse('2026-12-10 13:31:00'));

        shouldRun()->assertJson(['run' => true, 'since' => Carbon::parse('2026-12-10 07:30:00')->toIso8601String()]);
    });

    it('runs on Monday morning after a Sunday without runs, and not on Sunday', function () {
        pastRun('2026-12-12 19:30:00');

        $this->travelTo(Carbon::parse('2026-12-13 15:00:00'));
        shouldRun()->assertJson(['run' => false]);

        $this->travelTo(Carbon::parse('2026-12-14 07:30:00'));
        shouldRun()->assertJson(['run' => true]);
    });

    it('never starts two runs at once', function () {
        $running = pastRun('2026-12-10 10:45:00', RunStatus::Running, RunTrigger::Manual);

        shouldRun(['trigger' => 'manual'])->assertJson(['run' => false])
            ->assertJsonPath('reason', "Le passage n° {$running->id} est en cours depuis 10:45.");
    });

    it('closes a run that n8n left running, then starts', function () {
        $stale = pastRun('2026-12-10 07:30:00', RunStatus::Running);

        shouldRun()->assertJson(['run' => true]);

        $stale->refresh();

        expect($stale->status)->toBe(RunStatus::Failed)
            ->and($stale->finished_at)->not->toBeNull()
            ->and($stale->errors[0]['message'])->toContain('Passage interrompu');
    });

    it('starts a manual run at once, linked to the run it retries', function () {
        pastRun('2026-12-10 10:35:00');
        $failed = pastRun('2026-12-10 10:40:00', RunStatus::Failed);

        shouldRun(['trigger' => 'manual', 'retry_of' => $failed->id])->assertJson(['run' => true, 'trigger' => 'manual']);

        expect(Run::latest('id')->first()->retry_of_id)->toBe($failed->id);
    });

    it('searches the last 24 hours when no run ever succeeded', function () {
        shouldRun()->assertJson(['run' => true, 'since' => null])
            ->assertJsonPath('reason', 'Premier passage réussi attendu : recherche sur les dernières 24 heures.');
    });

    it('does not run without run times', function () {
        Setting::put(Setting::RUN_TIMES, []);

        shouldRun()->assertJson(['run' => false, 'reason' => 'Aucun horaire de passage n\'est réglé dans les paramètres.']);
    });

    it('starts the next run after 2 days off from the last successful run (acceptance criterion)', function () {
        pastRun('2026-12-08 10:30:00');
        $this->travelTo(Carbon::parse('2026-12-10 11:05:00'));

        shouldRun(['trigger' => 'catch_up'])->assertJson([
            'run' => true,
            'trigger' => 'catch_up',
            'since' => Carbon::parse('2026-12-08 10:30:00')->toIso8601String(),
        ]);
    });
});

describe('finish', function () {
    it('closes a run without error as succeeded, and gives the start of the next search', function () {
        $run = pastRun('2026-12-10 10:30:00', RunStatus::Running);

        finishRun($run, ['stats' => ['pages_read' => 3]])
            ->assertOk()
            ->assertJson(['run_id' => $run->id, 'status' => 'succeeded', 'errors' => 0, 'since_next' => $run->started_at->toIso8601String()]);

        $run->refresh();

        expect($run->finished_at)->not->toBeNull()
            ->and($run->counts['n8n'])->toEqual(['pages_read' => 3]);
    });

    it('closes a run with errors and data as partial, and keeps the errors', function () {
        $run = pastRun('2026-12-10 10:30:00', RunStatus::Running);
        AlertEmail::create(['message_id' => 'm1', 'run_id' => $run->id, 'sender' => 'Alertes <alertes@exemple.fr>', 'received_at' => now(), 'body_text' => 'Rien.']);

        finishRun($run, ['errors' => [['context' => 'Gmail', 'message' => 'Libellé « Offres/traité » non posé.']]])
            ->assertJson(['status' => 'partial', 'errors' => 1]);

        expect($run->refresh()->errors[0])->toMatchArray(['context' => 'Gmail', 'message' => 'Libellé « Offres/traité » non posé.']);
    });

    it('closes a run with errors and nothing received as failed', function () {
        $run = pastRun('2026-12-10 10:30:00', RunStatus::Running);

        finishRun($run, ['errors' => [['context' => 'Robot France Travail', 'message' => 'Recherches non lues.']]])
            ->assertJson(['status' => 'failed']);
    });

    it('does not move the start of the next search after a partial run', function () {
        $success = pastRun('2026-12-10 07:30:00');
        $run = pastRun('2026-12-10 10:30:00', RunStatus::Running);

        finishRun($run, ['status' => 'partial'])->assertJson(['status' => 'partial', 'since_next' => $success->started_at->toIso8601String()]);
    });

    it('changes nothing when n8n sends its report twice', function () {
        $run = pastRun('2026-12-10 10:30:00', RunStatus::Running);

        finishRun($run)->assertJson(['status' => 'succeeded']);
        finishRun($run, ['errors' => [['context' => 'n8n', 'message' => 'Rejoué.']]])->assertJson(['status' => 'succeeded', 'errors' => 0]);
    });

    it('validates the report and keeps the error on the run', function () {
        $run = pastRun('2026-12-10 10:30:00', RunStatus::Running);

        finishRun($run, ['status' => 'terminé'])->assertUnprocessable();

        expect($run->refresh()->errors)->toHaveCount(1)
            ->and($run->status)->toBe(RunStatus::Running);
    });

    it('counts the offers of each source from what the run received', function () {
        $run = pastRun('2026-12-10 10:30:00', RunStatus::Running);
        $source = Source::ofType(SourceType::FranceTravail);

        foreach (['created', 'created', 'filtered', 'duplicate', 'repost', 'out_of_scope', null] as $index => $outcome) {
            OfferPayload::create([
                'source_id' => $source->id, 'external_id' => "X{$index}", 'format' => 'web', 'payload' => "{\"n\":{$index}}",
                'payload_hash' => hash('sha256', (string) $index), 'run_id' => $run->id, 'received_at' => now(),
                'processed_at' => $outcome === null ? null : now(), 'outcome' => $outcome,
            ]);
        }

        AlertEmail::create(['message_id' => 'm1', 'run_id' => $run->id, 'sender' => 'LinkedIn <jobalerts-noreply@linkedin.com>', 'received_at' => now(),
            'body_text' => 'Texte.', 'parsed_at' => now(), 'parser' => 'linkedin', 'offers_found' => 3, 'outcomes' => ['created' => 2, 'seen_again' => 1]]);
        AlertEmail::create(['message_id' => 'm2', 'run_id' => $run->id, 'sender' => 'Autre <alertes@exemple.fr>', 'received_at' => now(), 'body_text' => 'Texte.']);

        finishRun($run);

        expect($run->refresh()->counts['sources'])->toEqual([
            'france_travail' => ['received' => 6, 'new' => 3, 'filtered' => 1, 'duplicates' => 2, 'reposts' => 1, 'out_of_scope' => 1, 'pending' => 1],
            'gmail_linkedin' => ['received' => 3, 'new' => 2, 'filtered' => 0, 'duplicates' => 1, 'reposts' => 0, 'out_of_scope' => 0, 'pending' => 0],
        ])->and($run->counts['emails'])->toEqual(['received' => 2, 'processed' => 1, 'pending' => 0, 'unknown_format' => 1]);
    });
});

describe('abort', function () {
    it('closes as failed the run of an n8n execution that stopped on an error', function () {
        $run = Run::create(['trigger' => RunTrigger::Scheduled, 'n8n_execution_id' => '77', 'started_at' => now(), 'status' => RunStatus::Running]);

        test()->withToken('jeton-runs')->postJson('/api/runs/abort', ['execution_id' => '77', 'message' => 'Workflow arrêté sur le nœud « Bilan ».'])
            ->assertOk()
            ->assertJson(['run_id' => $run->id, 'status' => 'failed']);

        expect($run->refresh()->errors[0]['message'])->toBe('Workflow arrêté sur le nœud « Bilan ».');
    });

    it('does nothing for an execution without a running run', function () {
        test()->withToken('jeton-runs')->postJson('/api/runs/abort', ['execution_id' => '78'])
            ->assertOk()
            ->assertJson(['run_id' => null]);
    });
});
