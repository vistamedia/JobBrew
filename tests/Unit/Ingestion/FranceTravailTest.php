<?php

use App\Enums\OfferTextSource;
use App\Enums\SourceType;
use App\Ingestion\FranceTravail\FranceTravailOffer;
use App\Ingestion\FranceTravail\FranceTravailResponse;

/*
 * France Travail responses, cut into offers byte for byte (decision 0037).
 */

function franceTravailFixture(string $name = 'search-response.json'): string
{
    return file_get_contents(dirname(__DIR__, 2).'/fixtures/france-travail/'.$name);
}

it('cuts a search response into its offers, byte for byte', function () {
    $body = franceTravailFixture();
    $offers = FranceTravailResponse::offers($body);

    expect($offers)->toHaveCount(3);

    foreach ($offers as $offer) {
        // Each offer is a piece of the response as received: same bytes, same key order, same escaping.
        expect(str_contains($body, $offer))->toBeTrue()
            ->and(json_decode($offer, true))->toBeArray()->toHaveKey('id');
    }

    expect($offers[1])->toContain('"salaire": {', 'à', '\/');
});

it('accepts a bare list, a single offer and an empty body', function () {
    $offer = '{"id":"DEMO9","intitule":"Développeur PHP"}';

    expect(FranceTravailResponse::offers("[\n  {$offer} ,{\"id\":\"DEMO10\",\"intitule\":\"[x], {y}\"}\n]"))->toBe([$offer, '{"id":"DEMO10","intitule":"[x], {y}"}'])
        ->and(FranceTravailResponse::offers("  {$offer}\n"))->toBe([$offer])
        ->and(FranceTravailResponse::offers('{"resultats": [], "filtresPossibles": []}'))->toBe([])
        ->and(FranceTravailResponse::offers(''))->toBe([]);
});

it('refuses a body that is not a search response', function (string $body) {
    FranceTravailResponse::offers($body);
})->with([
    'not JSON' => ['{"resultats": [ {"id": 1} '],
    'no results' => ['{"message": "Quota dépassé"}'],
    'results not a list' => ['{"resultats": "aucun"}'],
])->throws(InvalidArgumentException::class);

it('reads the fields of an offer', function () {
    $json = FranceTravailResponse::offers(franceTravailFixture())[0];
    $offer = FranceTravailOffer::fromPayload($json);

    expect($offer)
        ->source->toBe(SourceType::FranceTravail)
        ->externalId->toBe('DEMO1001')
        ->title->toBe('Développeur PHP Laravel (H/F)')
        ->company->toBe('Verdanix')
        ->location->toBe('69 - Lyon 3e')
        ->latitude->toBe(45.7597)
        ->longitude->toBe(4.8422)
        ->contractType->toBe('CDI')
        ->salaryText->toBe('Annuel de 45000.0 Euros à 52000.0 Euros sur 12 mois')
        ->descriptionSource->toBe(OfferTextSource::Api)
        ->url->toBe('https://candidat.francetravail.fr/offres/recherche/detail/DEMO1001')
        ->rawPayload->toBe($json)
        ->and($offer->description)->toStartWith('Verdanix édite un logiciel')
        ->and($offer->publishedAt->format('Y-m-d H:i'))->toBe('2026-12-08 15:03');
});

it('marks work-study contracts and keeps the partner link', function () {
    $offers = FranceTravailResponse::offers(franceTravailFixture());

    expect(FranceTravailOffer::fromPayload($offers[1])->url)->toBe('https://www.partenaire.example.com/offres/88412')
        ->and(FranceTravailOffer::fromPayload($offers[2])->contractType)->toBe('CDD (alternance)');
});

it('refuses an offer without identifier', function () {
    FranceTravailOffer::fromPayload('{"intitule": "Développeur"}');
})->throws(InvalidArgumentException::class);
