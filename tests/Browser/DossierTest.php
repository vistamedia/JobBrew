<?php

use App\Enums\ApplicationStatus;
use App\Enums\DossierStatus;
use App\Models\Application;
use App\Models\LetterVersion;
use App\Models\Offer;
use App\Models\ResponseDossier;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DossierFixtures;

/*
 * "Dossier de réponse" tab of the offer page (decisions 0066 to 0068 and
 * 0071), in a real browser, on the fictional demonstration and the fake AI
 * client: read the dossier, prepare one, choose, edit, copy and regenerate a
 * version, validate and mark the application sent. JobBrew sends nothing.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille']));
});

function dossierOffer(string $externalId): Offer
{
    return Offer::where('external_id', $externalId)->sole();
}

/**
 * The answer of the demonstration dossier (database/data/demo-dossiers.json), valid for the offer of Taranis Data.
 *
 * @return array<string, mixed>
 */
function taranisDossierAnswer(): array
{
    return json_decode(File::get(database_path('data/demo-dossiers.json')), true)[0]['answer'];
}

it('shows the dossier of the demonstration in its tab', function () {
    $offer = dossierOffer('DEMO0002');

    visit("/offres/{$offer->id}?onglet=dossier")
        // Application.
        ->assertSee('Candidature')
        ->assertSee('Version 2 · Conduite technique d\'une équipe, sans surjouer le management')
        ->assertSee('Valider')
        ->assertSee('Marquer envoyée')
        // Head of the dossier.
        ->assertSee('Préparé le')
        ->assertSee('prompt response-dossier-1')
        ->assertSee('5 arguments · 4 points faibles · 4 versions de lettre, dont 1 régénérée')
        // Reading, arguments, weaknesses.
        ->assertSee('Lecture de l\'offre')
        ->assertSee('Sous-entendue')
        ->assertSee('Responsable technique')
        ->assertSee('Six applications Laravel menées en production')
        ->assertSee('[E1.1] Conception et développement d\'un outil de planification utilisé par 300 personnes.')
        ->assertSee('Forte')
        ->assertSee('À vérifier : pouvez-vous tenir le poste sur ce point ?')
        ->assertSee('Ne pas l\'aborder')
        // Letter versions side by side.
        ->assertSee('Version 4')
        ->assertSee('Recommandée')
        ->assertSee('Choisie')
        ->assertSee('Régénérée depuis la version 2')
        ->assertSee('consigne « Insiste sur les revues de code »')
        ->assertSee('Terme interdit du profil : « passionnée ».')
        ->assertSee('Corrigez d\'abord')
        ->assertSee('Avantages')
        ->assertSee('Inconvénients')
        ->assertSee('mots, signature comprise')
        // Recommendation.
        ->assertSee('Lettre conseillée')
        ->assertSee('CV développeuse')
        ->assertSee('Télécharger le CV recommandé')
        ->assertPresent('#copy-letter-1')
        ->assertPresent('#choose-letter-1')
        ->assertMissing('#choose-letter-4')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('prepares a dossier with the fake client', function () {
    $offer = dossierOffer('DEMO0001');
    $fake = fakeAi([[
        ...DossierFixtures::answer(),
        'letters' => array_map(fn (array $letter): array => [...$letter, 'offer_quote' => ''], DossierFixtures::answer()['letters']),
    ]]);

    visit("/offres/{$offer->id}")
        ->assertSee('Dossier de réponse')
        ->click('Préparer le dossier')
        ->assertSee('Compter une à deux minutes')
        ->click('.fi-modal-footer-actions button:has-text("Préparer")')
        ->assertSee('Dossier de réponse prêt')
        ->assertSee('Expertise Laravel et Filament')
        ->assertSee('Qualité et tests automatisés')
        ->assertSee('Relation avec les utilisateurs')
        ->assertSee('Préparer un nouveau dossier')
        ->assertNoJavaScriptErrors();

    expect($fake->requests)->toHaveCount(1)
        ->and(ResponseDossier::query()->where('offer_id', $offer->id)->count())->toBe(1);
});

it('says why no dossier can be asked for', function () {
    $offer = dossierOffer('DEMO0001');

    visit("/offres/{$offer->id}?onglet=dossier")
        ->assertSee('Aucun dossier de réponse pour cette offre.')
        ->click('#prepare-dossier')
        ->click('.fi-modal-footer-actions button:has-text("Préparer")')
        ->assertSee('Dossier non demandé')
        ->assertSee('le pilote « Claude Code » n\'a pas de jeton')
        ->assertNoJavaScriptErrors();

    visit('/offres/'.Offer::where('title', 'Ingénieur DevOps (H/F)')->value('id').'?onglet=dossier')
        ->assertSee('Le dossier de réponse se prépare pour une offre « Oui » ou « Peut-être »')
        ->assertDontSee('Préparer le dossier')
        ->assertNoJavaScriptErrors();
});

it('chooses, edits and copies a version', function () {
    $offer = dossierOffer('DEMO0002');
    $first = LetterVersion::query()->orderBy('id')->first();

    $page = visit("/offres/{$offer->id}?onglet=dossier")
        ->click('#choose-letter-1')
        ->assertSee('Version choisie')
        ->assertSee('Version 1 · Architecture Laravel et qualité des livraisons')
        ->assertNoJavaScriptErrors();

    expect(Application::where('offer_id', $offer->id)->sole()->letter_version_id)->toBe($first->id);

    // An edit with a forbidden term: the warning, and no copy before the correction.
    $page->click('#edit-letter-1')
        ->assertSee('Le texte de Claude reste gardé')
        ->fill('textarea[id$="text"]', "Madame, Monsieur,\n\nJe suis la rockstar de Laravel.\n\nCamille Laurent")
        ->click('.fi-modal-footer-actions button:has-text("Enregistrer")')
        ->assertSee('Lettre enregistrée, avec un terme interdit')
        ->assertSee('Terme interdit du profil : « rockstar ».')
        ->assertSee('Modifiée')
        ->assertSee('10 mots, signature comprise : hors des 150 à 200 mots du profil')
        ->assertMissing('#choose-letter-1');

    // Corrected: copied into the application, and copied to the clipboard.
    $page->click('#edit-letter-1')
        ->fill('textarea[id$="text"]', "Madame, Monsieur,\n\nJe connais bien Laravel.\n\nCamille Laurent")
        ->click('.fi-modal-footer-actions button:has-text("Enregistrer")')
        ->assertSee('Lettre modifiée')
        ->click('#copy-letter-1')
        ->assertSee('Lettre copiée')
        ->assertNoJavaScriptErrors();

    expect($first->refresh()->edited_body)->toBe("Madame, Monsieur,\n\nJe connais bien Laravel.\n\nCamille Laurent")
        ->and($first->body)->toEndWith("Bien cordialement,\n\nCamille Laurent")
        ->and(Application::where('offer_id', $offer->id)->sole()->cover_letter)->toBe($first->edited_body);
});

it('regenerates a version with an instruction', function () {
    $offer = dossierOffer('DEMO0002');
    $fake = fakeAi([DossierFixtures::regeneration(['angle' => 'Conduite technique, en plus court', 'offer_quote' => 'piloter l\'architecture de notre plateforme Laravel'])]);

    visit("/offres/{$offer->id}?onglet=dossier")
        ->click('#regenerate-letter-2')
        ->assertSee('Claude réécrit cette lettre')
        ->fill('input[id$="instruction"]', 'Plus court')
        ->click('.fi-modal-footer-actions button:has-text("Régénérer")')
        ->assertSee('Nouvelle version ajoutée')
        ->assertSee('Version 5')
        ->assertSee('Conduite technique, en plus court')
        ->assertSee('consigne « Plus court »')
        ->assertNoJavaScriptErrors();

    expect($fake->requests[0]->prompt)->toContain("## Consigne\n\nPlus court")
        ->and(LetterVersion::query()->latest('id')->first()->instruction)->toBe('Plus court');
});

it('validates the application, then marks it sent with its follow-up date', function () {
    $offer = dossierOffer('DEMO0002');

    $page = visit("/offres/{$offer->id}?onglet=dossier")
        ->click('Valider')
        ->assertSee('La lettre choisie est copiée dans la candidature.')
        ->click('.fi-modal-footer-actions button:has-text("Valider")')
        ->assertSee('Candidature validée')
        ->assertSee('Validée')
        ->assertNoJavaScriptErrors();

    $application = Application::where('offer_id', $offer->id)->sole();
    expect($application->status)->toBe(ApplicationStatus::Validated)
        ->and($application->cvVersion->key)->toBe('developer');

    // Sent a little later than the validation; the follow-up date follows the sending date.
    $sentAt = now()->addDay()->setTime(17, 45);
    $followUp = $sentAt->copy()->addDays(10);

    $page->click('Marquer envoyée')
        ->assertSee('JobBrew n\'envoie rien')
        ->fill('input[id$="sent_at"]', $sentAt->format('Y-m-d\TH:i'))
        ->wait(1)
        ->assertValue('input[id$="follow_up_at"]', $followUp->toDateString())
        ->click('.fi-modal-footer-actions button:has-text("Enregistrer l\'envoi")')
        ->assertSee('Candidature envoyée le '.$sentAt->format('d/m/Y'))
        ->assertSee('Relance prévue le '.$followUp->format('d/m/Y'))
        ->assertNoJavaScriptErrors();

    $application->refresh();
    expect($application->status)->toBe(ApplicationStatus::Sent)
        ->and($application->sent_at->format('Y-m-d H:i'))->toBe($sentAt->format('Y-m-d H:i'))
        ->and($application->follow_up_at->toDateString())->toBe($followUp->toDateString())
        ->and($application->events->pluck('status')->all())->toBe([ApplicationStatus::ToValidate, ApplicationStatus::Validated, ApplicationStatus::Sent]);
});

it('refuses to validate a chosen letter with a forbidden term', function () {
    $offer = dossierOffer('DEMO0002');
    LetterVersion::where('chosen', true)->sole()->update(['edited_body' => 'Madame, Monsieur, je me permets de vous écrire.']);

    visit("/offres/{$offer->id}?onglet=dossier")
        ->click('Valider')
        ->click('.fi-modal-footer-actions button:has-text("Valider")')
        ->assertSee('Validation refusée')
        ->assertSee('« je me permets »')
        ->assertNoJavaScriptErrors();

    expect(Application::where('offer_id', $offer->id)->sole()->status)->toBe(ApplicationStatus::ToValidate);
});

it('keeps every dossier and shows the earlier ones on demand', function () {
    $offer = dossierOffer('DEMO0002');
    fakeAi([taranisDossierAnswer()]);

    visit("/offres/{$offer->id}?onglet=dossier")
        ->click('Préparer un nouveau dossier')
        ->assertSee('Le dossier actuel est gardé.')
        ->click('.fi-modal-footer-actions button:has-text("Préparer")')
        ->assertSee('Dossier de réponse prêt')
        ->assertSee('Dossier affiché')
        ->assertSee('3 versions de lettre')
        ->assertDontSee('Version 4')
        ->select('#dossier-select', (string) ResponseDossier::query()->orderBy('id')->value('id'))
        ->assertSee('4 versions de lettre, dont 1 régénérée')
        ->assertSee('Version 4')
        ->assertNoJavaScriptErrors();

    expect(ResponseDossier::query()->where('offer_id', $offer->id)->count())->toBe(2);
});

it('shows the dossier work in progress, then its failure', function () {
    $offer = dossierOffer('DEMO0001');
    $offer->update(['dossier_status' => DossierStatus::Pending, 'dossier_task' => ['kind' => 'prepare', 'requested_at' => now()->toIso8601String()]]);

    visit("/offres/{$offer->id}?onglet=dossier")
        ->assertSee('Préparation du dossier de réponse en cours depuis')
        ->assertSee('La page se met à jour toute seule.')
        ->assertMissing('#prepare-dossier')
        ->assertNoJavaScriptErrors();

    $offer->update(['dossier_status' => DossierStatus::Failed, 'dossier_error' => 'Deux réponses de Claude ne respectent pas le schéma ou les règles du dossier : arguments : 2 arguments.']);

    visit("/offres/{$offer->id}?onglet=dossier")
        ->assertSee('Préparation du dossier de réponse : échec.')
        ->assertSee('arguments : 2 arguments.')
        ->assertPresent('#prepare-dossier')
        ->assertNoJavaScriptErrors();
});
