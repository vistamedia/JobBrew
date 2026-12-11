<?php

use App\Ai\AiAvailability;
use App\Ai\AiGateway;
use App\Ai\AiUnavailable;
use App\Analysis\OfferAnalyzer;
use App\Enums\AiCallStatus;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use App\Enums\AnalysisStatus;
use App\Jobs\AnalyzeOffer;
use App\Jobs\ExtractAlertEmail;
use App\Models\AiCall;
use App\Models\AlertEmail;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Tests\Support\AnalysisFixtures;

/*
 * Limits of the specification ("Coûts", decision 0057): a daily cap of calls
 * with the subscription, a monthly budget in euros with the API. Once reached,
 * no call goes out and the offers wait.
 */

beforeEach(function () {
    AnalysisFixtures::profile();
});

function aiCalls(AiDriver $driver, int $count, float $costEur = 0.0, ?CarbonInterface $at = null): void
{
    foreach (range(1, $count) as $ignored) {
        $call = AiCall::create([
            'purpose' => AiPurpose::OfferAnalysis,
            'status' => AiCallStatus::Succeeded,
            'driver' => $driver,
            'model' => 'claude-opus-5-5',
            'cost_eur' => $costEur,
        ]);
        $call->forceFill(['created_at' => $at ?? now()])->save();
    }
}

it('stops the calls of the subscription once the daily cap is reached', function () {
    Setting::put(Setting::AI_DAILY_CAP, 3);
    aiCalls(AiDriver::ClaudeCode, 3);
    $fake = fakeAi([AnalysisFixtures::answer()]);
    $offer = AnalysisFixtures::offer();

    expect(fn () => app(OfferAnalyzer::class)->analyze($offer))
        ->toThrow(AiUnavailable::class, 'Plafond de 3 appels à Claude par jour atteint');

    expect($fake->requests)->toBe([])
        ->and(AiCall::count())->toBe(3);

    AnalyzeOffer::dispatch($offer->id);
    expect($offer->fresh()->analysis_status)->toBe(AnalysisStatus::Pending)
        ->and($offer->fresh()->analysis_error)->toContain('reprennent demain');
});

it('counts the calls of today only, and every call sent, whatever its outcome', function () {
    Setting::put(Setting::AI_DAILY_CAP, 3);
    aiCalls(AiDriver::ClaudeCode, 5, at: now()->subDay());
    aiCalls(AiDriver::ClaudeCode, 2);
    AiCall::query()->latest('id')->first()->update(['status' => AiCallStatus::Failed]);
    fakeAi([AnalysisFixtures::answer()]);

    app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer());

    expect(AiCall::where('created_at', '>=', today())->count())->toBe(3)
        ->and(app(AiAvailability::class)->blocker())->toContain('Plafond de 3 appels');
});

it('stops the calls of the API once the monthly budget is reached', function () {
    Setting::put(Setting::AI_MONTHLY_BUDGET, 1.5);
    aiCalls(AiDriver::AnthropicApi, 3, 0.5);
    $fake = fakeAi([AnalysisFixtures::answer()], AiDriver::AnthropicApi);

    expect(fn () => app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer()))
        ->toThrow(AiUnavailable::class, 'Budget mensuel de 1,50 € atteint');

    expect($fake->requests)->toBe([]);
});

it('counts the spending of the current month only, and of the API only', function () {
    Setting::put(Setting::AI_MONTHLY_BUDGET, 1.5);
    aiCalls(AiDriver::AnthropicApi, 3, 0.5, now()->subMonthNoOverflow());
    aiCalls(AiDriver::ClaudeCode, 10, 0.5);
    fakeAi([AnalysisFixtures::answer()], AiDriver::AnthropicApi);

    app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer());

    expect(AiCall::where('driver', AiDriver::AnthropicApi)->where('created_at', '>=', now()->startOfMonth())->count())->toBe(1);
});

it('never sends while Claude asked to wait', function () {
    Cache::put(AiGateway::PAUSE_KEY, now()->addMinutes(10)->toIso8601String());
    $fake = fakeAi([AnalysisFixtures::answer()]);

    expect(fn () => app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer()))
        ->toThrow(AiUnavailable::class);

    expect($fake->requests)->toBe([])
        ->and(app(AiAvailability::class)->blocker())->toContain('Claude a demandé d\'attendre');
});

describe('ai:process-pending', function () {
    it('queues the offers waiting for their analysis and the e-mails of an unknown format', function () {
        fakeAi([]);
        Bus::fake();
        $pending = AnalysisFixtures::offer();
        AnalysisFixtures::offer(['external_id' => 'DEMO7009', 'archived_at' => now()]);
        AnalysisFixtures::offer(['external_id' => 'DEMO7010', 'analysis_status' => AnalysisStatus::Failed]);
        $unknown = AlertEmail::create(['message_id' => 'demo-ai-1', 'sender' => 'Alertes <alertes@emploi-demo.example>', 'subject' => 'Offres', 'received_at' => now(), 'body_text' => 'Une offre']);
        AlertEmail::create(['message_id' => 'demo-ai-2', 'sender' => 'LinkedIn <jobalerts-noreply@linkedin.com>', 'subject' => 'Offres', 'received_at' => now(), 'body_text' => 'Une offre']);

        $this->artisan('ai:process-pending')
            ->expectsOutputToContain('1 offre(s) à analyser et 1 e-mail(s) au format inconnu mis en file.')
            ->assertSuccessful();

        Bus::assertDispatchedTimes(AnalyzeOffer::class, 1);
        Bus::assertDispatched(AnalyzeOffer::class, fn (AnalyzeOffer $job): bool => $job->offerId === $pending->id && $job->queue === 'ai');
        Bus::assertDispatched(ExtractAlertEmail::class, fn ($job): bool => $job->alertEmailId === $unknown->id);
    });

    it('queues nothing while a limit holds', function () {
        Setting::put(Setting::AI_DAILY_CAP, 1);
        aiCalls(AiDriver::ClaudeCode, 1);
        fakeAi([]);
        Bus::fake();
        AnalysisFixtures::offer();

        $this->artisan('ai:process-pending')
            ->expectsOutputToContain('Rien n\'est mis en file : Plafond de 1 appels')
            ->assertSuccessful();

        Bus::assertNothingDispatched();
    });

    it('queues nothing while the driver is not configured', function () {
        Bus::fake();
        AnalysisFixtures::offer();

        $this->artisan('ai:process-pending')->expectsOutputToContain('CLAUDE_CODE_OAUTH_TOKEN')->assertSuccessful();

        Bus::assertNothingDispatched();
    });
});
