<?php

use App\Filament\Pages\ProfileCriteria;
use App\Models\ProfileRevision;
use App\Models\ProfileSetting;
use App\Models\User;
use App\Profile\ProfileImporter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    app(ProfileImporter::class)->importFile(database_path('data/demo-profile.json'));
    $this->actingAs(User::factory()->create());
    $this->before = ProfileSetting::query()->pluck('value', 'key')->all();
});

it('saves an untouched form without changing anything', function () {
    Livewire::test(ProfileCriteria::class)
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotified('Aucun changement');

    expect(ProfileRevision::count())->toBe(0)
        ->and(ProfileSetting::query()->pluck('value', 'key')->all())->toBe($this->before);
});

it('saves a change as a whole number and keeps the previous version', function () {
    Livewire::test(ProfileCriteria::class)
        ->set('data.salary.floor', '40000')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotified('Critères enregistrés');

    $salary = ProfileSetting::valueOf('salary');

    expect($salary['floor'])->toBe(40000)
        ->and($salary['target_min'])->toBe(45000)
        ->and(ProfileRevision::sole()->old_values['value']['floor'])->toBe(38000);
});

it('keeps sub-keys the form does not show', function () {
    $salary = ProfileSetting::firstWhere('key', 'salary');
    $salary->value = array_merge($salary->value, ['negotiable' => true]);
    $salary->saveQuietly();
    ProfileRevision::query()->delete();

    Livewire::test(ProfileCriteria::class)
        ->set('data.salary.floor', '39000')
        ->call('save');

    expect(ProfileSetting::valueOf('salary'))->toMatchArray(['floor' => 39000, 'negotiable' => true]);
});

it('replaces lists as a whole', function () {
    Livewire::test(ProfileCriteria::class)
        ->set('data.forbidden_terms', ['passionnée'])
        ->call('save');

    expect(ProfileSetting::valueOf('forbidden_terms'))->toBe(['passionnée']);
});

it('merges objects key by key and replaces lists', function () {
    expect(ProfileCriteria::merge(['a' => 1, 'b' => ['c' => 2, 'd' => 3]], ['b' => ['c' => 5]]))
        ->toBe(['a' => 1, 'b' => ['c' => 5, 'd' => 3]])
        ->and(ProfileCriteria::merge([1, 2, 3], [4]))->toBe([4])
        ->and(ProfileCriteria::merge('texte', 'autre'))->toBe('autre');
});

it('does not add the empty fields of an item that did not have them', function () {
    $stored = ['locations' => [['label' => 'Lyon', 'city' => 'Lyon'], ['label' => 'Télétravail']]];
    $edited = ['locations' => [['label' => 'Lyon', 'city' => 'Lyon', 'note' => null], ['label' => 'Télétravail', 'city' => null, 'radius_km' => null]]];

    expect(ProfileCriteria::merge($stored, $edited))->toBe($stored)
        ->and(ProfileCriteria::merge(['a' => 1, 'b' => null], ['a' => 1, 'b' => null, 'c' => null]))->toBe(['a' => 1, 'b' => null]);
});
