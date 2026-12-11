<?php

use App\Ai\AiCallFailed;
use App\Ai\AiUnavailable;
use App\Analysis\AnalysisInvalid;
use App\Analysis\OfferAnalyzer;
use App\Enums\AiCallStatus;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use App\Enums\AnalysisStatus;
use App\Enums\ApplicationStatus;
use App\Enums\OfferTextSource;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Ingestion\IncomingOffer;
use App\Ingestion\OfferIngestor;
use App\Jobs\AnalyzeOffer;
use App\Models\AiCall;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\Skill;
use App\Notifications\OfferAlert;
use App\Runs\RunCounts;
use Tests\Support\AnalysisFixtures;

/*
 * Analysis of a full offer (specification, "Analyse d'une offre"; decision
 * 0056), with the fake AI client: table of gaps, levels from the profile,
 * proofs that cite a line, verdict rules, one more attempt, then failure.
 */

beforeEach(function () {
    AnalysisFixtures::profile();
});

it('turns a valid answer into the verdict, the score and the table of gaps', function () {
    $fake = fakeAi([AnalysisFixtures::answer()]);
    $offer = AnalysisFixtures::offer();

    app(OfferAnalyzer::class)->analyze($offer);
    $offer->refresh();

    expect($offer->verdict)->toBe(Verdict::Yes)
        ->and($offer->score)->toBe(88)
        ->and($offer->verdict_reason)->toStartWith('Toutes les exigences sont couvertes')
        ->and($offer->analysis_status)->toBe(AnalysisStatus::Done)
        ->and($offer->ai_prompt_version)->toBe('offer-analysis-1')
        ->and($offer->analyzed_at)->not->toBeNull()
        ->and($offer->analysis['requirements'])->toHaveCount(4)
        ->and($offer->analysis['criteria']['salary']['status'])->toBe('ok');

    $first = $offer->analysis['requirements'][0];
    expect($first['skill'])->toBe('S2')
        ->and($first['skill_name'])->toBe('Laravel')
        ->and($first['profile_level'])->toBe('expert')
        ->and($first['proofs'][0])->toBe(['id' => 'S1', 'text' => 'PHP — niveau expert — preuve : Douze ans de développement PHP, du PHP 5.6 au PHP 8.5.'])
        ->and($first['proofs'][2]['id'])->toBe('E1.1');

    $call = AiCall::sole();
    expect($call->purpose)->toBe(AiPurpose::OfferAnalysis)
        ->and($call->status)->toBe(AiCallStatus::Succeeded)
        ->and($call->driver)->toBe(AiDriver::ClaudeCode)
        ->and($call->offer_id)->toBe($offer->id)
        ->and($call->input_tokens)->toBe(4000)
        ->and($call->output_tokens)->toBe(1500)
        // Opus 5.5: 4000 × 4 $ + 1500 × 20 $ per million tokens = 0.046 $.
        ->and((float) $call->cost_usd)->toBe(0.046)
        ->and($offer->analysis_ai_call_id)->toBe($call->id)
        ->and(json_decode($call->response, true))->toEqual(AnalysisFixtures::answer());

    // The request holds the profile and the offer, never the name of the person.
    $request = $fake->requests[0];
    expect($request->system)->toContain('[S2] Laravel — niveau expert')
        ->toContain('[E1.1] ')
        ->not->toContain('Camille Laurent')
        ->and($request->prompt)->toContain('Entreprise : Verdanix')
        ->toContain(AnalysisFixtures::OFFER_TEXT);
});

it('puts "yes" and "maybe" offers in the follow-up as "to validate"', function () {
    fakeAi([AnalysisFixtures::answer()]);
    $offer = AnalysisFixtures::offer();

    app(OfferAnalyzer::class)->analyze($offer);

    expect($offer->application()->sole()->status)->toBe(ApplicationStatus::ToValidate);
});

it('never shows a profile level above the one of the master profile', function () {
    Skill::where('name', 'MySQL')->update(['level' => 'intermediate']);
    fakeAi([AnalysisFixtures::answer(['verdict' => 'maybe', 'requirements' => [
        ...array_slice(AnalysisFixtures::answer()['requirements'], 0, 1),
        ['requirement' => 'MySQL', 'quote' => '', 'required_level' => 'advanced', 'skill' => 'S3', 'proofs' => ['S3'], 'gap' => 'minor', 'comment' => 'Un niveau de moins.'],
    ]])]);
    $offer = AnalysisFixtures::offer();

    app(OfferAnalyzer::class)->analyze($offer);

    expect($offer->fresh()->analysis['requirements'][1]['profile_level'])->toBe('intermediate');
});

it('asks again with the errors after an invalid answer, and keeps both calls', function () {
    $invalid = AnalysisFixtures::answer(['requirements' => [
        ['requirement' => 'PHP', 'quote' => '', 'required_level' => 'expert', 'skill' => 'S99', 'proofs' => ['E42'], 'gap' => 'none', 'comment' => ''],
    ]]);
    $fake = fakeAi([$invalid, AnalysisFixtures::answer()]);
    $offer = AnalysisFixtures::offer();

    app(OfferAnalyzer::class)->analyze($offer);

    $calls = AiCall::orderBy('id')->get();
    expect($offer->fresh()->verdict)->toBe(Verdict::Yes)
        ->and($calls)->toHaveCount(2)
        ->and($calls[0]->status)->toBe(AiCallStatus::Invalid)
        ->and($calls[0]->error)->toContain('« S99 » n\'est pas une ligne de compétence')
        ->and($calls[0]->error)->toContain('« E42 » n\'existe pas')
        ->and($calls[1]->status)->toBe(AiCallStatus::Succeeded)
        ->and($calls[1]->attempt)->toBe(2)
        ->and($fake->requests[1]->prompt)->toContain('## Ta réponse précédente était invalide')
        ->toContain('« S99 »');
});

it('refuses a gap smaller than the difference of levels, and a verdict against the rules', function () {
    $offer = AnalysisFixtures::offer();
    fakeAi([
        AnalysisFixtures::answer(['requirements' => [
            ['requirement' => 'Symfony confirmé', 'quote' => '', 'required_level' => 'advanced', 'skill' => 'S12', 'proofs' => ['S12'], 'gap' => 'none', 'comment' => ''],
        ]]),
        AnalysisFixtures::answer(['criteria' => [...AnalysisFixtures::answer()['criteria'], 'location' => ['status' => 'blocking', 'comment' => 'Hors zone.']]]),
    ]);

    expect(fn () => app(OfferAnalyzer::class)->analyze($offer))
        ->toThrow(AnalysisInvalid::class);

    $errors = AiCall::orderBy('id')->pluck('error');
    expect($errors[0])->toContain('le profil (S12) est au niveau Débutant : l\'écart est au moins « major »')
        ->and($errors[1])->toContain('le verdict doit être « no »');
});

it('refuses an answer outside the JSON schema', function () {
    fakeAi([['verdict' => 'peut-être'], ['score' => 'beaucoup']]);

    expect(fn () => app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer()))
        ->toThrow(AnalysisInvalid::class);

    expect(AiCall::where('status', AiCallStatus::Invalid)->count())->toBe(2);
});

it('drops a quote that cannot be found in the offer, without failing', function () {
    $answer = AnalysisFixtures::answer();
    $answer['requirements'][1]['quote'] = 'Oracle et PostgreSQL exigés';
    fakeAi([$answer]);
    $offer = AnalysisFixtures::offer();

    app(OfferAnalyzer::class)->analyze($offer);

    expect($offer->fresh()->analysis['requirements'][1]['quote'])->toBe('')
        ->and($offer->fresh()->analysis['warnings'][0])->toContain('Oracle et PostgreSQL exigés');
});

it('answers an identical request from the log instead of calling again, unless forced', function () {
    fakeAi([AnalysisFixtures::answer(), AnalysisFixtures::answer(['score' => 90])]);
    $offer = AnalysisFixtures::offer();

    app(OfferAnalyzer::class)->analyze($offer);
    app(OfferAnalyzer::class)->analyze($offer->fresh());
    expect(AiCall::count())->toBe(1);

    app(OfferAnalyzer::class)->analyze($offer->fresh(), force: true);
    expect(AiCall::count())->toBe(2)
        ->and($offer->fresh()->score)->toBe(90);
});

describe('the analysis job', function () {
    it('marks the offer "Analyse en échec" after two invalid answers', function () {
        fakeAi([['verdict' => 'non'], ['verdict' => 'non']]);
        $offer = AnalysisFixtures::offer();

        AnalyzeOffer::dispatch($offer->id);

        $offer->refresh();
        expect($offer->analysis_status)->toBe(AnalysisStatus::Failed)
            ->and($offer->verdict)->toBeNull()
            ->and($offer->analysis_error)->toContain('Deux réponses de Claude ne respectent pas le schéma');
    });

    it('leaves the offer waiting, with the reason, when the driver is not configured', function () {
        $offer = AnalysisFixtures::offer();

        AnalyzeOffer::dispatch($offer->id);

        $offer->refresh();
        expect($offer->analysis_status)->toBe(AnalysisStatus::Pending)
            ->and($offer->analysis_error)->toContain('CLAUDE_CODE_OAUTH_TOKEN')
            ->and(AiCall::count())->toBe(0);
    });

    it('leaves the offer waiting when Claude asks to wait, and sends nothing for 30 minutes', function () {
        fakeAi([new AiUnavailable(AiUnavailable::RATE_LIMITED, 'Claude demande d\'attendre : usage limit reached'), AnalysisFixtures::answer()]);
        $offer = AnalysisFixtures::offer();

        AnalyzeOffer::dispatch($offer->id);
        AnalyzeOffer::dispatch($offer->id);

        expect($offer->fresh()->analysis_status)->toBe(AnalysisStatus::Pending)
            ->and($offer->fresh()->analysis_error)->toContain('pas de nouvel appel avant')
            ->and(AiCall::count())->toBe(1);

        $this->travel(31)->minutes();
        AnalyzeOffer::dispatch($offer->id);

        expect($offer->fresh()->verdict)->toBe(Verdict::Yes);
    });

    it('retries a failed call, then marks the offer failed', function () {
        fakeAi([new AiCallFailed('La CLI Claude Code a échoué : erreur réseau')]);
        $offer = AnalysisFixtures::offer();

        expect(fn () => (new AnalyzeOffer($offer->id))->handle(app(OfferAnalyzer::class), app(RunCounts::class), app(OfferAlert::class)))
            ->toThrow(AiCallFailed::class);

        (new AnalyzeOffer($offer->id))->failed(new AiCallFailed('La CLI Claude Code a échoué : erreur réseau'));

        expect($offer->fresh()->analysis_status)->toBe(AnalysisStatus::Failed)
            ->and($offer->fresh()->analysis_error)->toContain('erreur réseau')
            ->and(AiCall::sole()->status)->toBe(AiCallStatus::Failed);
    });

    it('does not analyse a discarded offer', function () {
        $fake = fakeAi([AnalysisFixtures::answer()]);
        $offer = AnalysisFixtures::offer(['archived_at' => now()]);

        AnalyzeOffer::dispatch($offer->id);

        expect($fake->requests)->toBe([])
            ->and($offer->fresh()->verdict)->toBeNull();
    });
});

describe('from the ingestion', function () {
    it('analyses a full offer that passes the filters, once', function () {
        $fake = fakeAi([AnalysisFixtures::answer()]);

        $offer = app(OfferIngestor::class)->ingest(AnalysisFixtures::incoming())->offer->fresh();

        expect($offer->verdict)->toBe(Verdict::Yes)
            ->and($offer->analysis_status)->toBe(AnalysisStatus::Done)
            ->and($fake->requests)->toHaveCount(1);

        // Seen again: no new analysis.
        app(OfferIngestor::class)->ingest(AnalysisFixtures::incoming());
        expect($fake->requests)->toHaveCount(1);
    });

    it('never analyses an excerpt or a filtered offer', function () {
        $fake = fakeAi([]);

        $excerpt = app(OfferIngestor::class)->ingest(new IncomingOffer(
            source: SourceType::GmailLinkedin,
            title: 'Développeuse PHP',
            externalId: '4100000099',
            company: 'Ocrelune',
            location: 'Lyon',
            excerpt: "Développeuse PHP\nOcrelune\nLyon",
        ))->offer->fresh();

        expect($excerpt->verdict)->toBe(Verdict::Incomplete)
            ->and($excerpt->analysis_status)->toBeNull()
            ->and($fake->requests)->toBe([]);
    });

    it('tries a failed analysis again when a new text arrives, not otherwise', function () {
        $fake = fakeAi([AnalysisFixtures::answer()]);
        $offer = AnalysisFixtures::offer(['analysis_status' => AnalysisStatus::Failed, 'analysis_error' => 'Deux réponses invalides.']);

        app(OfferIngestor::class)->applyFilters($offer);
        expect($offer->fresh()->analysis_status)->toBe(AnalysisStatus::Failed)
            ->and($fake->requests)->toBe([]);

        app(OfferIngestor::class)->attachText($offer, OfferTextSource::Paste, AnalysisFixtures::OFFER_TEXT."\n\nAvantages : tickets restaurant.");
        expect($offer->fresh()->verdict)->toBe(Verdict::Yes)
            ->and($fake->requests)->toHaveCount(1);
    });
});

it('uses the model and effort of the settings', function () {
    Setting::put(Setting::AI_MODEL, 'claude-sonnet-5-5');
    Setting::put(Setting::AI_EFFORT, 'high');
    fakeAi([AnalysisFixtures::answer()]);

    app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer());

    expect(AiCall::sole())
        ->model->toBe('claude-sonnet-5-5')
        ->effort->toBe('high')
        // Sonnet 5.5: 4000 × 2 $ + 1500 × 10 $ per million tokens = 0.023 $.
        ->cost_usd->toEqual('0.0230');
});
