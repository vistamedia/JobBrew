<?php

use App\Models\User;

/*
 * Login journey in a real browser (Pest browser plugin, Playwright).
 */

it('sends a guest to the login page, in French', function () {
    visit('/')
        ->assertPathIs('/login')
        ->assertSee('Connectez-vous à votre compte')
        ->assertSee('Adresse e-mail')
        ->assertSee('Mot de passe')
        ->assertDontSee('créer un compte')
        ->assertDontSee('Mot de passe oublié')
        ->assertVisible('img[src$="brand/jobbrew-logo.svg"]')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('refuses a wrong password', function () {
    User::factory()->create([
        'email' => 'emmanuel@example.com',
        'password' => 'Correct-Horse-42',
    ]);

    visit('/login')
        ->fill('input[type="email"]', 'emmanuel@example.com')
        ->fill('input[type="password"]', 'Wrong-Password-42')
        ->press('Connexion')
        ->assertSee('Ces identifiants ne correspondent pas à nos enregistrements.')
        ->assertPathIs('/login')
        ->assertNoJavaScriptErrors();

    $this->assertGuest();
});

it('opens the dashboard after a successful login', function () {
    User::factory()->create([
        'name' => 'Emmanuel',
        'email' => 'emmanuel@example.com',
        'password' => 'Correct-Horse-42',
    ]);

    visit('/login')
        ->fill('input[type="email"]', 'emmanuel@example.com')
        ->fill('input[type="password"]', 'Correct-Horse-42')
        ->press('Connexion')
        ->assertPathIs('/')
        ->assertSee('Tableau de bord')
        ->assertSee('Emmanuel')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
