<?php

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Models\Run;
use App\N8n\N8nClient;
use App\N8n\N8nException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/*
 * Laravel asks n8n for a run (decision 0048): the run-now webhook with its
 * secret header, and the catch-up at the start of the scheduler. Fake webhooks.
 */

beforeEach(function () {
    config(['jobbrew.n8n.base_url' => 'http://n8n:5678', 'jobbrew.n8n.webhook_secret' => 'secret-de-test']);
    Http::preventStrayRequests();
});

it('calls the run-now webhook with the secret header and reads the decision', function () {
    Http::fake(['n8n:5678/webhook/run-now' => Http::response(['run' => true, 'run_id' => 42, 'since' => null, 'trigger' => 'manual', 'reason' => 'Premier passage.'])]);

    $result = app(N8nClient::class)->runNow(RunTrigger::Manual);

    expect($result->started)->toBeTrue()->and($result->runId)->toBe(42);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://n8n:5678/webhook/run-now'
        && $request->method() === 'POST'
        && $request->header('X-JobBrew-Secret') === ['secret-de-test']
        && $request['trigger'] === 'manual'
        && $request['retry_of'] === null);
});

it('passes the run it retries', function () {
    Http::fake(['n8n:5678/webhook/run-now' => Http::response(['run' => true, 'run_id' => 43, 'reason' => ''])]);
    $failed = Run::create(['trigger' => RunTrigger::Scheduled, 'started_at' => now(), 'status' => RunStatus::Failed]);

    app(N8nClient::class)->runNow(RunTrigger::Manual, $failed);

    Http::assertSent(fn (Request $request): bool => $request['retry_of'] === $failed->id);
});

it('explains why n8n did not take the request', function (Closure $response, string $message) {
    Http::fake(['n8n:5678/*' => $response]);

    expect(fn () => app(N8nClient::class)->runNow(RunTrigger::Manual))->toThrow(N8nException::class, $message);
})->with([
    'n8n stopped' => [fn () => fn () => throw new ConnectionException('Connection refused'), 'n8n ne répond pas'],
    'workflow inactive' => [fn () => Http::response(['code' => 404, 'message' => 'The requested webhook "POST run-now" is not registered.'], 404), 'n\'est pas actif'],
    'secret refused' => [fn () => Http::response('Authorization data is wrong!', 403), 'N8N_WEBHOOK_SECRET diffère'],
    'Laravel unreachable from n8n' => [fn () => Http::response(['error' => ['message' => '401 - Jeton d\'accès absent ou invalide.']]), 'n8n n\'a pas pu demander le passage à Laravel'],
]);

it('refuses to call n8n without a secret', function () {
    config(['jobbrew.n8n.webhook_secret' => '']);

    expect(fn () => app(N8nClient::class)->runNow(RunTrigger::Manual))->toThrow(N8nException::class, 'N8N_WEBHOOK_SECRET est vide');
    Http::assertNothingSent();
});

describe('catch-up at the start of the scheduler', function () {
    it('asks for a catch-up run when the last successful run is older than 2 hours', function () {
        Http::fake(['n8n:5678/webhook/run-now' => Http::response(['run' => true, 'run_id' => 7, 'reason' => ''])]);
        Run::create(['trigger' => RunTrigger::Scheduled, 'started_at' => now()->subDays(2), 'status' => RunStatus::Succeeded]);

        $this->artisan('runs:catch-up')
            ->expectsOutput('Passage de rattrapage n° 7 lancé.')
            ->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => $request['trigger'] === 'catch_up');
    });

    it('asks for one when no run ever succeeded', function () {
        Http::fake(['n8n:5678/webhook/run-now' => Http::response(['run' => true, 'run_id' => 1, 'reason' => ''])]);

        $this->artisan('runs:catch-up')->assertSuccessful();

        Http::assertSentCount(1);
    });

    it('does nothing after a recent successful run', function () {
        $this->travelTo(Carbon::parse('2026-12-10 11:00:00'));
        Run::create(['trigger' => RunTrigger::Scheduled, 'started_at' => now()->subMinutes(90), 'status' => RunStatus::Succeeded]);

        $this->artisan('runs:catch-up')
            ->expectsOutput('Dernier passage réussi le 10/12/2026 à 09:30 : pas de rattrapage.')
            ->assertSuccessful();

        Http::assertNothingSent();
    });

    it('fails when n8n does not answer and there is no time left to wait', function () {
        Http::fake(['n8n:5678/*' => fn () => throw new ConnectionException('Connection refused')]);

        $this->artisan('runs:catch-up')->assertFailed();
    });
});
