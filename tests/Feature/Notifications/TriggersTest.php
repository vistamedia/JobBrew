<?php

use App\Ai\AiClients;
use App\Ai\AiUnavailable;
use App\Enums\AiDriver;
use App\Enums\AnalysisStatus;
use App\Enums\ApplicationStatus;
use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use App\Enums\OfferCompleteness;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Jobs\AnalyzeOffer;
use App\Models\AlertEmail;
use App\Models\Application;
use App\Models\Offer;
use App\Models\OfferPayload;
use App\Models\OutgoingNotification;
use App\Models\Run;
use App\Models\Setting;
use App\Models\Source;
use App\Models\User;
use App\Notifications\RunSummaries;
use App\Runs\RunCounts;
use Illuminate\Support\Carbon;
use Tests\Support\AnalysisFixtures;
use Tests\Support\FakeAiClient;

/*
 * When JobBrew notifies Emmanuel (decision 0063): the first "Oui" of an offer,
 * the summary of a run once its analyses are done, the follow-ups at the first
 * run of the day, the AI limits. Fake AI and fake notify webhook.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 10:30:00'));
    User::factory()->create(['email' => 'emmanuel@example.com']);
    AnalysisFixtures::profile();
    config(['services.n8n.api_token' => 'jeton-notif']);
});

function maybeAnswer(): array
{
    return AnalysisFixtures::answer([
        'criteria' => [...AnalysisFixtures::answer()['criteria'], 'salary' => ['status' => 'negotiable', 'comment' => 'Salaire à confirmer.']],
        'verdict' => 'maybe',
        'verdict_reason' => 'Les exigences sont couvertes. Le salaire reste à négocier.',
        'score' => 74,
    ]);
}

function noAnswer(): array
{
    return AnalysisFixtures::answer([
        'criteria' => [...AnalysisFixtures::answer()['criteria'], 'location' => ['status' => 'blocking', 'comment' => 'Hors des zones du profil.']],
        'verdict' => 'no',
        'verdict_reason' => 'Le lieu est hors des zones du profil. Le poste ne convient pas.',
        'score' => 20,
    ]);
}

/**
 * A run that brought these offers from France Travail pages.
 *
 * @param  list<Offer>  $offers
 */
function runBringing(array $offers, RunStatus $status = RunStatus::Running): Run
{
    $run = Run::create(['trigger' => RunTrigger::Scheduled, 'started_at' => now()->subMinutes(6), 'status' => $status, 'finished_at' => $status === RunStatus::Running ? null : now(), 'counts' => [], 'errors' => []]);
    $source = Source::ofType(SourceType::FranceTravail);

    foreach ($offers as $offer) {
        OfferPayload::create(['source_id' => $source->id, 'external_id' => $offer->external_id, 'payload' => '{"id":"'.$offer->external_id.'"}', 'payload_hash' => hash('sha256', $offer->external_id), 'run_id' => $run->id, 'offer_id' => $offer->id, 'received_at' => now(), 'processed_at' => now(), 'outcome' => 'created']);
    }

    return $run;
}

function finishSummarizedRun(Run $run): void
{
    test()->withToken('jeton-notif')->postJson("/api/runs/{$run->id}/finish", ['errors' => [], 'stats' => []])->assertOk();
}

describe('alert for each new "Oui" offer', function () {
    it('leaves as soon as the analysis gives "Oui", with everything the specification asks for', function () {
        fakeAi([AnalysisFixtures::answer()]);
        $offer = AnalysisFixtures::offer(['url' => 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO7001']);

        AnalyzeOffer::dispatch($offer->id);

        $alert = OutgoingNotification::sole();
        $email = fakeNotifications()->sent[0]['email'];

        expect($alert)->kind->toBe(NotificationKind::OfferAlert)
            ->offer_id->toBe($offer->id)
            ->status->toBe(NotificationStatus::Sent)
            ->title->toBe('Oui : Développeur PHP Laravel (H/F) — Verdanix')
            ->and($email['text'])->toContain(
                'Verdanix · 69 - Lyon 3e',
                'CDI · 45 – 52 k€',
                'Télétravail : 2 jours par semaine',
                'Score : 88/100',
                'Toutes les exigences sont couvertes au niveau demandé. Lieu, contrat, salaire et télétravail respectent les critères.',
                'Offre d\'origine : https://candidat.francetravail.fr/offres/recherche/detail/DEMO7001',
                "Dans JobBrew (sur l'ordinateur) : http://127.0.0.1/offres/{$offer->id}",
            );
    });

    it('does not alert for "Peut-être" or "Non"', function (string $verdict) {
        fakeAi([$verdict === 'maybe' ? maybeAnswer() : noAnswer()]);

        AnalyzeOffer::dispatch(AnalysisFixtures::offer()->id);

        expect(OutgoingNotification::count())->toBe(0);
    })->with(['maybe', 'no']);

    it('alerts once per offer, even when a new analysis gives "Oui" again', function () {
        fakeAi([AnalysisFixtures::answer(), maybeAnswer(), AnalysisFixtures::answer(['score' => 90])]);
        $offer = AnalysisFixtures::offer();

        AnalyzeOffer::dispatch($offer->id);

        foreach ([1, 2] as $rerun) {
            $offer->refresh()->update(['analysis_status' => AnalysisStatus::Pending]);
            AnalyzeOffer::dispatch($offer->id, force: true);
        }

        expect($offer->refresh()->verdict)->toBe(Verdict::Yes)
            ->and(OutgoingNotification::count())->toBe(1);
    });

    it('alerts when "Relancer l\'analyse" turns an offer into "Oui" for the first time', function () {
        fakeAi([maybeAnswer(), AnalysisFixtures::answer()]);
        $offer = AnalysisFixtures::offer();
        AnalyzeOffer::dispatch($offer->id);
        expect(OutgoingNotification::count())->toBe(0);

        $offer->refresh()->update(['analysis_status' => AnalysisStatus::Pending]);
        AnalyzeOffer::dispatch($offer->id, force: true);

        expect(OutgoingNotification::sole()->offer_id)->toBe($offer->id);
    });

    it('does not alert for a discarded offer', function () {
        fakeAi([AnalysisFixtures::answer()]);
        $offer = AnalysisFixtures::offer(['archived_at' => now()]);

        AnalyzeOffer::dispatch($offer->id, force: true);

        expect($offer->refresh()->verdict)->toBe(Verdict::Yes)
            ->and(OutgoingNotification::count())->toBe(0);
    });

    it('holds the alert of an analysis finished during the quiet hours', function () {
        $this->travelTo(Carbon::parse('2026-12-10 21:20'));
        fakeAi([AnalysisFixtures::answer()]);

        AnalyzeOffer::dispatch(AnalysisFixtures::offer()->id);

        expect(OutgoingNotification::sole()->status)->toBe(NotificationStatus::Held)
            ->and(fakeNotifications()->sent)->toBe([]);
    });
});

describe('run summary', function () {
    it('leaves once the run is finished and its analyses are done, "Oui" first', function () {
        $yes = AnalysisFixtures::offer(['external_id' => 'DEMO7101', 'title' => 'Développeur Laravel', 'url' => 'https://example.com/7101']);
        $maybe = AnalysisFixtures::offer(['external_id' => 'DEMO7102', 'title' => 'Développeur PHP']);
        $no = AnalysisFixtures::offer(['external_id' => 'DEMO7103', 'title' => 'Développeur PHP senior']);
        $run = runBringing([$maybe, $yes, $no]);
        fakeAi([maybeAnswer(), AnalysisFixtures::answer(), noAnswer()]);

        AnalyzeOffer::dispatch($maybe->id);
        finishSummarizedRun($run);
        expect(OutgoingNotification::where('kind', 'run_summary')->count())->toBe(0)
            ->and($run->refresh()->summarized_at)->toBeNull();

        AnalyzeOffer::dispatch($yes->id);
        expect(OutgoingNotification::where('kind', 'run_summary')->count())->toBe(0);

        AnalyzeOffer::dispatch($no->id);

        $summary = OutgoingNotification::where('kind', 'run_summary')->sole();
        $text = collect(fakeNotifications()->ofKind('run_summary'))->sole()['email']['text'];

        expect($summary->run_id)->toBe($run->id)
            ->and($summary->title)->toBe('Passage de 10:24 : 1 Oui, 1 Peut-être')
            ->and($run->refresh()->summarized_at)->not->toBeNull()
            ->and($text)->toContain("Passage n° {$run->id} (planifié), du 10/12 de 10:24 à 10:30 : réussi.")
            ->and(strpos($text, '[Oui] Développeur Laravel — Verdanix'))->toBeLessThan(strpos($text, '[Peut-être] Développeur PHP — Verdanix'))
            ->and($text)->toContain('Les exigences sont couvertes. Le salaire reste à négocier.', 'Offre : https://example.com/7101')
            ->and($text)->not->toContain('Développeur PHP senior');
    });

    it('sends nothing when the run brought no "Oui", "Peut-être" or "À compléter", and decides it once', function () {
        $no = AnalysisFixtures::offer();
        $run = runBringing([$no]);
        fakeAi([noAnswer()]);

        finishSummarizedRun($run);
        AnalyzeOffer::dispatch($no->id);

        expect($run->refresh()->summarized_at)->not->toBeNull()
            ->and(OutgoingNotification::count())->toBe(0);

        // A later analysis of an offer of this run sends no late summary.
        $no->refresh()->update(['analysis_status' => AnalysisStatus::Pending]);
        fakeAi([maybeAnswer()]);
        AnalyzeOffer::dispatch($no->id, force: true);

        expect(OutgoingNotification::count())->toBe(0);
    });

    it('counts the "À compléter" offers of the alert e-mails of the run', function () {
        $run = runBringing([]);
        $email = AlertEmail::create(['run_id' => $run->id, 'message_id' => 'demo-1', 'sender' => 'LinkedIn <jobalerts-noreply@linkedin.com>', 'subject' => 'Alerte', 'received_at' => now(), 'headers' => [], 'body_text' => 'x', 'parser' => 'linkedin', 'parsed_at' => now(), 'outcomes' => ['created' => 1], 'offers_found' => 1]);
        Offer::create(['source_id' => Source::ofType(SourceType::GmailLinkedin)->id, 'alert_email_id' => $email->id, 'title' => 'Lead developer PHP', 'company' => 'Brumaire', 'location' => 'Marseille', 'url' => 'https://www.linkedin.com/jobs/view/1', 'completeness' => OfferCompleteness::Excerpt, 'verdict' => Verdict::Incomplete]);

        finishSummarizedRun($run);

        $text = collect(fakeNotifications()->ofKind('run_summary'))->sole()['email']['text'];

        expect(OutgoingNotification::sole()->title)->toBe('Passage de 10:24 : 1 À compléter')
            ->and($text)->toContain('[À compléter] Lead developer PHP — Brumaire', '« À compléter » : extrait d\'une alerte e-mail.');
    });

    it('leaves 30 minutes after the end when analyses still wait, saying why', function () {
        $yes = AnalysisFixtures::offer(['external_id' => 'DEMO7101', 'verdict' => Verdict::Yes, 'analysis_status' => AnalysisStatus::Done, 'score' => 80]);
        $waiting = AnalysisFixtures::offer(['external_id' => 'DEMO7102']);
        $run = runBringing([$yes, $waiting]);

        finishSummarizedRun($run);
        $this->travel(29)->minutes();
        $this->artisan('notifications:process')->assertSuccessful();
        expect(OutgoingNotification::count())->toBe(0);

        $this->travel(2)->minutes();
        $this->artisan('notifications:process')->expectsOutputToContain('1 résumé(s) de passage décidé(s)')->assertSuccessful();

        expect(OutgoingNotification::sole()->title)->toBe('Passage de 10:24 : 1 Oui')
            ->and(fakeNotifications()->sent[0]['email']['text'])->toContain('1 élément attend encore d\'être traité ou analysé : Le pilote « Claude Code » n\'a pas de jeton');

        $this->artisan('notifications:process')->expectsOutputToContain('0 résumé(s)')->assertSuccessful();
    });

    it('is not sent for a run still running', function () {
        $yes = AnalysisFixtures::offer(['verdict' => Verdict::Yes, 'analysis_status' => AnalysisStatus::Done]);
        $run = runBringing([$yes]);

        app(RunCounts::class)->refresh($run);

        expect(app(RunSummaries::class)->consider($run->refresh()))->toBeNull()
            ->and(OutgoingNotification::count())->toBe(0);
    });
});

describe('follow-ups at the first run of the day', function () {
    beforeEach(function () {
        $this->due = Application::create(['offer_id' => AnalysisFixtures::offer(['url' => 'https://example.com/relance'])->id, 'status' => ApplicationStatus::Sent, 'sent_at' => Carbon::parse('2026-11-29 09:00'), 'follow_up_at' => Carbon::parse('2026-12-09')]);
        Application::create(['offer_id' => AnalysisFixtures::offer(['external_id' => 'DEMO7201'])->id, 'status' => ApplicationStatus::Sent, 'sent_at' => Carbon::parse('2026-12-05 09:00'), 'follow_up_at' => Carbon::parse('2026-12-15')]);
        Application::create(['offer_id' => AnalysisFixtures::offer(['external_id' => 'DEMO7202'])->id, 'status' => ApplicationStatus::FollowedUp, 'sent_at' => Carbon::parse('2026-11-20 09:00'), 'follow_up_at' => Carbon::parse('2026-11-30')]);
    });

    it('lists the sent applications whose follow-up date is reached, once a day', function () {
        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=manual')->assertJson(['run' => true]);

        $notification = OutgoingNotification::sole();
        $text = fakeNotifications()->sent[0]['email']['text'];

        expect($notification->kind)->toBe(NotificationKind::FollowUps)
            ->and($notification->dedupe_key)->toBe('follow_ups:2026-12-10')
            ->and($notification->title)->toBe('Relances du jour : 1 candidature')
            ->and($text)->toContain('Développeur PHP Laravel (H/F) — Verdanix', 'Envoyée le 29/11/2026 · relance prévue le 09/12/2026', 'Offre : https://example.com/relance');

        Run::query()->update(['status' => RunStatus::Succeeded, 'finished_at' => now()]);
        $this->travelTo(Carbon::parse('2026-12-10 13:30'));
        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=scheduled')->assertJson(['run' => true]);

        expect(OutgoingNotification::count())->toBe(1);

        Run::query()->update(['status' => RunStatus::Succeeded, 'finished_at' => now()]);
        $this->travelTo(Carbon::parse('2026-12-11 07:30'));
        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=scheduled')->assertJson(['run' => true]);

        expect(OutgoingNotification::count())->toBe(2);
    });

    it('waits for a run outside the quiet hours', function () {
        $this->travelTo(Carbon::parse('2026-12-10 06:40'));
        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=catch_up')->assertJson(['run' => true]);

        expect(OutgoingNotification::count())->toBe(0);
    });

    it('sends nothing when no follow-up is due', function () {
        $this->due->update(['status' => ApplicationStatus::FollowedUp]);

        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=manual')->assertJson(['run' => true]);

        expect(OutgoingNotification::count())->toBe(0);
    });
});

describe('AI limits (specification, "Coûts")', function () {
    it('tells once a day that the daily cap stopped the analyses', function () {
        fakeAi([AnalysisFixtures::answer(), AnalysisFixtures::answer()]);
        Setting::put(Setting::AI_DAILY_CAP, 1);
        $first = AnalysisFixtures::offer(['external_id' => 'DEMO7301', 'title' => 'Développeur Laravel A']);
        $second = AnalysisFixtures::offer(['external_id' => 'DEMO7302', 'title' => 'Développeur Laravel B']);
        $third = AnalysisFixtures::offer(['external_id' => 'DEMO7303', 'title' => 'Développeur Laravel C']);

        foreach ([$first, $second, $third] as $offer) {
            AnalyzeOffer::dispatch($offer->id);
        }

        $notice = OutgoingNotification::where('kind', 'ai_limit')->sole();

        expect($notice->dedupe_key)->toBe('ai_limit:daily_cap:2026-12-10')
            ->and($notice->title)->toBe('Analyses arrêtées : plafond du 10/12 atteint')
            ->and(fakeNotifications()->ofKind('ai_limit')[0]['email']['text'])->toContain('Plafond de 1 appels à Claude par jour atteint', '2 offres attendent leur analyse');
    });

    it('tells once a month for the budget of the API', function () {
        fakeAi([], AiDriver::AnthropicApi);
        Setting::put(Setting::AI_MONTHLY_BUDGET, 0);

        AnalyzeOffer::dispatch(AnalysisFixtures::offer()->id);
        $this->travel(3)->days();
        AnalyzeOffer::dispatch(AnalysisFixtures::offer(['external_id' => 'DEMO7302'])->id);

        expect(OutgoingNotification::sole()->dedupe_key)->toBe('ai_limit:monthly_budget:2026-12');
    });

    it('tells when Claude asks to wait', function () {
        fakeAi([new AiUnavailable(AiUnavailable::RATE_LIMITED, 'Claude demande d\'attendre : limite d\'utilisation atteinte.')]);

        AnalyzeOffer::dispatch(AnalysisFixtures::offer()->id);

        expect(OutgoingNotification::sole())->title->toBe('Analyses en pause : Claude demande d\'attendre')
            ->dedupe_key->toBe('ai_limit:rate_limited:2026-12-10');
    });

    it('says nothing for a driver without token: a setup state, shown on screen', function () {
        app(AiClients::class)->fake(FakeAiClient::unconfigured(AiDriver::ClaudeCode));

        AnalyzeOffer::dispatch(AnalysisFixtures::offer()->id);

        expect(OutgoingNotification::count())->toBe(0);
    });
});

it('meets the acceptance criterion: a "Oui" offer of a run is alerted before the run is even summarized', function () {
    $offer = AnalysisFixtures::offer(['url' => 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO7001']);
    $run = runBringing([$offer]);
    fakeAi([AnalysisFixtures::answer()]);

    // The offer arrives during the run: its analysis starts at once, on the "ai" queue.
    AnalyzeOffer::dispatch($offer->id);
    $alertAt = OutgoingNotification::where('kind', 'offer_alert')->sole()->sent_at;

    $this->travel(2)->minutes();
    finishSummarizedRun($run);

    expect($alertAt->lessThanOrEqualTo($run->refresh()->finished_at))->toBeTrue()
        ->and(array_column(fakeNotifications()->sent, 'kind'))->toBe(['offer_alert', 'run_summary']);
});
