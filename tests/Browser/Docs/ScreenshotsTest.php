<?php

use App\Enums\SkillLevel;
use App\Models\AlertEmail;
use App\Models\Offer;
use App\Models\OutgoingNotification;
use App\Models\ProfileRevision;
use App\Models\Run;
use App\Models\SearchQuery;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * Screenshots for the guides and the README, taken on the test database with
 * the fictional demonstration only (decision 0017). Run by "make docs",
 * excluded from "make test". The date is frozen so the images do not change
 * from one day to the next.
 */

function documentationImage(string $name): void
{
    $source = base_path("tests/Browser/Screenshots/{$name}.png");
    $target = base_path("DOCS/src/images/{$name}.png");

    File::ensureDirectoryExists(dirname($target));
    File::copy($source, $target);
}

/**
 * The sticky top bar would cover an element once it is scrolled into view.
 */
function withStaticTopBar(mixed $page): mixed
{
    $page->script("document.querySelector('.fi-topbar-ctn')?.style.setProperty('position', 'static')");

    return $page;
}

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 09:00:00'));
});

it('captures the login page', function () {
    visit('/login')
        ->resize(1280, 800)
        ->assertSee('Connectez-vous à votre compte')
        ->screenshot(fullPage: false, filename: 'connexion');

    documentationImage('connexion');
})->group('docs');

describe('master profile', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::factory()->create(['name' => 'Camille Laurent']));
    });

    it('captures the skills', function () {
        visit('/skills')
            ->resize(1280, 900)
            ->assertSee('Symfony')
            ->screenshot(fullPage: false, filename: 'profil-competences');

        documentationImage('profil-competences');
    });

    it('captures the criteria', function () {
        visit('/criteres-et-textes')
            ->resize(1280, 1100)
            ->click('Critères')
            ->assertSee('Postes visés')
            ->screenshot(fullPage: false, filename: 'profil-criteres');

        documentationImage('profil-criteres');
    });

    it('captures the CV versions', function () {
        visit('/cv-versions')
            ->resize(1280, 600)
            ->assertSee('CV ATS')
            ->screenshot(fullPage: false, filename: 'profil-versions-cv');

        documentationImage('profil-versions-cv');
    });

    it('captures a change in the history', function () {
        Skill::firstWhere('name', 'Docker')->update(['level' => SkillLevel::Advanced, 'proof' => 'Environnements de développement et de recette en Docker Compose.']);

        visit('/historique-du-profil/'.ProfileRevision::sole()->id)
            ->resize(1280, 800)
            ->assertSee('Avant et après')
            ->screenshot(fullPage: false, filename: 'profil-historique');

        documentationImage('profil-historique');
    });
})->group('docs');

describe('offers', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::factory()->create(['name' => 'Camille Laurent']));
    });

    it('captures the offer list', function () {
        visit('/offres')
            ->resize(1440, 900)
            ->assertSee('Ancienne ou recyclée')
            ->screenshot(fullPage: false, filename: 'offres-liste');

        documentationImage('offres-liste');
    });

    it('captures an offer page', function () {
        visit('/offres/'.Offer::firstWhere('external_id', 'DEMO0008')->id)
            ->resize(1280, 2300)
            ->assertSee('Apparitions')
            ->screenshot(fullPage: false, filename: 'offre-fiche');

        documentationImage('offre-fiche');
    });

    it('captures the table of gaps of an analysed offer', function () {
        visit('/offres/'.Offer::firstWhere('external_id', 'DEMO0002')->id)
            ->resize(1280, 1250)
            ->assertSee('Tableau des écarts')
            ->assertSee('Écart net')
            ->screenshot(fullPage: false, filename: 'offre-ecarts');

        documentationImage('offre-ecarts');
    });

    it('captures the pasting of a full text', function () {
        visit('/offres/'.Offer::firstWhere('external_id', 'demo-li-57')->id)
            ->resize(1280, 900)
            ->click('Coller l\'offre complète')
            ->assertSee('copiez tout le texte de l\'offre')
            ->fill('textarea[id$="content"]', "Ocrelune — Développeuse / Développeur Joomla\n\nMissions : faire évoluer les sites Joomla de nos clients associatifs, du recueil des besoins à la mise en ligne.\nCDI à Grenoble, 42 à 48 k€, deux jours de télétravail par semaine.")
            ->screenshot(fullPage: false, filename: 'offre-coller');

        documentationImage('offre-coller');
    });

    it('captures the manual entry form', function () {
        visit('/offres/saisir')
            ->resize(1280, 900)
            ->assertSee('Saisir une offre')
            ->screenshot(fullPage: false, filename: 'offre-saisie');

        documentationImage('offre-saisie');
    });

    it('captures the alert e-mails', function () {
        visit('/e-mails-d-alerte')
            ->resize(1280, 600)
            ->assertSee('Lu par l\'IA (repli)')
            ->screenshot(fullPage: false, filename: 'e-mails-alerte');

        documentationImage('e-mails-alerte');
    });

    it('captures an alert e-mail', function () {
        visit('/e-mails-d-alerte/'.AlertEmail::firstWhere('message_id', 'demo-gmail-0001')->id)
            ->resize(1280, 1000)
            ->assertSee('Offres extraites')
            ->screenshot(fullPage: false, filename: 'e-mail-alerte');

        documentationImage('e-mail-alerte');
    });

    it('captures the filter parameters of the profile', function () {
        visit('/criteres-et-textes')
            ->resize(1280, 1000)
            ->click('Filtres et verdicts')
            ->assertSee('Mots-clés')
            ->screenshot(fullPage: false, filename: 'profil-filtres');

        documentationImage('profil-filtres');
    });

    it('captures the settings', function () {
        visit('/parametres')
            ->resize(1280, 2750)
            ->assertSee('Plage silencieuse : début')
            ->assertSee('Intelligence artificielle')
            ->assertSee('Appels à Claude ce mois-ci')
            ->assertSee('Republications et offres recyclées')
            ->assertSee('07:30')
            ->screenshot(fullPage: false, filename: 'parametres');

        documentationImage('parametres');
    });
})->group('docs');

describe('runs', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::factory()->create(['name' => 'Camille Laurent']));
    });

    it('captures the run log', function () {
        visit('/passages')
            ->resize(1440, 700)
            ->assertSee('Rattrapage')
            ->screenshot(fullPage: false, filename: 'passages-liste');

        documentationImage('passages-liste');
    });

    it('captures a run page', function () {
        visit('/passages/'.Run::where('n8n_execution_id', '125')->sole()->id)
            ->resize(1280, 1700)
            ->assertSee('Offres vues par le robot')
            ->screenshot(fullPage: false, filename: 'passage-fiche');

        documentationImage('passage-fiche');
    });

    it('captures a run with an error', function () {
        visit('/passages/'.Run::where('n8n_execution_id', '121')->sole()->id)
            ->resize(1280, 1100)
            ->assertSee('Erreurs (1)')
            ->screenshot(fullPage: false, filename: 'passage-erreur');

        documentationImage('passage-erreur');
    });

    it('captures the dashboard', function () {
        visit('/')
            ->resize(1280, 1180)
            ->assertSee('Dernier passage')
            ->assertSee('Relances dues')
            ->screenshot(fullPage: false, filename: 'tableau-de-bord');

        documentationImage('tableau-de-bord');
    });

    it('captures the notification log', function () {
        visit('/notifications')
            ->resize(1440, 650)
            ->assertSee('Relances du jour : 1 candidature')
            ->assertSee('Envoyée en partie')
            ->screenshot(fullPage: false, filename: 'notifications-liste');

        documentationImage('notifications-liste');
    });

    it('captures a run summary', function () {
        visit('/notifications/'.OutgoingNotification::where('kind', 'run_summary')->sole()->id)
            ->resize(1280, 1500)
            ->assertSee('Réponse de chaque canal')
            ->screenshot(fullPage: false, filename: 'notification-resume');

        documentationImage('notification-resume');
    });

    it('captures a France Travail search', function () {
        visit('/recherches-france-travail/'.SearchQuery::where('location_code', '69123')->sole()->id.'/edit')
            ->resize(1280, 1000)
            ->assertSee('Ce que le robot demande au site')
            ->screenshot(fullPage: false, filename: 'recherche-france-travail');

        documentationImage('recherche-france-travail');
    });
})->group('docs');

describe('response dossier and applications', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::factory()->create(['name' => 'Camille Laurent']));
        $this->taranis = Offer::firstWhere('external_id', 'DEMO0002');
    });

    it('captures the dossier tab', function () {
        visit("/offres/{$this->taranis->id}?onglet=dossier")
            ->resize(1280, 1500)
            ->assertSee('Lecture de l\'offre')
            ->screenshot(fullPage: false, filename: 'dossier-onglet');

        documentationImage('dossier-onglet');
    });

    it('captures the weaknesses', function () {
        $page = visit("/offres/{$this->taranis->id}?onglet=dossier")
            ->resize(1280, 900)
            ->assertSee('À vérifier : pouvez-vous tenir le poste sur ce point ?');
        withStaticTopBar($page)->screenshotElement('#dossier-section-weaknesses', 'dossier-points-faibles');

        documentationImage('dossier-points-faibles');
    });

    it('captures the letter versions side by side', function () {
        $page = visit("/offres/{$this->taranis->id}?onglet=dossier")
            ->resize(1440, 900)
            ->assertSee('Terme interdit du profil');
        withStaticTopBar($page)->screenshotElement('#dossier-section-letters', 'dossier-versions');

        documentationImage('dossier-versions');
    });

    it('captures the first letter versions for the README', function () {
        $page = visit("/offres/{$this->taranis->id}?onglet=dossier")
            ->resize(1440, 1000)
            ->assertSee('Terme interdit du profil');
        // The section title just under the sticky top bar: the screen as it is seen once scrolled.
        $page->script("window.scrollTo(0, document.querySelector('#dossier-section-letters').getBoundingClientRect().top + window.scrollY - 80)");
        $page->screenshot(fullPage: false, filename: 'readme-dossier');

        documentationImage('readme-dossier');
    });

    it('captures the regeneration of a version', function () {
        visit("/offres/{$this->taranis->id}?onglet=dossier")
            ->resize(1280, 900)
            ->click('#regenerate-letter-2')
            ->fill('input[id$="instruction"]', 'Insiste sur la relation client')
            ->assertSee('Nouvelle version avec une consigne')
            ->screenshot(fullPage: false, filename: 'dossier-regenerer');

        documentationImage('dossier-regenerer');
    });

    it('captures the sending of an application', function () {
        visit("/offres/{$this->taranis->id}?onglet=dossier")
            ->resize(1280, 900)
            ->click('Marquer envoyée')
            ->assertSee('JobBrew n\'envoie rien')
            ->screenshot(fullPage: false, filename: 'candidature-envoyee');

        documentationImage('candidature-envoyee');
    });

    it('captures the list of applications', function () {
        visit('/candidatures')
            ->resize(1440, 700)
            ->assertSee('Relance due')
            ->screenshot(fullPage: false, filename: 'candidatures-liste');

        documentationImage('candidatures-liste');
    });

    it('captures the Kanban board', function () {
        visit('/candidatures/tableau')
            ->resize(1920, 760)
            ->assertSee('Abandonnée')
            ->screenshot(fullPage: false, filename: 'candidatures-kanban');

        documentationImage('candidatures-kanban');
    });

    it('captures the export of the démarches', function () {
        visit('/candidatures')
            ->resize(1280, 800)
            ->click('Exporter les démarches')
            ->assertSee('une ligne par démarche faite')
            ->screenshot(fullPage: false, filename: 'candidatures-export');

        documentationImage('candidatures-export');
    });
})->group('docs');
