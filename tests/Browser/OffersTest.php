<?php

use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\SightingKind;
use App\Enums\SourceType;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * Offer screens, in a real browser, on the fictional demonstration:
 * list and filters, offer page, "Coller l'offre complète", manual entry, discard.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille']));
});

function demoOffer(string $externalId): Offer
{
    return Offer::where('external_id', $externalId)->sole();
}

it('lists the offers with their verdict, sources and signals', function () {
    visit('/offres')
        ->assertSee('Veille')
        ->assertSee('E-mails d\'alerte')
        ->assertSee('Développeur PHP Laravel (H/F)')
        ->assertSee('Verdanix')
        ->assertSee('Oui')
        ->assertSee('À compléter')
        ->assertSee('Alertes LinkedIn')
        ->assertSee('Ancienne ou recyclée')
        ->assertSee('45 – 52 k€')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('filters the offers by verdict and keeps the recycled ones apart', function () {
    visit('/offres?filters[verdict][values][0]=no')
        ->assertSee('Ingénieur DevOps (H/F)')
        ->assertSee('Développeur Java Spring (H/F)')
        ->assertDontSee('Développeur PHP Laravel (H/F)')
        ->assertNoJavaScriptErrors();

    visit('/offres?filters[recycled][isActive]=1')
        ->assertSee('Développeur web PHP (H/F)')
        ->assertDontSee('Ingénieur DevOps (H/F)')
        ->assertNoJavaScriptErrors();
});

it('shows the full text, its versions, the sightings and the original response', function () {
    $offer = demoOffer('DEMO0001');

    visit("/offres/{$offer->id}")
        ->assertSee('Développeur PHP Laravel (H/F)')
        ->assertSee('Toutes les exigences sont couvertes')
        ->assertSee('Verdanix édite un logiciel de gestion')
        ->assertSee('Versions du texte (1)')
        ->assertSee('Apparitions')
        ->assertSee('Doublon')
        ->assertSee('Alertes LinkedIn')
        ->assertSee('Réponse d\'origine de France Travail')
        ->assertSee('Coller l\'offre complète')
        ->assertNoJavaScriptErrors();
});

it('shows the reposts of a recycled offer', function () {
    visit('/offres/'.demoOffer('DEMO0008')->id)
        ->assertSee('Ancienne ou recyclée')
        ->assertSee('Republication')
        ->assertSee('DEMO0008B')
        ->assertNoJavaScriptErrors();
});

it('completes an alert excerpt with the pasted full text', function () {
    $offer = demoOffer('demo-li-57');
    $text = "Ocrelune — Développeuse / Développeur Joomla\n\n  Missions : faire évoluer les sites Joomla de nos clients associatifs.\nCDI à Grenoble, 42 à 48 k€.";

    visit("/offres/{$offer->id}")
        ->assertSee('Extrait de l\'alerte seulement')
        ->assertSee('E-mail d\'origine')
        ->click('Coller l\'offre complète')
        ->assertSee('copiez tout le texte de l\'offre')
        ->fill('textarea[id$="content"]', $text)
        ->press('Ajouter le texte')
        ->assertSee('Texte ajouté')
        ->assertSee('Missions : faire évoluer les sites Joomla')
        ->assertSee('Versions du texte (1)')
        ->assertNoJavaScriptErrors();

    $offer->refresh();

    expect($offer->completeness)->toBe(OfferCompleteness::Full)
        ->and($offer->verdict)->toBeNull()
        ->and($offer->texts()->sole())->source->toBe(OfferTextSource::Paste)->content->toBe($text);
});

it('enters an offer by hand', function () {
    visit('/offres/saisir')
        ->assertSee('Saisir une offre')
        ->fill('input[id$="url"]', 'https://www.example.com/emplois/42?utm_source=newsletter')
        ->fill('input[id$="title"]', 'Développeuse PHP (H/F)')
        ->fill('input[id$="company"]', 'Atelier Brume')
        ->fill('input[id$="location"]', 'Villeurbanne')
        ->fill('textarea[id$="text"]', 'Atelier Brume recrute une développeuse PHP en CDI à Villeurbanne.')
        ->press('button[wire\\:target="create"]')
        ->assertSee('Offre enregistrée')
        ->assertSee('Atelier Brume recrute une développeuse PHP')
        ->assertNoJavaScriptErrors();

    expect(Offer::where('title', 'Développeuse PHP (H/F)')->sole())
        ->source->type->toBe(SourceType::Manual)
        ->canonical_url->toBe('https://www.example.com/emplois/42')
        ->completeness->toBe(OfferCompleteness::Full);
});

it('adds a hand-entered offer already known to the existing one', function () {
    $offer = demoOffer('DEMO0002');

    visit('/offres/saisir')
        ->fill('input[id$="url"]', $offer->url)
        ->fill('input[id$="title"]', 'Lead développeur PHP')
        ->fill('textarea[id$="text"]', 'Texte collé depuis le site de l\'entreprise, plus complet que celui de France Travail. '.$offer->description)
        ->press('button[wire\\:target="create"]')
        ->assertSee('Offre déjà connue')
        ->assertPathIs("/offres/{$offer->id}")
        ->assertNoJavaScriptErrors();

    expect(Offer::count())->toBe(8)
        ->and($offer->texts()->count())->toBe(2)
        ->and($offer->sightings()->sole()->kind)->toBe(SightingKind::Duplicate);
});

it('discards an offer without deleting it, then restores it', function () {
    $offer = demoOffer('DEMO0005');

    visit("/offres/{$offer->id}")
        ->click('Écarter')
        ->assertSee('Écarter cette offre ?')
        ->click('.fi-modal-footer-actions button:has-text("Écarter")')
        ->assertSee('Offre écartée')
        ->assertNoJavaScriptErrors();

    expect($offer->fresh()->archived_at)->not->toBeNull();

    visit('/offres')
        ->assertDontSee('Ingénieur DevOps (H/F)')
        ->assertSee('Développeur PHP Laravel (H/F)');

    visit('/offres?filters[archived][value]=1')
        ->assertSee('Ingénieur DevOps (H/F)')
        ->assertSee('Écartée');

    visit("/offres/{$offer->id}")
        ->click('Restaurer')
        ->assertSee('Offre restaurée')
        ->assertNoJavaScriptErrors();

    expect($offer->fresh()->archived_at)->toBeNull();
});
