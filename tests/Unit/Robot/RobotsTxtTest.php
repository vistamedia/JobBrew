<?php

use App\Robot\RobotsTxt;

/*
 * The robot stays within robots.txt of candidat.francetravail.fr (decision 0045).
 */

it('closes the keyword search and the personal space', function (string $url) {
    expect(RobotsTxt::allows($url))->toBeFalse();
})->with([
    'https://candidat.francetravail.fr/offres/recherche?motsCles=php&lieux=75056',
    'https://candidat.francetravail.fr/offres/recherche?lieux=75056&motsCles=php',
    'https://candidat.francetravail.fr/offres/recherche?t:ac=12',
    'https://candidat.francetravail.fr/espacepersonnel/',
    'https://candidat.francetravail.fr/offres/recherchesenregistrees',
    'https://candidat.francetravail.fr/offres/recherche;jsessionid=ABC',
]);

it('opens the result pages without keywords and the offer pages', function (string $url) {
    expect(RobotsTxt::allows($url))->toBeTrue();
})->with([
    'https://candidat.francetravail.fr/offres/recherche?lieux=75056&rayon=10&domaine=M18&typeContrat=CDI,CDD&tri=1&range=0-19',
    'https://candidat.francetravail.fr/api-descriptifoffre/offre/DEMOW001',
    'https://candidat.francetravail.fr/offres/recherche/detail/DEMOW001',
]);
