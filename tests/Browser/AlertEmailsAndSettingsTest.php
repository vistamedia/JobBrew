<?php

use App\Models\AlertEmail;
use App\Models\ProfileRevision;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * Alert e-mails (read only), settings, and the filter parameters of the
 * master profile, in a real browser, on the fictional demonstration.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille']));
});

it('lists the alert e-mails with how they were read', function () {
    visit('/e-mails-d-alerte')
        ->assertSee('Camille : 2 nouvelles offres pour « Joomla »')
        ->assertSee('Lu par l\'analyseur LinkedIn')
        ->assertSee('Lu par l\'analyseur Free-Work')
        ->assertSee('En attente du repli IA')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('shows an alert e-mail as text, with the offers taken from it', function () {
    $email = AlertEmail::firstWhere('message_id', 'demo-gmail-0001');

    visit("/e-mails-d-alerte/{$email->id}")
        ->assertSee('Offres extraites (2)')
        ->assertSee('Développeuse / Développeur Joomla')
        ->assertSee('View job: https://alertes.example.com/linkedin/demo-li-57')
        ->assertSee('Code HTML de l\'e-mail')
        ->assertNoJavaScriptErrors();
});

it('changes the repost and recycled offer thresholds', function () {
    visit('/parametres')
        ->assertSee('Republications et offres recyclées')
        ->assertValue('input[id$="repost_similarity_threshold"]', '90')
        ->assertValue('input[id$="recycled_offer_days"]', '60')
        ->fill('input[id$="repost_similarity_threshold"]', '85')
        ->fill('input[id$="recycled_offer_reposts"]', '4')
        ->press('Enregistrer')
        ->assertSee('Paramètres enregistrés')
        ->assertNoJavaScriptErrors();

    expect(Setting::integer(Setting::REPOST_SIMILARITY, 0))->toBe(85)
        ->and(Setting::integer(Setting::RECYCLED_REPOSTS, 0))->toBe(4)
        ->and(Setting::integer(Setting::RECYCLED_DAYS, 0))->toBe(60);
});

it('shows the keywords of each exclusion filter and the places of the profile', function () {
    visit('/criteres-et-textes')
        ->click('Filtres et verdicts')
        ->assertSee('Mots-clés')
        ->assertSee('devops')
        ->assertSee('Sauf si l\'intitulé contient')
        ->click('Critères')
        ->assertSee('Département')
        ->assertSee('Le filtre de lieu accepte une ville et son rayon')
        ->press('Enregistrer')
        ->assertSee('Aucun changement')
        ->assertNoJavaScriptErrors();

    expect(ProfileRevision::count())->toBe(0);
});
