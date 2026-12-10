<?php

use App\Enums\RevisionEvent;
use App\Enums\SkillLevel;
use App\Models\Experience;
use App\Models\ProfileRevision;
use App\Models\ProfileSetting;
use App\Models\Skill;

it('keeps the previous version of a changed skill', function () {
    $skill = Skill::factory()->create(['name' => 'Laravel', 'level' => SkillLevel::Advanced, 'proof' => 'Ancienne preuve']);

    $skill->update(['level' => SkillLevel::Expert, 'proof' => 'Nouvelle preuve']);

    $revision = ProfileRevision::sole();

    expect($revision->event)->toBe(RevisionEvent::Updated)
        ->and($revision->subject_type)->toBe('skill')
        ->and($revision->subject_label)->toBe('Laravel')
        ->and($revision->old_values)->toBe(['level' => 'advanced', 'proof' => 'Ancienne preuve'])
        ->and($revision->new_values)->toBe(['level' => 'expert', 'proof' => 'Nouvelle preuve']);
});

it('records nothing when nothing changes', function () {
    $skill = Skill::factory()->create();

    $skill->update(['name' => $skill->name]);
    $skill->touch();

    expect(ProfileRevision::count())->toBe(0);
});

it('keeps a deleted experience', function () {
    $experience = Experience::factory()->create(['role' => 'Développeuse', 'organisation' => 'Planetis']);

    $experience->delete();

    $revision = ProfileRevision::sole();

    expect($revision->event)->toBe(RevisionEvent::Deleted)
        ->and($revision->subject_label)->toBe('Développeuse — Planetis')
        ->and($revision->old_values)->toMatchArray(['role' => 'Développeuse', 'organisation' => 'Planetis'])
        ->and($revision->new_values)->toBeNull();
});

it('keeps the previous JSON value of a profile setting', function () {
    $setting = ProfileSetting::factory()->create(['key' => 'salary', 'value' => ['floor' => 38000]]);

    $setting->update(['value' => ['floor' => 40000]]);

    expect(ProfileRevision::sole())
        ->subject_label->toBe('Salaire')
        ->old_values->toBe(['value' => ['floor' => 38000]])
        ->new_values->toBe(['value' => ['floor' => 40000]]);
});

it('restores a changed item and keeps the current version in the history', function () {
    $skill = Skill::factory()->create(['level' => SkillLevel::Advanced]);
    $skill->update(['level' => SkillLevel::Expert]);

    ProfileRevision::sole()->restore();

    expect($skill->fresh()->level)->toBe(SkillLevel::Advanced)
        ->and(ProfileRevision::count())->toBe(2)
        ->and(ProfileRevision::latest('id')->first()->old_values)->toBe(['level' => 'expert']);
});

it('restores a deleted item with its identifier', function () {
    $skill = Skill::factory()->create(['name' => 'Docker']);
    $id = $skill->id;
    $skill->delete();

    ProfileRevision::sole()->restore();

    expect(Skill::find($id))->not->toBeNull()
        ->and(Skill::find($id)->name)->toBe('Docker');
});

it('refuses to restore a change of an item deleted since', function () {
    $skill = Skill::factory()->create();
    $skill->update(['name' => 'Nouveau nom']);
    $change = ProfileRevision::sole();
    $skill->delete();

    expect(fn () => $change->restore())->toThrow(LogicException::class, 'supprimé depuis');
});
