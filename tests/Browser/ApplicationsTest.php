<?php

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * "Candidatures" (decisions 0069 to 0071), in a real browser, on the
 * fictional demonstration: the list and its filters, status changes, the
 * Kanban board, the export of the démarches, the dashboard.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille']));
});

function applicationOf(string $title): Application
{
    return Application::query()->whereHas('offer', fn ($query) => $query->where('title', $title))->sole();
}

it('lists the applications with their dates and the follow-ups due', function () {
    visit('/candidatures')
        ->assertSee('Candidatures')
        ->assertSee('JobBrew n\'envoie rien')
        ->assertSee('Chef de projet technique web')
        ->assertSee('Glycine Conseil')
        ->assertSee('Relance due')
        ->assertSee('Conduite technique d\'une équipe, sans surjouer le management')
        ->assertSee('Refus')
        ->assertSee('Tableau Kanban')
        ->assertSee('Exporter les démarches')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    visit('/candidatures?filters[follow_up_due][isActive]=1')
        ->assertSee('Chef de projet technique web')
        ->assertDontSee('Lead développeur PHP (H/F)')
        ->assertNoJavaScriptErrors();

    visit('/candidatures?filters[status][values][0]=rejected')
        ->assertSee('Développeur web PHP (H/F)')
        ->assertDontSee('Chef de projet technique web')
        ->assertNoJavaScriptErrors();
});

it('puts the applications right under the dashboard, with the follow-ups due', function () {
    visit('/')
        ->assertSee('Candidatures')
        ->assertSee('Nouvelles offres depuis hier')
        ->assertSee('Relances dues')
        ->assertSee('relance prévue le')
        ->assertSee('Chef de projet technique web')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('changes the status of an application from the list, with its date and a note', function () {
    $application = applicationOf('Chef de projet technique web');

    visit('/candidatures')
        ->click('tr:has-text("Chef de projet technique web") button:has-text("Changer de statut")')
        ->assertSee('Changer le statut de la candidature')
        ->select('select[id$="status"]', ApplicationStatus::FollowedUp->value)
        ->fill('textarea[id$="note"]', 'Relance par téléphone')
        ->click('.fi-modal-footer-actions button:has-text("Enregistrer")')
        ->assertSee('Candidature « Relancée »')
        ->assertNoJavaScriptErrors();

    expect($application->refresh()->status)->toBe(ApplicationStatus::FollowedUp)
        ->and(ApplicationEvent::query()->latest('id')->first()->note)->toBe('Relance par téléphone');

    visit('/candidatures')->assertDontSee('Relance due');
});

it('marks an application sent from the list', function () {
    $application = applicationOf('Développeur PHP Laravel (H/F)');

    visit('/candidatures')
        ->click('tr:has-text("Développeur PHP Laravel (H/F)") button:has-text("Marquer envoyée")')
        ->assertSee('JobBrew n\'envoie rien')
        ->click('.fi-modal-footer-actions button:has-text("Enregistrer l\'envoi")')
        ->assertSee('Candidature envoyée le '.now()->format('d/m/Y'))
        ->assertNoJavaScriptErrors();

    expect($application->refresh()->status)->toBe(ApplicationStatus::Sent)
        ->and($application->follow_up_at->toDateString())->toBe(now()->addDays(10)->toDateString());
});

it('moves the cards of the Kanban board from one column to another', function () {
    $verdanix = applicationOf('Développeur PHP Laravel (H/F)');
    $glycine = applicationOf('Chef de projet technique web');

    $page = visit('/candidatures/tableau')
        ->assertSee('À valider')
        ->assertSee('Abandonnée')
        ->assertSee('Lead développeur PHP (H/F)')
        ->assertSee('Lettre choisie')
        ->assertSee('Relance le')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    // Dragged to "Entretien": recorded at once.
    $page->drag("#card-{$glycine->id}", '#column-interview')
        ->assertSee('Candidature « Entretien »')
        ->assertNoJavaScriptErrors();

    expect($glycine->refresh()->status)->toBe(ApplicationStatus::Interview);

    // Dragged to "Envoyée": the dates of the sending first.
    $page->drag("#card-{$verdanix->id}", '#column-sent')
        ->assertSee('Marquer la candidature envoyée')
        ->click('.fi-modal-footer-actions button:has-text("Enregistrer l\'envoi")')
        ->assertSee('Candidature envoyée le')
        ->assertNoJavaScriptErrors();

    expect($verdanix->refresh()->status)->toBe(ApplicationStatus::Sent);

    // The menu of a card does the same, without dragging.
    $page->select("#move-{$verdanix->id}", ApplicationStatus::Abandoned->value)
        ->assertSee('Candidature « Abandonnée »')
        ->assertNoJavaScriptErrors();

    expect($verdanix->refresh()->status)->toBe(ApplicationStatus::Abandoned);
});

it('opens the export of the démarches', function () {
    visit('/candidatures')
        ->click('Exporter les démarches')
        ->assertSee('une ligne par démarche faite')
        ->assertSee('Du')
        ->assertSee('Au')
        ->click('.fi-modal-footer-actions button:has-text("Télécharger")')
        ->assertNoJavaScriptErrors();
});

it('opens the dossier of the offer from a card', function () {
    $offer = Offer::where('external_id', 'DEMO0002')->sole();
    $application = Application::where('offer_id', $offer->id)->sole();

    visit('/candidatures/tableau')
        ->click("#card-{$application->id} a")
        ->assertPathIs("/offres/{$offer->id}")
        ->assertSee('Lecture de l\'offre')
        ->assertNoJavaScriptErrors();
});
