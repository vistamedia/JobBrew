<?php

use App\Enums\AiDriver;
use App\Enums\AnalysisStatus;
use App\Models\AiCall;
use App\Models\AlertEmail;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AnalysisFixtures;

/*
 * AI analysis screens (decision 0060), in a real browser, on the fictional
 * demonstration: table of gaps, "Relancer l'analyse", "Analyse en échec",
 * the warning of the offer list, the AI settings and the consumption of the month.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille']));
});

function analysedOffer(string $externalId): Offer
{
    return Offer::where('external_id', $externalId)->sole();
}

it('shows the table of gaps of an analysed offer', function () {
    $offer = analysedOffer('DEMO0002');

    visit("/offres/{$offer->id}")
        ->assertSee('Tableau des écarts')
        ->assertSee('Analysée le')
        ->assertSee('Claude Code (abonnement)')
        ->assertSee('Exigence')
        ->assertSee('Niveau demandé')
        ->assertSee('Niveau du profil')
        ->assertSee('Management d\'une équipe de six développeurs')
        ->assertSee('« Expérience confirmée du management d\'équipe exigée. »')
        ->assertSee('Écart net')
        ->assertSee('Petit écart')
        ->assertSee('Vue.js (S11)')
        ->assertSee('[E1.1] Conception et développement d\'un outil de planification')
        ->assertSee('Poste et technologies')
        ->assertSee('À négocier')
        ->assertSee('Relancer l\'analyse')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('runs the analysis again with the fake client and shows the new verdict', function () {
    $offer = analysedOffer('DEMO0008');
    fakeAi([AnalysisFixtures::answer(['score' => 57, 'verdict' => 'maybe', 'verdict_reason' => 'Nouvelle analyse : salaire à négocier. Le reste est couvert.', 'criteria' => [
        ...AnalysisFixtures::answer()['criteria'],
        'salary' => ['status' => 'negotiable', 'comment' => 'Sous la cible.'],
    ]])]);

    visit("/offres/{$offer->id}")
        ->click('Relancer l\'analyse')
        ->assertSee('Claude analyse de nouveau l\'offre')
        ->press('Relancer')
        ->assertSee('Offre analysée')
        ->assertSee('Nouvelle analyse : salaire à négocier.')
        ->assertNoJavaScriptErrors();

    expect($offer->fresh()->score)->toBe(57)
        ->and(AiCall::where('offer_id', $offer->id)->count())->toBe(2);
});

it('shows a failed analysis in the list, its filter and the offer page', function () {
    $offer = analysedOffer('DEMO0001');
    $offer->update(['verdict' => null, 'verdict_reason' => null, 'score' => null, 'analysis' => null, 'analysis_status' => AnalysisStatus::Failed, 'analysis_error' => 'Deux réponses de Claude ne respectent pas le schéma ou les règles de l\'analyse : verdict : vide.']);

    visit('/offres?filters[verdict][values][0]=failed')
        ->assertSee('Développeur PHP Laravel (H/F)')
        ->assertSee('Analyse en échec')
        ->assertDontSee('Lead développeur PHP (H/F)')
        ->assertNoJavaScriptErrors();

    visit("/offres/{$offer->id}")
        ->assertSee('Analyse en échec')
        ->assertSee('Deux réponses de Claude ne respectent pas le schéma')
        ->assertSee('Relancer l\'analyse')
        ->assertNoJavaScriptErrors();
});

it('warns on the offer list when offers wait and no call can go out', function () {
    analysedOffer('DEMO0001')->update(['verdict' => null, 'analysis_status' => AnalysisStatus::Pending]);

    visit('/offres')
        ->assertSee('1 offre attend l\'analyse. Le pilote « Claude Code » n\'a pas de jeton')
        ->assertNoJavaScriptErrors();
});

it('changes the AI settings and shows the consumption of the month', function () {
    visit('/parametres')
        ->assertSee('Intelligence artificielle')
        ->assertSee('Claude Code (abonnement)')
        ->assertSee('API Anthropic')
        ->assertSee('Appels à Claude ce mois-ci')
        ->assertSee('Abonnement : appels aujourd\'hui')
        ->assertSee('Claude Code (abonnement) : non configuré')
        ->assertValue('input[id$="ai_daily_call_cap"]', '40')
        ->click('API Anthropic')
        ->fill('input[id$="ai_daily_call_cap"]', '25')
        ->fill('input[id$="ai_monthly_budget_eur"]', '12.5')
        ->press('Enregistrer')
        ->assertSee('Paramètres enregistrés')
        ->assertNoJavaScriptErrors();

    expect(Setting::valueOf(Setting::AI_DRIVER))->toBe(AiDriver::AnthropicApi->value)
        ->and(Setting::integer(Setting::AI_DAILY_CAP, 0))->toBe(25)
        ->and((float) Setting::valueOf(Setting::AI_MONTHLY_BUDGET))->toBe(12.5)
        ->and(Setting::valueOf(Setting::AI_MODEL))->toBe('claude-opus-5-5');
});

it('shows the e-mail read by the AI fallback', function () {
    $email = AlertEmail::firstWhere('message_id', 'demo-gmail-0003');

    visit("/e-mails-d-alerte/{$email->id}")
        ->assertSee('Lu par l\'IA (repli)')
        ->assertSee('Offres extraites (1)')
        ->assertSee('Maison Pivoine')
        ->assertNoJavaScriptErrors();
});

it('pastes a text on an offer seen on other sources too', function () {
    $offer = analysedOffer('DEMO0008');

    visit("/offres/{$offer->id}")
        ->click('Coller l\'offre complète')
        ->fill('textarea[id$="content"]', "Sablier Numérique — Développeur web PHP\n\nVersion complète de la page, avec les avantages : tickets restaurant.")
        ->press('Ajouter le texte')
        ->assertSee('Texte ajouté')
        ->assertSee('Versions du texte (2)')
        ->assertSee('Autres apparitions')
        ->assertNoJavaScriptErrors();
});
