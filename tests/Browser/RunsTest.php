<?php

use App\Models\Run;
use App\Models\SearchQuery;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * Runs (decisions 0046 to 0052): the log, a run page, "Lancer un passage" and
 * "Relancer" with a fake n8n webhook, the dashboard, the run times, the
 * France Travail searches. Fictional demonstration.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille']));
    config(['jobbrew.n8n.webhook_secret' => 'secret-de-test']);
});

it('lists the runs with their status, new offers per source and errors', function () {
    visit('/passages')
        ->assertSee('Passages')
        ->assertSee('Prochain passage planifié')
        ->assertSee('Rattrapage')
        ->assertSee('Partiel')
        ->assertSee('Échec')
        ->assertSee('2 nouvelles sur 4')
        ->assertSee('3 nouvelles sur 3')
        ->assertSee('Lancer un passage')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('shows a run: counters per source, robot, e-mails, errors and the offers seen by the robot', function () {
    $partial = Run::where('n8n_execution_id', '121')->sole();
    $scheduled = Run::where('n8n_execution_id', '125')->sole();

    visit("/passages/{$partial->id}")
        ->assertSee("Passage n° {$partial->id}")
        ->assertSee('Offres par source')
        ->assertSee('Hors recherche')
        ->assertSee('Pages de résultats lues')
        ->assertSee('Erreurs (1)')
        ->assertSee('Libellés Gmail illisibles')
        ->assertSee('Relancer')
        ->assertNoJavaScriptErrors();

    visit("/passages/{$scheduled->id}")
        ->assertSee('Offres vues par le robot')
        ->assertSee('Développeur web PHP (H/F)')
        ->assertSee('Lue : mot-clé')
        ->assertSee('Ignorée : filtre')
        ->assertSee('Lue : offre d\'alerte')
        ->assertNoJavaScriptErrors();
});

it('starts a run through the n8n webhook', function () {
    Http::fake(['*/webhook/run-now' => Http::response(['run' => true, 'run_id' => 99, 'reason' => 'Recherche depuis le passage réussi.'])]);

    visit('/passages')
        ->click('Lancer un passage')
        ->assertSee('Passage n° 99 lancé')
        ->assertNoJavaScriptErrors();

    Http::assertSent(fn (Request $request): bool => $request['trigger'] === 'manual' && $request->header('X-JobBrew-Secret') === ['secret-de-test']);
});

it('explains why n8n did not start a run', function () {
    Http::fake(['*/webhook/run-now' => Http::response(['code' => 404, 'message' => 'The requested webhook "POST run-now" is not registered.'], 404)]);

    visit('/passages')
        ->click('Lancer un passage')
        ->assertSee('Passage non lancé')
        ->assertSee('le workflow « JobBrew — Passage » n\'est pas actif')
        ->assertNoJavaScriptErrors();
});

it('retries a partial run', function () {
    Http::fake(['*/webhook/run-now' => Http::response(['run' => true, 'run_id' => 100, 'reason' => ''])]);
    $partial = Run::where('n8n_execution_id', '121')->sole();

    visit("/passages/{$partial->id}")
        ->click('Relancer')
        ->assertSee('Passage n° 100 lancé')
        ->assertNoJavaScriptErrors();

    Http::assertSent(fn (Request $request): bool => $request['retry_of'] === $partial->id);
});

it('shows the last run and the button on the dashboard', function () {
    $last = Run::where('n8n_execution_id', '125')->sole();

    visit('/')
        ->assertSee('Dernier passage')
        ->assertSee("Passage n° {$last->id}")
        ->assertSee('Réussi')
        ->assertSee('Prochain passage planifié')
        ->assertSee('Lancer un passage')
        ->assertNoJavaScriptErrors();
});

it('changes the run times and days', function () {
    visit('/parametres')
        ->assertSee('Passages')
        ->assertSee('07:30')
        ->assertSee('19:30')
        ->click('Dimanche')
        ->fill('input[id$="run_times"]', '21:00')
        ->keys('input[id$="run_times"]', 'Enter')
        ->press('Enregistrer')
        ->assertSee('Paramètres enregistrés')
        ->assertNoJavaScriptErrors();

    expect(Setting::runTimes())->toBe(['07:30', '10:30', '13:30', '16:30', '19:30', '21:00'])
        ->and(Setting::runDays())->toBe([1, 2, 3, 4, 5, 6, 7]);
});

it('lists and changes a France Travail search', function () {
    $lyon = SearchQuery::where('location_code', '69123')->sole();

    visit('/recherches-france-travail')
        ->assertSee('Lyon et 20 km, CDI et CDD')
        ->assertSee('Informatique / Télécommunication (M18)')
        ->assertNoJavaScriptErrors();

    visit("/recherches-france-travail/{$lyon->id}/edit")
        ->assertSee('Ce que le robot demande au site')
        ->assertValue('input[id$="location_code"]', '69123')
        ->fill('input[id$="radius_km"]', '15')
        ->press('Sauvegarder les modifications')
        ->assertPathIs('/recherches-france-travail')
        ->assertSee('Lyon et 15 km, CDI et CDD')
        ->assertNoJavaScriptErrors();

    expect($lyon->refresh()->radius_km)->toBe(15);
});
