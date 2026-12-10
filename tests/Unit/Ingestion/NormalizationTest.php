<?php

use App\Ingestion\Normalization\Fingerprint;
use App\Ingestion\Normalization\SalaryParser;
use App\Ingestion\Normalization\Text;
use App\Ingestion\Normalization\TextSimilarity;
use App\Ingestion\Normalization\UrlCanonicalizer;

/*
 * Normalisation of the offers: text folding, canonical link, salary range,
 * fingerprint and full text similarity.
 */

it('folds case, accents, entities and punctuation', function () {
    expect(Text::fold('  Développeur PHP / Symfony &amp; Vue.js (H/F) '))->toBe('developpeur php symfony vue js h f')
        ->and(Text::fold('C++ et C#'))->toBe('c++ et c#')
        ->and(Text::fold(null))->toBe('');
});

it('finds keywords as whole words only', function () {
    expect(Text::firstPhrase('Développeur JavaScript', ['java']))->toBeNull()
        ->and(Text::firstPhrase('Développeur Java / Spring', ['python', 'java']))->toBe('java')
        ->and(Text::firstPhrase('Administrateur Systèmes &amp; Réseaux', ['administrateur systèmes']))->toBe('administrateur systèmes')
        ->and(Text::firstPhrase('Ingénieur DevOps', ['dev ops', 'devops']))->toBe('devops');
});

describe('canonical link', function () {
    it('removes the tracking parameters', function (string $url, ?string $canonical) {
        expect(UrlCanonicalizer::canonical($url))->toBe($canonical);
    })->with([
        'LinkedIn alert link' => ['https://www.linkedin.com/comm/jobs/view/4100000002?alertAction=markasviewed&trackingId=abc%3D%3D&trk=eml-job', 'https://www.linkedin.com/jobs/view/4100000002/'],
        'LinkedIn page with a title' => ['https://fr.linkedin.com/jobs/view/developpeur-php-at-verdanix-4100000002', 'https://www.linkedin.com/jobs/view/4100000002/'],
        'LinkedIn search' => ['https://www.linkedin.com/jobs/search/?currentJobId=4100000002&keywords=php', 'https://www.linkedin.com/jobs/view/4100000002/'],
        'Free-Work campaign' => ['https://www.free-work.com/fr/tech-it/job-mission/php/offre-demo?mtm_campaign=user_alert_missions&utm_source=mailjet', 'https://www.free-work.com/fr/tech-it/job-mission/php/offre-demo'],
        'other parameters kept and sorted' => ['HTTPS://Offres.Example.com/detail/42/?b=2&utm_medium=email&a=1#apply', 'https://offres.example.com/detail/42?a=1&b=2'],
        'not a web link' => ['ftp://example.com/offre', null],
        'empty' => ['  ', null],
    ]);
});

describe('salary', function () {
    it('reads a yearly gross range in euros', function (string $text, ?int $min, ?int $max) {
        expect(SalaryParser::parse($text))->toBe(['min' => $min, 'max' => $max]);
    })->with([
        'France Travail, yearly range' => ['Annuel de 45000.0 Euros à 52000.0 Euros sur 12 mois', 45000, 52000],
        'France Travail, yearly amount' => ['Annuel de 45000.0 Euros sur 12 mois', 45000, 45000],
        'France Travail, monthly on 13 months' => ['Mensuel de 2500.0 Euros à 3000.0 Euros sur 13 mois', 32500, 39000],
        'France Travail, hourly' => ['Horaire de 11.88 Euros sur 12 mois', 21622, 21622],
        'Free-Work alert' => ['40k-48k €', 40000, 48000],
        'Free-Work newsletter' => ['40k - 56k €⁄an', 40000, 56000],
        'LinkedIn' => ['€45K/yr - €55K/yr', 45000, 55000],
        'LinkedIn with commas' => ['€45,000/yr - €55,000/yr', 45000, 55000],
        'free text' => ['45 000 € à 52 000 € brut par an', 45000, 52000],
        'k on the upper end only' => ['45-52 K€', 45000, 52000],
        'minimum only' => ['À partir de 40 k€', 40000, null],
        'maximum only' => ['Jusqu\'à 50k€', null, 50000],
        'daily rate' => ['400-480 €', null, null],
        'daily rate written' => ['400 €/j', null, null],
        'no amount' => ['Selon profil', null, null],
    ]);
});

describe('fingerprint', function () {
    it('ignores gender markers, contract words, legal forms and small words', function () {
        expect(Fingerprint::of('Verdanix SAS', 'Développeur PHP (H/F) - CDI', '69123'))
            ->toBe(Fingerprint::of('verdanix', 'Développeur  PHP', '69123'))
            ->and(Fingerprint::title('Administrateur Systèmes &amp; Réseaux (F/H/X)'))->toBe('administrateur systemes reseaux');
    });

    it('needs a company, a title and a city', function () {
        expect(Fingerprint::of(null, 'Développeur PHP', '69123'))->toBeNull()
            ->and(Fingerprint::of('Verdanix', 'Développeur PHP', ''))->toBeNull()
            ->and(Fingerprint::of('Verdanix', 'Développeur PHP', '69123'))->not->toBe(Fingerprint::of('Verdanix', 'Développeur PHP', '38185'));
    });
});

describe('text similarity', function () {
    $text = str_repeat('Verdanix édite un logiciel de gestion pour les cabinets de kinésithérapie et recrute un développeur PHP Laravel pour son équipe produit. ', 4)
        .'Missions : développer les nouvelles fonctionnalités, écrire les tests, participer aux revues de code. Profil : cinq ans d\'expérience sur PHP et MySQL.';

    it('is 1 for the same text, whatever the case and punctuation', function () use ($text) {
        expect(TextSimilarity::ratio($text, mb_strtoupper($text).' !'))->toBe(1.0)
            ->and(TextSimilarity::hash($text))->toBe(TextSimilarity::hash(mb_strtoupper($text)));
    });

    it('stays above 90 % when the title or the place changes slightly', function () use ($text) {
        $repost = 'Développeur Laravel (H/F) - Lyon 7e. '.str_replace('cinq ans', 'quatre ans', $text);

        expect(TextSimilarity::ratio($text, $repost))->toBeGreaterThan(0.9);
    });

    it('falls well below 90 % for another offer of the same company', function () use ($text) {
        $other = 'Verdanix recrute un commercial terrain pour la région lyonnaise. Missions : prospecter les cabinets, présenter le logiciel, suivre les clients. Profil : trois ans de vente B2B, permis B.';

        expect(TextSimilarity::ratio($text, $other))->toBeLessThan(0.3)
            ->and(TextSimilarity::ratio('', $text))->toBe(0.0);
    });
});
