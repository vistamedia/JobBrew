<?php

use App\Models\User;

/*
 * Visual identity (decision 0044): logo of the panel, favicons, web manifest,
 * logo of the README and of the PDF headers.
 */

it('shows the logo and declares every icon on the login page', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('brand/jobbrew-logo.svg', escape: false)
        ->assertSee('brand/jobbrew-logo-dark.svg', escape: false)
        ->assertSee('<link rel="icon" href="'.asset('favicon.svg').'"', escape: false)
        ->assertSee('favicon.ico', escape: false)
        ->assertSee('apple-touch-icon.png', escape: false)
        ->assertSee('site.webmanifest', escape: false);
});

it('keeps the logo on the signed-in pages', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('brand/jobbrew-logo.svg', escape: false);
});

it('ships every file of the visual identity', function (string $file) {
    expect(base_path($file))->toBeFile();
})->with([
    'public/favicon.ico', 'public/favicon.svg', 'public/favicon-32.png', 'public/apple-touch-icon.png',
    'public/brand/jobbrew-logo.svg', 'public/brand/jobbrew-logo-dark.svg', 'public/brand/jobbrew-logo-mono.svg',
    'public/brand/jobbrew-emblem.svg', 'public/brand/jobbrew-app-icon.svg',
    'public/brand/jobbrew-app-icon-192.png', 'public/brand/jobbrew-app-icon-512.png',
    'DOCS/assets/jobbrew-logo.png', 'DOCS/assets/jobbrew-social-preview.png',
]);

it('lists existing icons in the web manifest', function () {
    $manifest = json_decode(file_get_contents(public_path('site.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['name'])->toBe('JobBrew')
        ->and($manifest['icons'])->toHaveCount(3);

    foreach ($manifest['icons'] as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }
});

it('puts the logo at the top of the README', function () {
    expect(file_get_contents(base_path('README.md')))->toStartWith('# <img src="DOCS/assets/jobbrew-logo.png" alt="JobBrew"');
});
