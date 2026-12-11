<?php

use App\Ai\AiCallFailed;
use App\Ai\AiClients;
use App\Analysis\ProfileDigest;
use App\Dossier\DossierWork;
use App\Dossier\ResponseDossierWriter;
use App\Enums\AiCallStatus;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use App\Enums\DossierStatus;
use App\Enums\Verdict;
use App\Jobs\PrepareDossier;
use App\Models\AiCall;
use App\Models\CvVersion;
use App\Models\LetterVersion;
use App\Models\ResponseDossier;
use App\Models\Setting;
use Tests\Support\AnalysisFixtures;
use Tests\Support\DossierFixtures;
use Tests\Support\FakeAiClient;

/*
 * Response dossier (specification, "Dossier de réponse"; decisions 0066 and
 * 0067), with the fake AI client: what is sent to Claude, what is kept, one
 * more attempt, then failure; the work on the queue and its state.
 */

beforeEach(function () {
    AnalysisFixtures::profile();
    $this->offer = DossierFixtures::analysedOffer();
});

it('turns a valid answer into a dossier with signed letters and a recommendation', function () {
    fakeAi([DossierFixtures::answer()]);

    $dossier = app(ResponseDossierWriter::class)->prepare($this->offer);
    $dossier->load('letterVersions', 'recommendedLetterVersion', 'recommendedCvVersion');

    expect($dossier->reading['probable_reader'])->toBe('tech_lead')
        ->and($dossier->reading['expectations'])->toHaveCount(3)
        ->and($dossier->arguments)->toHaveCount(4)
        ->and($dossier->arguments[0])->toMatchArray(['id' => 'A1', 'requirement' => 'R1', 'requirement_label' => 'PHP et Laravel', 'strength' => 'strong'])
        ->and($dossier->arguments[0]['proofs'][1])->toBe(['id' => 'E1.1', 'text' => 'Conception et développement d\'un outil de planification utilisé par 300 personnes.'])
        ->and($dossier->weaknesses[0])->toMatchArray(['requirement' => null, 'approach' => 'avoid'])
        ->and($dossier->letterVersions)->toHaveCount(3)
        ->and($dossier->recommendedLetterVersion->is($dossier->letterVersions[0]))->toBeTrue()
        ->and($dossier->recommendation)->toStartWith('La version 1 répond')
        ->and($dossier->recommendedCvVersion->key)->toBe('developer')
        ->and($dossier->cv_recommendation)->toBe('Poste de développeuse : la version développeuse.')
        ->and($dossier->warnings)->toBe([]);

    $letter = $dossier->letterVersions[1];
    expect($letter->angle)->toBe('Qualité et tests automatisés')
        ->and($letter->body)->toBe(DossierFixtures::LETTER_2."\n\nCamille Laurent")
        ->and($letter->highlighted_arguments)->toBe(['A3', 'A1'])
        ->and($letter->offer_quote)->toBe('écrire les tests automatisés (Pest)')
        ->and($letter->pros)->toBe(['Répond directement à l\'offre.'])
        ->and($letter->chosen)->toBeFalse()
        ->and($letter->edited_body)->toBeNull();

    $call = AiCall::query()->where('purpose', AiPurpose::ResponseDossier)->sole();
    expect($call->status)->toBe(AiCallStatus::Succeeded)
        ->and($call->offer_id)->toBe($this->offer->id)
        ->and($call->prompt_version)->toBe('response-dossier-1')
        ->and($dossier->ai_call_id)->toBe($call->id);
});

it('sends the profile with the writing rules, the offer and its analysis, never the name', function () {
    $fake = fakeAi([DossierFixtures::answer()]);

    app(ResponseDossierWriter::class)->prepare($this->offer);
    $request = $fake->requests[0];

    expect($request->purpose)->toBe(AiPurpose::ResponseDossier)
        ->and($request->system)
        ->toContain('Entre 148 et 198 mots, signature non comprise')
        ->toContain('[S2] Laravel — niveau expert')
        ->toContain('[P1] Accroche : Développeuse Laravel autonome')
        ->toContain('Longueur : 150 à 200 mots, signature comprise')
        ->toContain('Version de CV « developer » : CV développeuse')
        ->toContain('Choix du CV : Version développeuse pour un poste technique')
        ->not->toContain('Camille Laurent')
        ->not->toContain('Client Confidentiel SA')
        ->not->toContain('rockstar')
        ->and($request->prompt)
        ->toContain('Entreprise : Verdanix')
        ->toContain(AnalysisFixtures::OFFER_TEXT)
        ->toContain('[R1] PHP et Laravel — niveau demandé : avancé — compétence du profil : S2 (Laravel, expert) — preuves : S1, S2, E1.1 — écart : aucun')
        ->toContain('- Salaire : conforme — 45 à 52 k€, dans la cible.')
        ->toContain('Verdict : Oui (score 88).');
});

it('asks once more with the errors, then keeps the valid answer', function () {
    $tooLong = DossierFixtures::answer();
    $tooLong['letters'][2]['body'] .= ' '.str_repeat('encore ', 60);
    $fake = fakeAi([$tooLong, DossierFixtures::answer()]);

    $dossier = app(ResponseDossierWriter::class)->prepare($this->offer);

    expect($dossier->letterVersions()->count())->toBe(3)
        ->and($fake->requests[1]->prompt)->toContain('Ta réponse précédente était invalide')
        ->toContain('letters[2] (version 3) : 217 mots sans la signature (219 avec) ; il en faut de 148 à 198 sans la signature (150 à 200 avec).');

    $calls = AiCall::query()->where('purpose', AiPurpose::ResponseDossier)->orderBy('id')->get();
    expect($calls->pluck('status')->all())->toBe([AiCallStatus::Invalid, AiCallStatus::Succeeded])
        ->and($calls[1]->attempt)->toBe(2);
});

it('keeps the dossier work on the offer and closes it when the dossier is ready', function () {
    fakeAi([DossierFixtures::answer()]);

    expect(app(DossierWork::class)->prepare($this->offer))->toBeNull();

    $this->offer->refresh();
    expect($this->offer->dossier_status)->toBeNull()
        ->and($this->offer->dossier_task)->toBeNull()
        ->and(ResponseDossier::query()->where('offer_id', $this->offer->id)->count())->toBe(1);

    // A second dossier is added, never replacing the first one.
    fakeAi([DossierFixtures::answer(['recommendation' => [...DossierFixtures::answer()['recommendation'], 'letter' => 2]])]);
    app(DossierWork::class)->prepare($this->offer->refresh());

    expect(ResponseDossier::query()->where('offer_id', $this->offer->id)->count())->toBe(2)
        ->and(LetterVersion::count())->toBe(6);
});

it('fails the dossier after two invalid answers, with the errors', function () {
    $invalid = DossierFixtures::answer(['arguments' => array_slice(DossierFixtures::answer()['arguments'], 0, 2)]);
    fakeAi([$invalid, $invalid]);

    app(DossierWork::class)->prepare($this->offer);
    $this->offer->refresh();

    expect($this->offer->dossier_status)->toBe(DossierStatus::Failed)
        ->and($this->offer->dossier_error)->toContain('arguments : 2 arguments ; il en faut de 4 à 6.')
        ->and(DossierWork::describe($this->offer))->toBe('Préparation du dossier de réponse')
        ->and(ResponseDossier::count())->toBe(0);
});

it('lets the queue retry an error of the call, then fails the work', function () {
    fakeAi([new AiCallFailed('Délai dépassé.')]);
    $this->offer->update(['dossier_status' => DossierStatus::Pending, 'dossier_task' => ['kind' => 'prepare', 'requested_at' => now()->toIso8601String()]]);
    $job = new PrepareDossier($this->offer->id);

    expect(fn () => $job->handle(app(ResponseDossierWriter::class)))->toThrow(AiCallFailed::class)
        ->and($this->offer->refresh()->dossier_status)->toBe(DossierStatus::Pending)
        ->and($this->offer->dossier_error)->toBe('Essai 1 sur 3 : Délai dépassé.');

    $job->failed(new AiCallFailed('Délai dépassé.'));

    expect($this->offer->refresh()->dossier_status)->toBe(DossierStatus::Failed)
        ->and($this->offer->dossier_error)->toBe('Délai dépassé.')
        ->and(AiCall::query()->where('purpose', AiPurpose::ResponseDossier)->sole()->status)->toBe(AiCallStatus::Failed);
});

it('refuses at once, with the reason, what cannot be prepared now', function () {
    // No driver configured: the reason, and nothing queued.
    app(AiClients::class)->fake(FakeAiClient::unconfigured(AiDriver::ClaudeCode));
    expect(app(DossierWork::class)->prepare($this->offer))->toStartWith('Aucun appel à Claude ne peut partir : le pilote « Claude Code » n\'a pas de jeton')
        ->and($this->offer->refresh()->dossier_status)->toBeNull();

    fakeAi([]);

    // Daily cap reached.
    Setting::put(Setting::AI_DAILY_CAP, 1);
    expect(app(DossierWork::class)->prepare($this->offer))->toContain('ne peut partir : plafond de 1 appels à Claude par jour atteint');
    Setting::put(Setting::AI_DAILY_CAP, 40);

    // Not a "Oui" or "Peut-être" offer.
    $this->offer->update(['verdict' => Verdict::No]);
    expect(app(DossierWork::class)->prepare($this->offer))->toContain('pour une offre « Oui » ou « Peut-être »');
    $this->offer->update(['verdict' => Verdict::Yes]);

    // Claude already working on it.
    $this->offer->update(['dossier_status' => DossierStatus::Pending, 'dossier_task' => ['kind' => 'prepare', 'requested_at' => now()->toIso8601String()]]);
    expect(app(DossierWork::class)->prepare($this->offer))->toContain('Claude travaille déjà sur ce dossier');

    // A task that should long be over no longer blocks.
    $this->offer->update(['dossier_task' => ['kind' => 'prepare', 'requested_at' => now()->subHours(2)->toIso8601String()]]);
    expect(DossierWork::isRunning($this->offer))->toBeFalse();
});

it('writes a new version of a letter with an instruction, from the text Emmanuel sees', function () {
    fakeAi([DossierFixtures::answer()]);
    $dossier = app(ResponseDossierWriter::class)->prepare($this->offer);
    $base = $dossier->letterVersions()->first();
    $base->update(['edited_body' => "Madame, Monsieur,\n\nTexte modifié par Camille."]);

    $fake = fakeAi([DossierFixtures::regeneration()]);
    expect(app(DossierWork::class)->regenerate($base, '  Plus court  '))->toBeNull();

    $version = LetterVersion::query()->latest('id')->first();
    expect($version->based_on_id)->toBe($base->id)
        ->and($version->instruction)->toBe('Plus court')
        ->and($version->response_dossier_id)->toBe($dossier->id)
        ->and($version->angle)->toBe('Expertise Laravel, plus directe')
        ->and($version->body)->toEndWith("\n\nCamille Laurent")
        ->and($version->aiCall->purpose)->toBe(AiPurpose::LetterRegeneration)
        ->and($this->offer->refresh()->dossier_status)->toBeNull();

    $request = $fake->requests[0];
    expect($request->prompt)->toContain('## Lettre à réécrire')
        ->toContain('Texte modifié par Camille.')
        ->toContain("## Consigne\n\nPlus court")
        ->toContain('[A1] Six applications Laravel en production')
        ->and($request->promptVersion)->toBe('letter-regeneration-1')
        ->and($request->system)->toContain('Tu réécris une lettre de motivation')->not->toContain('Camille Laurent');

    // An empty instruction is refused.
    expect(app(DossierWork::class)->regenerate($base, ' '))->toStartWith('Donnez une consigne');
});

it('rejects a new version that names an argument the dossier does not have', function () {
    fakeAi([DossierFixtures::answer()]);
    $base = app(ResponseDossierWriter::class)->prepare($this->offer)->letterVersions()->first();
    $wrong = DossierFixtures::regeneration(['highlighted_arguments' => ['A9']]);
    fakeAi([$wrong, $wrong]);

    app(DossierWork::class)->regenerate($base, 'Plus court');

    expect($this->offer->refresh()->dossier_status)->toBe(DossierStatus::Failed)
        ->and($this->offer->dossier_error)->toContain('l\'argument « A9 » n\'existe pas (A1, A2, A3, A4)')
        ->and(LetterVersion::count())->toBe(3);
});

it('builds the profile for the letters with its own sections only when asked', function () {
    $analysis = ProfileDigest::build();
    $letters = ProfileDigest::build(forLetters: true);

    expect($analysis->text)->not->toContain('[P1]')->not->toContain('[W1]')->not->toContain('[K1]')
        ->and($letters->text)->toStartWith('# Profil maître')
        ->and($letters->has('W1'))->toBeTrue()
        ->and($letters->lines['W2'])->toBe('Adresse au lecteur : vouvoiement')
        ->and($letters->lines['K3'])->toContain('Version de CV « ats » : CV ATS')
        ->and($letters->text)->not->toContain('Camille Laurent')
        // Analysis lines keep their numbers.
        ->and($letters->lines['S2'])->toBe($analysis->lines['S2'])
        ->and(CvVersion::count())->toBe(3);
});
