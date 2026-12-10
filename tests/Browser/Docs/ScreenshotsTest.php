<?php

use Illuminate\Support\Facades\File;

/*
 * Screenshots for the guides and the README, taken on the test database only
 * (decision 0017). Run by "make docs", excluded from "make test".
 */

function documentationImage(string $name): void
{
    $source = base_path("tests/Browser/Screenshots/{$name}.png");
    $target = base_path("DOCS/src/images/{$name}.png");

    File::ensureDirectoryExists(dirname($target));
    File::copy($source, $target);
}

it('captures the login page', function () {
    visit('/login')
        ->resize(1280, 800)
        ->assertSee('Connectez-vous à votre compte')
        ->screenshot(fullPage: false, filename: 'connexion');

    documentationImage('connexion');
})->group('docs');
