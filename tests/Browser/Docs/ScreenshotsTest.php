<?php

use App\Enums\SkillLevel;
use App\Models\ProfileRevision;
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
