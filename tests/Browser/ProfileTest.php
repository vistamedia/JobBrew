<?php

use App\Enums\SkillLevel;
use App\Models\Experience;
use App\Models\ProfileRevision;
use App\Models\ProfileSetting;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * Master profile screens, in a real browser, on the fictional demonstration.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille']));
});

it('groups the master profile screens in the navigation', function () {
    visit('/skills')
        ->assertSee('Profil maître')
        ->assertSee('Compétences')
        ->assertSee('Expériences')
        ->assertSee('Critères et textes')
        ->assertSee('Versions du CV')
        ->assertSee('Historique')
        ->assertNoJavaScriptErrors();
});

it('lists the skills in order with their French level', function () {
    visit('/skills')
        ->assertSee('PHP')
        ->assertSee('Douze ans de développement PHP')
        ->assertSee('Expert')
        ->assertSee('Symfony')
        ->assertSee('Débutant')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('changes a skill and keeps the previous version in the history', function () {
    $skill = Skill::firstWhere('name', 'Vue.js');

    visit("/skills/{$skill->id}/edit")
        ->assertSee('Modifier Vue.js')
        ->select('select[id$="level"]', SkillLevel::Intermediate->value)
        ->fill('textarea[id$="proof"]', 'Deux prototypes internes en Vue 3.')
        ->press('Sauvegarder les modifications')
        ->assertPathIs('/skills')
        ->assertSee('Deux prototypes internes en Vue 3.')
        ->assertNoJavaScriptErrors();

    expect($skill->fresh()->level)->toBe(SkillLevel::Intermediate)
        ->and(ProfileRevision::sole()->old_values)->toBe([
            'level' => 'beginner',
            'proof' => 'Formation en ligne et un prototype interne.',
        ]);
});

it('compares a change and restores the previous version', function () {
    $skill = Skill::firstWhere('name', 'Docker');
    $skill->update(['level' => SkillLevel::Expert]);
    $revision = ProfileRevision::sole();

    visit('/historique-du-profil')
        ->assertSee('Docker')
        ->assertSee('Modification')
        ->assertSee('Niveau')
        ->assertNoJavaScriptErrors();

    visit("/historique-du-profil/{$revision->id}")
        ->assertSee('Avant et après')
        ->assertSee('Intermédiaire')
        ->assertSee('Expert')
        ->click('Restaurer')
        ->assertSee('Restaurer la version précédente ?')
        ->click('.fi-modal-footer-actions button:has-text("Restaurer")')
        ->assertSee('Version précédente restaurée')
        ->assertNoJavaScriptErrors();

    expect($skill->fresh()->level)->toBe(SkillLevel::Intermediate);
});

it('adds a skill at the end of the list', function () {
    visit('/skills/create')
        ->assertSee('Nouvelle compétence')
        ->fill('input[id$="name"]', 'Redis')
        ->select('select[id$="level"]', SkillLevel::Intermediate->value)
        ->fill('textarea[id$="proof"]', 'Files d\'attente et cache de l\'outil de planification.')
        ->press('button[wire\\:target="create"]')
        ->assertPathIs('/skills')
        ->assertSee('Redis')
        ->assertNoJavaScriptErrors();

    expect(Skill::firstWhere('name', 'Redis')->position)->toBe(13);
});

it('lists the experiences with their achievements', function () {
    visit('/experiences')
        ->assertSee('Développeuse Laravel')
        ->assertSee('Planetis Logiciels (fictif)')
        ->assertSee('2021 – 2026')
        ->assertNoJavaScriptErrors();
});

it('adds an achievement to an experience', function () {
    $experience = Experience::firstWhere('position', 3);

    visit("/experiences/{$experience->id}/edit")
        ->assertSee('Réalisations et preuves')
        ->click('Ajouter une réalisation')
        ->fill('textarea >> nth=2', 'Refonte du site de la médiathèque.')
        ->press('Sauvegarder les modifications')
        ->assertPathIs('/experiences')
        ->assertNoJavaScriptErrors();

    expect($experience->fresh()->achievements)->toHaveCount(3)
        ->toContain('Refonte du site de la médiathèque.')
        ->and(ProfileRevision::sole()->old_values['achievements'])->toHaveCount(2);
});

it('edits the criteria and keeps the previous version', function () {
    visit('/criteres-et-textes')
        ->assertSee('Critères et textes')
        ->click('Critères')
        ->assertSee('Postes visés')
        ->assertValue('input[id$="salary.floor"]', '38000')
        ->fill('input[id$="salary.floor"]', '39000')
        ->press('Enregistrer')
        ->assertSee('Critères enregistrés')
        ->assertNoJavaScriptErrors();

    expect(ProfileSetting::valueOf('salary')['floor'])->toBe(39000)
        ->and(ProfileRevision::sole()->subject_label)->toBe('Salaire');
});

it('shows the forbidden terms', function () {
    visit('/criteres-et-textes')
        ->click('Interdits')
        ->assertSee('Termes interdits')
        ->assertSee('rockstar')
        ->assertNoJavaScriptErrors();
});

it('lists the CV versions with their PDF', function () {
    visit('/cv-versions')
        ->assertSee('CV développeuse')
        ->assertSee('CV PME')
        ->assertSee('CV ATS')
        ->assertSee('Télécharger')
        ->assertNoJavaScriptErrors();
});
