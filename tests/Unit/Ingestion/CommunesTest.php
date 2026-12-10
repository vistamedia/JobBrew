<?php

use App\Ingestion\Geo\Commune;
use App\Ingestion\Geo\Communes;

/*
 * Place lookup on the versioned communes dataset, without network (decision 0039).
 */

function communes(): Communes
{
    $data = dirname(__DIR__, 3).'/database/data/geo';

    return new Communes("{$data}/communes.csv.gz", "{$data}/regions.csv", "{$data}/arrondissements.csv");
}

it('understands the place texts of every source', function (string $place, string $insee) {
    expect(communes()->locate($place)?->insee)->toBe($insee);
})->with([
    'France Travail, arrondissement' => ['69 - Lyon 3e', '69123'],
    'France Travail, department only' => ['75 - PARIS (Dept.)', '75056'],
    'France Travail, Marseille' => ['13 - Marseille 8e Arrondissement', '13055'],
    'LinkedIn' => ['Montreuil, Île-de-France, France', '93048'],
    'LinkedIn, remote mode' => ['Paris, Île-de-France, France (Hybrid)', '75056'],
    'Free-Work, postcode first' => ['38100, Grenoble, Auvergne-Rhône-Alpes', '38185'],
    'Free-Work, region' => ['Antibes, Provence-Alpes-Côte d\'Azur', '06004'],
    'abbreviated saint' => ['St-Denis, Île-de-France', '93066'],
    'plain name' => ['Aix-en-Provence', '13001'],
]);

it('picks the commune of the right region among homonyms', function () {
    expect(communes()->locate('Saint-Denis, La Réunion')?->department)->toBe('974')
        ->and(communes()->locate('Saint-Denis')?->department)->toBe('974')
        ->and(communes()->locate('Saint-Denis, Île-de-France, France')?->department)->toBe('93');
});

it('finds no commune in a region, a country or an unknown place', function (?string $place) {
    expect(communes()->locate($place))->toBeNull();
})->with(['Île-de-France, France', 'France (Remote)', 'PACA', 'Atlantide', '', null]);

it('gives the department of a place', function () {
    expect(communes()->department('13 - Marseille 1er'))->toBe('13')
        ->and(communes()->department('Aix-en-Provence'))->toBe('13')
        ->and(communes()->department('France'))->toBeNull();
});

it('measures distances between communes', function () {
    $paris = communes()->find('Paris');
    $montreuil = communes()->find('Montreuil', '93100');

    expect($paris)->toBeInstanceOf(Commune::class)
        ->and($paris->distanceTo($montreuil->latitude, $montreuil->longitude))->toBeGreaterThan(7)->toBeLessThan(8)
        ->and(Commune::distance(48.8589, 2.3470, 43.2803, 5.3806))->toBeGreaterThan(655)->toBeLessThan(670);
});

it('centres a place of the profile on its arrondissement when the postcode gives one', function () {
    $sixteenth = communes()->centre('Paris', '75016');

    expect($sixteenth->insee)->toBe('75116')
        ->and($sixteenth->distanceTo(48.8589, 2.3470))->toBeGreaterThan(5)
        ->and(communes()->centre('Paris', '75001')->insee)->toBe('75101')
        ->and(communes()->centre('Paris')->insee)->toBe('75056')
        ->and(communes()->centre('Grenoble', '38000')->insee)->toBe('38185')
        // Offers keep the commune: "Paris 16e" and "Paris" share their fingerprint.
        ->and(communes()->locate('75 - Paris 16e')->insee)->toBe('75056');
});
