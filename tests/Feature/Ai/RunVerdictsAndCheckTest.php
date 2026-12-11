<?php

use App\Enums\AiCallStatus;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use App\Enums\AnalysisStatus;
use App\Enums\SourceType;
use App\Ingestion\Alerts\AlertParsers;
use App\Jobs\AnalyzeOffer;
use App\Models\AiCall;
use App\Models\OfferPayload;
use App\Models\Run;
use App\Models\Setting;
use App\Models\Source;
use App\Runs\RunCounts;
use Tests\Support\AnalysisFixtures;

/*
 * Verdicts of the new offers of a run, recomputed after each analysis
 * (decision 0047), and the connection check "ai:check".
 */

beforeEach(function () {
    AnalysisFixtures::profile();
});

it('counts the verdicts of the offers the run created, and refreshes them after the analysis', function () {
    $run = Run::create(['trigger' => 'manual', 'status' => 'succeeded', 'started_at' => now()->subHour(), 'finished_at' => now()]);
    $analysed = AnalysisFixtures::offer();
    $waiting = AnalysisFixtures::offer(['external_id' => 'DEMO7011']);
    $failed = AnalysisFixtures::offer(['external_id' => 'DEMO7012', 'analysis_status' => AnalysisStatus::Failed]);
    $source = Source::ofType(SourceType::FranceTravail);

    foreach ([$analysed, $waiting, $failed] as $offer) {
        OfferPayload::create(['source_id' => $source->id, 'external_id' => $offer->external_id, 'payload' => '{"id":"'.$offer->external_id.'"}', 'payload_hash' => hash('sha256', $offer->external_id), 'run_id' => $run->id, 'offer_id' => $offer->id, 'received_at' => now(), 'processed_at' => now(), 'outcome' => 'created']);
    }

    app(RunCounts::class)->refresh($run);
    expect($run->fresh()->counts['verdicts'])->toEqual(['yes' => 0, 'maybe' => 0, 'no' => 0, 'incomplete' => 0, 'pending' => 2, 'failed' => 1]);

    fakeAi([AnalysisFixtures::answer()]);
    AnalyzeOffer::dispatch($analysed->id);

    expect($run->fresh()->counts['verdicts'])->toMatchArray(['yes' => 1, 'pending' => 1, 'failed' => 1]);
});

it('finds the source of an e-mail from the domain of its sender', function (string $sender, SourceType $type) {
    expect(AlertParsers::sourceTypeFor($sender))->toBe($type);
})->with([
    ['LinkedIn <jobalerts-noreply@linkedin.com>', SourceType::GmailLinkedin],
    ['Free-Work <jobs@free-work.com>', SourceType::GmailFreework],
    ['Welcome to the Jungle <alerts@welcometothejungle.com>', SourceType::GmailWttj],
    ['Alertes <alertes@emploi-demo.example>', SourceType::GmailOther],
]);

describe('ai:check', function () {
    it('sends one short request without personal data, and shows what came back', function () {
        $fake = fakeAi([['ok' => true, 'message' => 'Demande bien reçue.']]);

        $this->artisan('ai:check')
            ->expectsOutputToContain('Pilote : Claude Code (abonnement) · modèle : claude-opus-5-5 · effort : medium')
            ->expectsOutputToContain('Réponse : Demande bien reçue.')
            ->assertSuccessful();

        expect($fake->requests[0]->system)->not->toContain('Profil maître')
            ->and(AiCall::sole())->purpose->toBe(AiPurpose::ConnectionCheck)
            ->status->toBe(AiCallStatus::Succeeded);
    });

    it('checks another driver than the one of the settings', function () {
        fakeAi([['ok' => true, 'message' => 'Reçu.']], AiDriver::AnthropicApi);
        Setting::put(Setting::AI_DRIVER, AiDriver::ClaudeCode->value);

        $this->artisan('ai:check --driver=anthropic_api')->expectsOutputToContain('Pilote : API Anthropic')->assertSuccessful();

        expect(AiCall::sole()->driver)->toBe(AiDriver::AnthropicApi);
    });

    it('explains a driver that is not configured', function () {
        $this->artisan('ai:check')->expectsOutputToContain('CLAUDE_CODE_OAUTH_TOKEN')->assertFailed();
    });
});
