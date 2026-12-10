<?php

use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\SightingKind;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Ingestion\Filters\ExclusionFilterDefaults;
use App\Ingestion\Filters\FilterParameters;
use App\Ingestion\Geo\Communes;
use App\Ingestion\IncomingOffer;
use App\Ingestion\IngestOutcome;
use App\Ingestion\OfferIngestor;
use App\Models\Offer;
use App\Models\OfferSighting;
use App\Models\OfferText;
use App\Models\ProfileSetting;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/*
 * Normalisation, deduplication, reposts and full texts (decision 0040), with
 * the profile filters of Emmanuel's publishable criteria.
 */

beforeEach(function () {
    ProfileSetting::create(['key' => 'exclusion_filters', 'value' => ExclusionFilterDefaults::complete([
        ['key' => 'infrastructure', 'rule' => 'Poste centré sur l\'infrastructure.'],
        ['key' => 'contract', 'rule' => 'Freelance, portage, stage ou alternance.'],
        ['key' => 'location', 'rule' => 'Hors de Paris et 10 km et des Bouches-du-Rhône.'],
        ['key' => 'salary', 'rule' => 'Salaire maximum sous le plancher.'],
    ])]);
    ProfileSetting::create(['key' => 'locations', 'value' => [
        ['label' => 'Paris et 10 km', 'city' => 'Paris', 'postcode' => '75016', 'radius_km' => 10],
        ['label' => 'Région Marseille / Aix-en-Provence', 'department' => '13'],
        ['label' => 'Télétravail complet', 'remote' => 'full'],
    ]]);
    ProfileSetting::create(['key' => 'salary', 'value' => ['floor' => 40000]]);

    $this->ingestor = app(OfferIngestor::class);
});

const LONG_TEXT = 'Verdanix édite un logiciel de gestion pour les cabinets de kinésithérapie. Au sein d\'une équipe de quatre développeurs, '
    .'vous ferez évoluer notre application Laravel et son back-office Filament. Missions : développer de nouvelles fonctionnalités, '
    .'de la base de données à l\'interface ; écrire les tests automatisés ; participer aux revues de code et aux démonstrations '
    .'auprès de nos clients. Profil : cinq ans d\'expérience au moins sur PHP et Laravel, bonne maîtrise de MySQL. CDI, 45 à 52 k€ '
    .'selon expérience, deux jours de télétravail par semaine, locaux près de la gare de Lyon à Paris.';

function franceTravail(array $overrides = []): IncomingOffer
{
    return new IncomingOffer(...[
        'source' => SourceType::FranceTravail,
        'title' => 'Développeur PHP Laravel (H/F)',
        'externalId' => 'DEMO3001',
        'url' => 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO3001',
        'company' => 'Verdanix',
        'location' => '75 - Paris 12e',
        'contractType' => 'CDI',
        'salaryText' => 'Annuel de 45000.0 Euros à 52000.0 Euros sur 12 mois',
        'description' => LONG_TEXT,
        'descriptionSource' => OfferTextSource::Api,
        'publishedAt' => CarbonImmutable::parse('2026-12-08 10:00'),
        'rawPayload' => '{"id":"DEMO3001"}',
        ...$overrides,
    ]);
}

function linkedin(array $overrides = []): IncomingOffer
{
    return new IncomingOffer(...[
        'source' => SourceType::GmailLinkedin,
        'title' => 'Développeur PHP Laravel',
        'externalId' => '4100000002',
        'url' => 'https://www.linkedin.com/comm/jobs/view/4100000002?trackingId=abc&trk=eml',
        'company' => 'Verdanix SAS',
        'location' => 'Paris, Île-de-France, France',
        'excerpt' => "Développeur PHP Laravel\nVerdanix SAS\nParis, Île-de-France, France",
        ...$overrides,
    ]);
}

describe('normalisation', function () {
    it('fills the canonical link, the salary range, the place and the fingerprint', function () {
        $offer = $this->ingestor->ingest(franceTravail(['url' => 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO3001?utm_source=n8n']))->offer;

        expect($offer)
            ->canonical_url->toBe('https://candidat.francetravail.fr/offres/recherche/detail/DEMO3001')
            ->url->toBe('https://candidat.francetravail.fr/offres/recherche/detail/DEMO3001?utm_source=n8n')
            ->salary_min->toBe(45000)
            ->salary_max->toBe(52000)
            ->latitude->toBeGreaterThan(48.8)
            ->fingerprint->toHaveLength(64)
            ->completeness->toBe(OfferCompleteness::Full)
            ->verdict->toBeNull()
            ->first_seen_at->not->toBeNull();
    });

    it('gives an alert excerpt the provisional verdict "to complete"', function () {
        $offer = $this->ingestor->ingest(linkedin())->offer;

        expect($offer)
            ->completeness->toBe(OfferCompleteness::Excerpt)
            ->verdict->toBe(Verdict::Incomplete)
            ->verdict_reason->toContain('collez le texte complet')
            ->and($offer->texts()->count())->toBe(0);
    });

    it('filters an excerpt on its title and place', function () {
        $offer = $this->ingestor->ingest(linkedin(['title' => 'Ingénieur DevOps (H/F)', 'externalId' => '4100000001']))->offer;

        expect($offer->verdict)->toBe(Verdict::No)
            ->and($offer->filtered_by)->toBe('infrastructure')
            ->and($offer->verdict_reason)->toBe('Poste centré sur l\'infrastructure (« devops » dans l\'intitulé).');
    });
});

describe('deduplication', function () {
    it('adds an alert seen after France Travail as a duplicate, without a new offer', function () {
        $offer = $this->ingestor->ingest(franceTravail())->offer;
        $result = $this->ingestor->ingest(linkedin());

        expect($result->outcome)->toBe(IngestOutcome::Duplicate)
            ->and($result->matchedBy)->toBe('fingerprint')
            ->and($result->offer->id)->toBe($offer->id)
            ->and(Offer::count())->toBe(1)
            ->and(OfferSighting::sole())->kind->toBe(SightingKind::Duplicate)->canonical_url->toBe('https://www.linkedin.com/jobs/view/4100000002/')
            ->and($result->offer->fresh()->verdict)->toBeNull();
    });

    it('completes an alert excerpt with the France Travail text when the fingerprint matches', function () {
        $alert = $this->ingestor->ingest(linkedin())->offer;
        $result = $this->ingestor->ingest(franceTravail());
        $offer = $result->offer->fresh();

        expect($result->outcome)->toBe(IngestOutcome::Duplicate)
            ->and($offer->id)->toBe($alert->id)
            ->and($offer->completeness)->toBe(OfferCompleteness::Full)
            ->and($offer->description)->toBe(LONG_TEXT)
            ->and($offer->raw_payload)->toBe('{"id":"DEMO3001"}')
            ->and($offer->salary_max)->toBe(52000)
            ->and($offer->verdict)->toBeNull()
            ->and($offer->texts()->sole()->source)->toBe(OfferTextSource::Api);
    });

    it('recognises the same alert link without its tracking parameters', function () {
        $this->ingestor->ingest(linkedin());
        $result = $this->ingestor->ingest(linkedin(['externalId' => null, 'url' => 'https://www.linkedin.com/jobs/view/4100000002/?refId=xyz']));

        expect($result->outcome)->toBe(IngestOutcome::SeenAgain)
            ->and($result->matchedBy)->toBe('url')
            ->and(Offer::count())->toBe(1)
            ->and(OfferSighting::count())->toBe(0);
    });

    it('only moves the last sighting date of an offer seen again', function () {
        $this->travelTo('2026-12-08 10:00');
        $this->ingestor->ingest(linkedin());
        $this->travelTo('2026-12-09 10:00');
        $result = $this->ingestor->ingest(linkedin());

        expect($result->outcome)->toBe(IngestOutcome::SeenAgain)
            ->and($result->offer->fresh()->last_seen_at->toDateString())->toBe('2026-12-09')
            ->and($result->offer->fresh()->first_seen_at->toDateString())->toBe('2026-12-08')
            ->and(OfferSighting::count())->toBe(0);
    });

    it('keeps two offers of the same company and title in two cities apart', function () {
        $this->ingestor->ingest(linkedin());
        $this->ingestor->ingest(linkedin(['externalId' => '4100000009', 'url' => 'https://www.linkedin.com/comm/jobs/view/4100000009', 'location' => 'Marseille, Provence-Alpes-Côte d\'Azur, France']));

        expect(Offer::count())->toBe(2);
    });
});

describe('reposts', function () {
    it('counts an offer back with a new publication date as a repost', function () {
        $this->ingestor->ingest(franceTravail());
        $result = $this->ingestor->ingest(franceTravail(['publishedAt' => CarbonImmutable::parse('2026-12-20 10:00'), 'rawPayload' => '{"id":"DEMO3001","v":2}']));

        expect($result->outcome)->toBe(IngestOutcome::Repost)
            ->and($result->offer->fresh()->repost_count)->toBe(1)
            ->and(OfferSighting::sole()->kind)->toBe(SightingKind::Repost);
    });

    it('counts an offer back with a new identifier as a repost', function () {
        $this->ingestor->ingest(franceTravail());
        $result = $this->ingestor->ingest(franceTravail(['externalId' => 'DEMO3002', 'url' => 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO3002']));

        expect($result->outcome)->toBe(IngestOutcome::Repost)
            ->and($result->matchedBy)->toBe('fingerprint')
            ->and(Offer::count())->toBe(1);

        // The new identifier is known from now on: receiving it again is no new repost.
        expect($this->ingestor->ingest(franceTravail(['externalId' => 'DEMO3002']))->outcome)->toBe(IngestOutcome::SeenAgain)
            ->and(Offer::sole()->repost_count)->toBe(1);
    });

    it('recognises a near-identical full text even when the title and place change', function () {
        $this->ingestor->ingest(franceTravail());
        $result = $this->ingestor->ingest(franceTravail([
            'externalId' => 'DEMO3003', 'url' => null, 'title' => 'Développeur Laravel confirmé', 'location' => '75 - Paris 11e',
            'description' => str_replace('cinq ans', 'quatre ans', LONG_TEXT),
        ]));

        expect($result->outcome)->toBe(IngestOutcome::Repost)
            ->and($result->matchedBy)->toBe('text')
            ->and(Offer::count())->toBe(1)
            ->and(OfferText::count())->toBe(2);
    });

    it('reads the similarity threshold in the settings', function () {
        Setting::put(Setting::REPOST_SIMILARITY, 99);
        $this->ingestor->ingest(franceTravail());

        $result = $this->ingestor->ingest(franceTravail([
            'externalId' => 'DEMO3003', 'url' => null, 'title' => 'Développeur Laravel confirmé',
            'description' => str_replace(['cinq ans', 'quatre développeurs'], ['quatre ans', 'six développeurs'], LONG_TEXT),
        ]));

        expect($result->outcome)->toBe(IngestOutcome::Created)
            ->and(Offer::count())->toBe(2);
    });

    it('leaves a discarded offer archived when it comes back', function () {
        $offer = $this->ingestor->ingest(franceTravail())->offer;
        $offer->update(['archived_at' => now()]);

        $this->ingestor->ingest(franceTravail(['externalId' => 'DEMO3004']));

        expect($offer->fresh()->archived_at)->not->toBeNull()
            ->and($offer->fresh()->repost_count)->toBe(1);
    });
});

describe('old or recycled offers', function () {
    it('flags an offer online for too long or reposted too often', function () {
        $this->travelTo('2026-12-10 10:00');
        $old = $this->ingestor->ingest(franceTravail(['publishedAt' => CarbonImmutable::parse('2026-09-15 10:00')]))->offer;
        $fresh = $this->ingestor->ingest(franceTravail(['externalId' => 'DEMO3010', 'url' => null, 'company' => 'Taranis Data', 'description' => 'Autre offre.']))->offer;
        $reposted = $this->ingestor->ingest(franceTravail(['externalId' => 'DEMO3020', 'url' => null, 'company' => 'Glycine Conseil', 'description' => 'Encore une autre offre.']))->offer;
        $reposted->update(['repost_count' => 3]);

        expect($old->fresh()->onlineDays())->toBe(86)
            ->and($old->fresh()->isRecycled(60, 3))->toBeTrue()
            ->and($fresh->fresh()->isRecycled(60, 3))->toBeFalse()
            ->and($reposted->fresh()->isRecycled(60, 3))->toBeTrue()
            ->and(Offer::query()->recycled(60, 3)->pluck('id')->sort()->values()->all())->toBe(collect([$old->id, $reposted->id])->sort()->values()->all())
            ->and(Offer::query()->recycled(90, 4)->count())->toBe(0);
    });
});

describe('full texts', function () {
    it('adds a pasted text without replacing the older one, and keeps the most complete', function () {
        $offer = $this->ingestor->ingest(linkedin())->offer;

        expect($this->ingestor->attachText($offer, OfferTextSource::Paste, 'Texte court.'))->toBeTrue()
            ->and($this->ingestor->attachText($offer, OfferTextSource::Paste, LONG_TEXT))->toBeTrue()
            ->and($this->ingestor->attachText($offer, OfferTextSource::Paste, 'Texte court.'))->toBeFalse()
            ->and($this->ingestor->attachText($offer, OfferTextSource::Paste, '   '))->toBeFalse();

        expect($offer->texts()->pluck('content')->all())->toBe(['Texte court.', LONG_TEXT])
            ->and($offer->fresh()->description)->toBe(LONG_TEXT)
            ->and($offer->fresh()->completeness)->toBe(OfferCompleteness::Full)
            ->and($offer->fresh()->verdict)->toBeNull();
    });

    it('keeps a text that differs only by case or accents', function () {
        $offer = $this->ingestor->ingest(linkedin())->offer;
        $this->ingestor->attachText($offer, OfferTextSource::Paste, 'Développeur PHP à Paris.');

        expect($this->ingestor->attachText($offer, OfferTextSource::Paste, 'DEVELOPPEUR PHP A PARIS.'))->toBeTrue()
            ->and($offer->texts()->count())->toBe(2);
    });

    it('keeps a pasted text untouched, whitespace included', function () {
        $offer = $this->ingestor->ingest(linkedin())->offer;
        $text = "\n  Développeur PHP\r\n\r\n  - missions\t\n".str_repeat('Détail de l\'offre. ', 5000);

        $this->ingestor->attachText($offer, OfferTextSource::Paste, $text);

        expect($offer->texts()->sole()->content)->toBe($text)
            ->and($offer->fresh()->description)->toBe($text);
    });

    it('never overrides the verdict of the analysis with a filter', function () {
        $offer = $this->ingestor->ingest(franceTravail())->offer;
        $offer->update(['verdict' => Verdict::Yes, 'verdict_reason' => 'Analyse.', 'score' => 80]);

        $this->ingestor->attachText($offer, OfferTextSource::Paste, LONG_TEXT.' Contrat en freelance.');

        expect($offer->fresh()->verdict)->toBe(Verdict::Yes);
    });

    it('filters an offer again when its full text arrives', function () {
        $offer = $this->ingestor->ingest(linkedin(['location' => 'Bordeaux, Nouvelle-Aquitaine, France']))->offer;

        expect($offer->filtered_by)->toBe('location');

        $this->ingestor->attachText($offer, OfferTextSource::Paste, 'Poste en full remote, depuis toute la France.');

        expect($offer->fresh()->filtered_by)->toBeNull()
            ->and($offer->fresh()->verdict)->toBeNull();
    });
});

describe('filter parameters', function () {
    it('reads the places, the remote work and the floor of the profile', function () {
        $parameters = FilterParameters::fromProfile(app(Communes::class));

        expect($parameters->zones)->toHaveCount(2)
            ->and($parameters->zones[0]->centre->name)->toBe('Paris 16e Arrondissement')
            ->and($parameters->zones[0]->radiusKm)->toBe(10.0)
            ->and($parameters->zones[1]->department)->toBe('13')
            ->and($parameters->remoteAccepted)->toBeTrue()
            ->and($parameters->salaryFloor)->toBe(40000)
            ->and($parameters->keywords('infrastructure'))->toContain('devops')
            ->and($parameters->has('non_php_stack'))->toBeFalse();
    });

    it('completes the filters without keywords, and only them', function () {
        $filters = ExclusionFilterDefaults::complete([
            ['key' => 'infrastructure', 'rule' => 'Infra.'],
            ['key' => 'contract', 'rule' => 'Contrat.', 'keywords' => ['stage']],
            ['key' => 'custom', 'rule' => 'Règle sans paramètres.'],
        ]);

        expect($filters[0]['keywords'])->toContain('devops')
            ->and($filters[0]['exceptions'])->toBe([])
            ->and($filters[1]['keywords'])->toBe(['stage'])
            ->and($filters[1]['exceptions'])->toBe([])
            ->and($filters[2])->toBe(['key' => 'custom', 'rule' => 'Règle sans paramètres.']);
    });
});
