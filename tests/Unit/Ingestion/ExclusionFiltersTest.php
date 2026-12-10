<?php

use App\Ingestion\Filters\ExclusionFilters;
use App\Ingestion\Filters\FilterParameters;
use App\Ingestion\Filters\LocationZone;
use App\Ingestion\Geo\Communes;
use App\Models\Offer;

/*
 * Exclusion filters, one group of tests per filter (acceptance criterion of
 * step 3). The parameters are Emmanuel's search criteria, which may be
 * published (decision 0020): Paris and 10 km, Bouches-du-Rhône, full remote,
 * a floor of 40 000 € a year; keywords are the defaults of decision 0038.
 */

function filterCommunes(): Communes
{
    $data = dirname(__DIR__, 3).'/database/data/geo';

    return new Communes("{$data}/communes.csv.gz", "{$data}/regions.csv", "{$data}/arrondissements.csv");
}

function filterParameters(array $only = [], bool $withZones = true): FilterParameters
{
    $defaults = json_decode(file_get_contents(dirname(__DIR__, 3).'/database/data/exclusion-filter-defaults.json'), true)['filters'];
    $filters = [];

    foreach ($defaults as $key => $parameters) {
        if ($only === [] || in_array($key, $only, true)) {
            $filters[$key] = ['rule' => "Règle {$key}.", 'keywords' => $parameters['keywords'], 'exceptions' => $parameters['exceptions']];
        }
    }

    $zones = $withZones ? [
        new LocationZone('Paris et 10 km', centre: filterCommunes()->find('Paris', '75001'), radiusKm: 10),
        new LocationZone('Région Marseille / Aix-en-Provence', department: '13'),
    ] : [];

    return new FilterParameters($filters, $zones, remoteAccepted: $withZones, salaryFloor: 40000);
}

/**
 * Key of the filter the offer triggers with only that filter active, or null.
 */
function triggered(string $key, array $attributes, ?FilterParameters $parameters = null): ?string
{
    $hit = (new ExclusionFilters(filterCommunes()))->evaluate(new Offer($attributes), $parameters ?? filterParameters([$key]));

    return $hit?->key;
}

describe('infrastructure', function () {
    it('excludes a job centred on infrastructure, networks, systems or DevOps', function (string $title, bool $excluded) {
        expect(triggered('infrastructure', ['title' => $title]))->toBe($excluded ? 'infrastructure' : null);
    })->with([
        ['Ingénieur DevOps (H/F)', true],
        ['DEVOps/Ops de la plateforme', true],
        ['Administrateur systèmes &amp; réseaux (H/F) - CDI', true],
        ['Ingénieur SRE', true],
        ['Développeur PHP Laravel (H/F)', false],
        ['Développeur PHP pour applications à forte audience', false],
    ]);
});

describe('non-PHP stack', function () {
    it('excludes a main stack other than PHP', function (string $title, bool $excluded) {
        expect(triggered('non_php_stack', ['title' => $title]))->toBe($excluded ? 'non_php_stack' : null);
    })->with([
        ['Lead développeur Python (H/F)', true],
        ['Développeur C++ back-office - F/H', true],
        ['Développeur Java Spring', true],
        ['Développeur .NET / C#', true],
        ['Développeur Go', true],
        ['Développeur JavaScript', true],
        ['Développeur PHP / Java', false],
        ['Développeur Laravel et Node.js', false],
        ['Chef de projet web', false],
    ]);
});

describe('unmastered framework', function () {
    it('excludes a framework the profile does not master, in the title', function (string $title, bool $excluded) {
        expect(triggered('unmastered_framework', ['title' => $title]))->toBe($excluded ? 'unmastered_framework' : null);
    })->with([
        ['Développeur PHP Symfony confirmé', true],
        ['Développeur full stack PHP / Vue.js', true],
        ['Développeur React Native', true],
        ['Développeur Angular', true],
        ['Développeur PHP Laravel (H/F)', false],
        ['Développeur Joomla', false],
    ]);
});

describe('contract', function () {
    it('excludes freelance, umbrella, internship and work-study contracts', function (?string $contract, string $title, bool $excluded) {
        expect(triggered('contract', ['title' => $title, 'contract_type' => $contract]))->toBe($excluded ? 'contract' : null);
    })->with([
        'freelance only' => ['Freelance', 'Développeur PHP', true],
        'umbrella company' => ['Portage salarial', 'Développeur PHP', true],
        'France Travail work-study' => ['CDD (alternance)', 'Développeur web', true],
        'every contract excluded' => ['Freelance, Stage', 'Développeur PHP', true],
        'one acceptable contract' => ['CDI, Freelance', 'Développeur PHP', false],
        'fixed-term contract' => ['CDD', 'Développeur PHP', false],
        'no contract, internship title' => [null, 'Stage développeur web (H/F/NB)', true],
        'no contract, work-study title' => [null, 'Développeur PHP en alternance', true],
        'no contract, neutral title' => [null, 'Développeur PHP Laravel', false],
        'known contract wins over the title' => ['CDI', 'Développeur PHP (freelance possible)', false],
    ]);
});

describe('location', function () {
    it('excludes a place outside the places of the profile', function (array $offer, bool $excluded) {
        expect(triggered('location', ['title' => 'Développeur PHP', ...$offer]))->toBe($excluded ? 'location' : null);
    })->with([
        'Paris' => [['location' => 'Paris, Île-de-France, France'], false],
        'within 10 km of Paris' => [['location' => 'Montreuil, Île-de-France, France'], false],
        'beyond 10 km of Paris' => [['location' => 'Versailles, Île-de-France, France'], true],
        'Bouches-du-Rhône' => [['location' => 'Aix-en-Provence'], false],
        'France Travail department prefix' => [['location' => '13 - Marseille 8e Arrondissement'], false],
        'France Travail coordinates' => [['location' => '69 - Lyon 3e', 'latitude' => 45.7597, 'longitude' => 4.8422], true],
        'Lyon' => [['location' => 'Lyon, Auvergne-Rhône-Alpes, France'], true],
        'postcode first' => [['location' => '38100, Grenoble, Auvergne-Rhône-Alpes'], true],
        'full remote in the place' => [['location' => 'France (Remote)'], false],
        'full remote in the text' => [['location' => 'Bordeaux', 'description' => 'Poste en full remote, un séminaire par an.'], false],
        'region only: undecided' => [['location' => 'Île-de-France, France'], false],
        'no place' => [['location' => null], false],
    ]);

    it('does nothing when the profile lists no place', function () {
        expect(triggered('location', ['title' => 'Développeur PHP', 'location' => 'Lyon'], filterParameters(['location'], withZones: false)))->toBeNull();
    });
});

describe('salary', function () {
    it('excludes a maximum salary below the floor', function (?int $min, ?int $max, bool $excluded) {
        expect(triggered('salary', ['title' => 'Développeur PHP', 'salary_min' => $min, 'salary_max' => $max]))->toBe($excluded ? 'salary' : null);
    })->with([
        'maximum below' => [20000, 35000, true],
        'maximum at the floor' => [35000, 40000, false],
        'maximum above' => [40000, 48000, false],
        'minimum only' => [35000, null, false],
        'no salary' => [null, null, false],
    ]);
});

describe('all filters', function () {
    it('applies the filters in the order of the specification', function () {
        $offer = new Offer(['title' => 'Ingénieur DevOps', 'contract_type' => 'Freelance', 'location' => 'Lyon', 'salary_max' => 30000]);

        expect((new ExclusionFilters(filterCommunes()))->evaluate($offer, filterParameters())?->key)->toBe('infrastructure');
    });

    it('skips a filter missing from the profile', function () {
        $offer = new Offer(['title' => 'Ingénieur DevOps', 'contract_type' => 'Freelance']);

        expect((new ExclusionFilters(filterCommunes()))->evaluate($offer, filterParameters(['contract', 'salary']))?->key)->toBe('contract');
    });

    it('gives the rule of the profile and what matched', function () {
        $hit = (new ExclusionFilters(filterCommunes()))->evaluate(new Offer(['title' => 'Développeur PHP', 'salary_max' => 35000]), filterParameters());

        expect($hit->reason())->toBe('Règle salary (salaire maximum affiché : 35 000 €).');
    });

    it('lets a PHP offer in Paris through', function () {
        $offer = new Offer(['title' => 'Développeur PHP Laravel (H/F)', 'contract_type' => 'CDI', 'location' => 'Paris 11e', 'salary_max' => 52000]);

        expect((new ExclusionFilters(filterCommunes()))->evaluate($offer, filterParameters()))->toBeNull();
    });
});
