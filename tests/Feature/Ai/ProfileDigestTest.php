<?php

use App\Analysis\ProfileDigest;
use App\Models\ProfileSetting;
use App\Models\Skill;
use Tests\Support\AnalysisFixtures;

/*
 * The master profile as sent to Claude (decision 0056): read from the
 * database, numbered lines, without phone, address, name or forbidden terms
 * (specification: "Données envoyées : le texte de l'offre et le profil maître,
 * sans téléphone ni adresse").
 */

beforeEach(function () {
    AnalysisFixtures::profile();
});

it('numbers skills, achievements and criteria', function () {
    $digest = ProfileDigest::build();

    expect($digest->lines['S1'])->toBe('PHP — niveau expert — preuve : Douze ans de développement PHP, du PHP 5.6 au PHP 8.5.')
        ->and($digest->lines['S12'])->toStartWith('Symfony — niveau débutant')
        ->and($digest->lines['E1'])->toBe('2021 – 2026 · Développeuse Laravel · Planetis Logiciels (fictif)')
        ->and($digest->lines['E1.1'])->toStartWith('Conception et développement d\'un outil de planification')
        ->and($digest->lines['L2'])->toBe('Langue : Anglais — level : lu et écrit, technique')
        ->and($digest->lines['I1'])->toBe('Disponibilité : Disponible immédiatement')
        ->and($digest->text)->toContain('## Compétences non revendiquées')
        ->toContain('[X1] Non revendiqué : Administration de serveurs en production')
        ->toContain('Salaire — floor : 38000')
        ->toContain('Verdict — no : Un critère rédhibitoire, ou deux écarts nets.')
        ->toContain('## Ce qui ne doit jamais être écrit')
        ->and($digest->skillLevel('S3')?->value)->toBe('advanced');
});

it('never sends the name, a phone number, an address, the forbidden terms or the writing rules', function () {
    $identity = ProfileSetting::firstWhere('key', 'identity');
    $identity->update(['value' => [...$identity->value, 'phone' => '06 00 00 00 00', 'address' => '1 rue de la Démo, 69001 Lyon', 'email' => 'camille@example.com']]);
    $salary = ProfileSetting::firstWhere('key', 'salary');
    $salary->update(['value' => [...$salary->value, 'telephone_rh' => '04 00 00 00 00']]);

    $text = ProfileDigest::build()->text;

    expect($text)->not->toContain('Camille Laurent')
        ->not->toContain('06 00 00 00 00')
        ->not->toContain('04 00 00 00 00')
        ->not->toContain('rue de la Démo')
        ->not->toContain('camille@example.com')
        ->not->toContain('Client Confidentiel SA')
        ->not->toContain('150, 200');
});

it('follows a change of the profile at once', function () {
    Skill::firstWhere('name', 'Docker')->update(['level' => 'advanced']);

    expect(ProfileDigest::build()->lines['S9'])->toStartWith('Docker — niveau avancé');
});
