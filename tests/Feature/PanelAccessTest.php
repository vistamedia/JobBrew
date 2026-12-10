<?php

use App\Models\User;

it('answers the Docker health check', function () {
    $this->get('/up')->assertOk();
});

it('sends guests to the login page', function () {
    $this->get('/')->assertRedirect('/login');
});

it('shows the login page in French', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Connectez-vous à votre compte');
});

it('keeps every screen behind the login', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/offres', '/offres/saisir', '/e-mails-d-alerte', '/parametres']);

it('offers neither registration nor password reset (decision 0014)', function () {
    $this->get('/register')->assertNotFound();
    $this->get('/password-reset/request')->assertNotFound();
});

it('opens the dashboard at the root URL for the signed-in account (decision 0013)', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('Tableau de bord');
});
