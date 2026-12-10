<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

const NAME_QUESTION = 'Nom affiché';
const EMAIL_QUESTION = 'Adresse e-mail de connexion';
const PASSWORD_QUESTION = 'Mot de passe (12 caractères minimum, avec majuscules, minuscules et chiffres)';
const CONFIRMATION_QUESTION = 'Confirmez le mot de passe';

it('creates the single account', function () {
    $this->artisan('app:account')
        ->expectsQuestion(NAME_QUESTION, 'Emmanuel')
        ->expectsQuestion(EMAIL_QUESTION, 'emmanuel@example.com')
        ->expectsQuestion(PASSWORD_QUESTION, 'Correct-Horse-42')
        ->expectsQuestion(CONFIRMATION_QUESTION, 'Correct-Horse-42')
        ->assertSuccessful();

    $user = User::sole();

    expect($user->name)->toBe('Emmanuel')
        ->and($user->email)->toBe('emmanuel@example.com')
        ->and(Hash::check('Correct-Horse-42', $user->password))->toBeTrue();
});

it('updates the existing account instead of creating a second one', function () {
    User::factory()->create(['email' => 'old@example.com']);

    $this->artisan('app:account')
        ->expectsQuestion(NAME_QUESTION, 'Emmanuel')
        ->expectsQuestion(EMAIL_QUESTION, 'new@example.com')
        ->expectsQuestion(PASSWORD_QUESTION, 'Another-Horse-43')
        ->expectsQuestion(CONFIRMATION_QUESTION, 'Another-Horse-43')
        ->assertSuccessful();

    expect(User::count())->toBe(1)
        ->and(User::sole()->email)->toBe('new@example.com')
        ->and(Hash::check('Another-Horse-43', User::sole()->password))->toBeTrue();
});

it('refuses a weak password', function () {
    // Interactively the question is asked again; under test, Laravel stops at the first invalid answer.
    $this->artisan('app:account')
        ->expectsQuestion(NAME_QUESTION, 'Emmanuel')
        ->expectsQuestion(EMAIL_QUESTION, 'emmanuel@example.com')
        ->expectsQuestion(PASSWORD_QUESTION, 'short')
        ->expectsOutputToContain('12 caractères')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('changes nothing when the confirmation differs', function () {
    $this->artisan('app:account')
        ->expectsQuestion(NAME_QUESTION, 'Emmanuel')
        ->expectsQuestion(EMAIL_QUESTION, 'emmanuel@example.com')
        ->expectsQuestion(PASSWORD_QUESTION, 'Correct-Horse-42')
        ->expectsQuestion(CONFIRMATION_QUESTION, 'Correct-Horse-43')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('refuses to choose between several accounts', function () {
    User::factory()->count(2)->create();

    $this->artisan('app:account')->assertFailed();
});
