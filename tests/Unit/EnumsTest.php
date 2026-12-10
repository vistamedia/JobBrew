<?php

use App\Enums\ApplicationStatus;
use App\Enums\SkillLevel;
use App\Enums\Verdict;

it('lists the seven application statuses of the specification', function () {
    expect(array_map(fn (ApplicationStatus $status): string => $status->getLabel(), ApplicationStatus::cases()))
        ->toBe(['À valider', 'Validée', 'Envoyée', 'Relancée', 'Entretien', 'Refus', 'Abandonnée']);
});

it('labels the four verdicts in French', function () {
    expect(array_map(fn (Verdict $verdict): string => $verdict->getLabel(), Verdict::cases()))
        ->toBe(['Oui', 'Peut-être', 'Non', 'À compléter']);
});

it('reads skill levels written in French and orders them', function () {
    expect(SkillLevel::fromFrench('Avancé'))->toBe(SkillLevel::Advanced)
        ->and(SkillLevel::fromFrench(' débutant '))->toBe(SkillLevel::Beginner)
        ->and(SkillLevel::Expert->rank())->toBeGreaterThan(SkillLevel::Advanced->rank())
        ->and(fn () => SkillLevel::fromFrench('génial'))->toThrow(InvalidArgumentException::class);
});
