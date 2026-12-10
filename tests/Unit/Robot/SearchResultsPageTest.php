<?php

use App\Robot\SearchResultsPage;
use Carbon\CarbonImmutable;

/*
 * Result pages of the France Travail site, read by the robot (decision 0045),
 * on fictional copies that keep the markup of the site.
 */

function webFixture(string $name): string
{
    return file_get_contents(dirname(__DIR__, 2)."/fixtures/france-travail/web/{$name}");
}

it('reads the number of offers and each listed offer', function () {
    $page = SearchResultsPage::parse(webFixture('search-page.html'), CarbonImmutable::parse('2026-12-10'));

    expect($page->total)->toBe(48)
        ->and($page->hasMore)->toBeTrue()
        ->and(array_map(fn ($offer) => $offer->externalId, $page->offers))->toBe(['DEMOW001', 'DEMOW002', 'DEMOW003', 'DEMOW004', 'DEMOW005']);

    $first = $page->offers[0];

    expect($first->title)->toBe('Développeur PHP Laravel (H/F)')
        ->and($first->company)->toBe('Verdanix')
        ->and($first->location)->toBe('75 - Paris 11e Arrondissement')
        ->and($first->contract)->toBe('CDI')
        ->and($first->excerpt)->toStartWith('Verdanix édite un logiciel')
        ->and($first->publishedLabel)->toBe('Publié aujourd\'hui')
        ->and($first->publishedOn->toDateString())->toBe('2026-12-10');
});

it('keeps the line breaks of an excerpt and ignores the badges after the date', function () {
    $offer = SearchResultsPage::parse(webFixture('search-page.html'), CarbonImmutable::parse('2026-12-10'))->offers[2];

    expect($offer->excerpt)->toContain("énergétique,\nde la base")
        ->and($offer->publishedLabel)->toBe('Publié hier')
        ->and($offer->publishedOn->toDateString())->toBe('2026-12-09');
});

it('reads an offer whose company is hidden', function () {
    $offer = SearchResultsPage::parse(webFixture('search-page.html'))->offers[3];

    expect($offer->company)->toBeNull()
        ->and($offer->location)->toBe('75 - Paris 10e Arrondissement')
        ->and($offer->contract)->toBe('CDD');
});

it('knows the last page and the empty search', function () {
    $last = SearchResultsPage::parse(webFixture('search-page-last.html'));
    $empty = SearchResultsPage::parse(webFixture('search-page-empty.html'));

    expect($last->hasMore)->toBeFalse()
        ->and($last->offers)->toHaveCount(2)
        ->and($empty->total)->toBe(0)
        ->and($empty->offers)->toBe([]);
});

it('refuses a page that is not a result page', function () {
    SearchResultsPage::parse('<html><body><h1>Maintenance</h1></body></html>');
})->throws(InvalidArgumentException::class, 'nombre d\'offres introuvable');

it('dates the publication labels of the site', function (string $label, ?string $day) {
    expect(SearchResultsPage::publishedOn($label, CarbonImmutable::parse('2026-12-10'))?->toDateString())->toBe($day);
})->with([
    ['Publié aujourd\'hui', '2026-12-10'],
    ['Publié hier', '2026-12-09'],
    ['Publié il y a 16 jours', '2026-11-24'],
    ['Publié il y a plus de 30 jours', '2026-11-09'],
    ['Actualisé', null],
]);
