<?php

use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Ingestion\Filters\ExclusionFilterDefaults;
use App\Ingestion\Normalization\Fingerprint;
use App\Models\Offer;
use App\Models\OfferPayload;
use App\Models\ProfileSetting;
use App\Models\Run;
use App\Models\SearchQuery;
use App\Models\SearchResult;
use App\Models\Source;
use App\Robot\ListingDecision;
use App\Robot\RobotsTxt;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/*
 * The France Travail robot through its API (decision 0045): n8n asks for the
 * first pages, sends what it read, and gets the next pages. Fictional copies
 * of the site pages; the queue runs synchronously.
 */

beforeEach(function () {
    config(['services.n8n.api_token' => 'jeton-robot']);
    $this->travelTo(Carbon::parse('2026-12-10 11:00:00'));

    ProfileSetting::create(['key' => 'exclusion_filters', 'value' => ExclusionFilterDefaults::complete([
        ['key' => 'infrastructure', 'rule' => 'Poste centré sur l\'infrastructure.'],
        ['key' => 'non_php_stack', 'rule' => 'Stack principale autre que PHP.'],
        ['key' => 'contract', 'rule' => 'Freelance, portage, stage ou alternance.'],
        ['key' => 'location', 'rule' => 'Hors de Paris et 10 km et des Bouches-du-Rhône.'],
    ])]);
    ProfileSetting::create(['key' => 'locations', 'value' => [
        ['label' => 'Paris et 10 km', 'city' => 'Paris', 'postcode' => '75016', 'radius_km' => 10],
        ['label' => 'Région Marseille / Aix-en-Provence', 'department' => '13'],
    ]]);

    // The migration inserts the two searches of the specification: Paris and 10 km, Bouches-du-Rhône.
    $this->paris = SearchQuery::where('location_code', '75056')->sole();
    $this->run = Run::create(['trigger' => RunTrigger::Manual, 'started_at' => now(), 'status' => RunStatus::Running, 'counts' => [], 'errors' => []]);
});

function robotFixture(string $name): string
{
    return file_get_contents(dirname(__DIR__, 2)."/fixtures/france-travail/web/{$name}");
}

function sendPage(array $request, ?int $status, string $body, ?Run $run = null, ?string $error = null): TestResponse
{
    return test()->withToken('jeton-robot')->postJson('/api/france-travail/responses', [
        'run_id' => ($run ?? test()->run)->id,
        'request' => $request,
        'status' => $status,
        'body' => $body,
        'error' => $error,
    ]);
}

function firstListing(SearchQuery $query): array
{
    $requests = test()->withToken('jeton-robot')->getJson('/api/search-queries?run_id='.test()->run->id)->json('requests');

    return collect($requests)->firstWhere('search_query_id', $query->id);
}

describe('first pages', function () {
    it('gives the first result page of each active search, newest first, without keywords', function () {
        $response = test()->withToken('jeton-robot')->getJson('/api/search-queries?run_id='.$this->run->id)->assertOk();

        expect($response->json('searches'))->toHaveCount(2)
            ->and($response->json('requests'))->toHaveCount(2);

        $request = $response->json('requests.0');
        parse_str(parse_url($request['url'], PHP_URL_QUERY), $query);

        expect($request['kind'])->toBe('listing')
            ->and($request['url'])->toStartWith('https://candidat.francetravail.fr/offres/recherche?')
            ->and($query)->toMatchArray(['lieux' => '75056', 'rayon' => '10', 'domaine' => 'M18', 'typeContrat' => 'CDI,CDD', 'tri' => '1', 'emission' => '1', 'range' => '0-19'])
            ->and($query)->not->toHaveKey('motsCles')
            ->and(RobotsTxt::allows($request['url']))->toBeTrue()
            ->and($request['headers']['User-Agent'])->toStartWith('JobBrew/')
            ->and(mb_check_encoding($request['headers']['User-Agent'], 'ASCII'))->toBeTrue();

        expect($this->run->refresh()->counts['robot']['requests'])->toBe(2);
    });

    it('widens the publication period to the last successful run, two days off included', function () {
        $this->run->update(['since' => now()->subDays(2)]);

        parse_str(parse_url(firstListing($this->paris)['url'], PHP_URL_QUERY), $query);

        expect($query['emission'])->toBe('3');
    });

    it('reads nothing when the France Travail source is off', function () {
        Source::ofType(SourceType::FranceTravail)->update(['active' => false]);

        test()->withToken('jeton-robot')->getJson('/api/search-queries?run_id='.$this->run->id)->assertJson(['requests' => []]);
    });
});

describe('result pages', function () {
    it('reads the offers worth it, records the others, and asks for the next page', function () {
        $next = sendPage(firstListing($this->paris), 200, robotFixture('search-page.html'))->assertOk()->json('requests');

        expect(collect($next)->pluck('external_id')->filter()->values()->all())->toBe(['DEMOW001', 'DEMOW003', 'DEMOW005'])
            ->and(collect($next)->every(fn (array $request): bool => RobotsTxt::allows($request['url'])))->toBeTrue()
            ->and(last($next))->toMatchArray(['kind' => 'listing', 'from' => 20])
            ->and(last($next)['url'])->toContain('range=20-39');

        $decisions = SearchResult::orderBy('external_id')->pluck('decision', 'external_id')->map->value->all();

        expect($decisions)->toBe([
            'DEMOW001' => 'fetched_keyword',
            'DEMOW002' => 'skipped_filter',
            'DEMOW003' => 'fetched_title',
            'DEMOW004' => 'skipped_no_keyword',
            'DEMOW005' => 'fetched_keyword',
        ]);

        expect(SearchResult::firstWhere('external_id', 'DEMOW002')->reason)->toContain('java')
            ->and(SearchResult::firstWhere('external_id', 'DEMOW001')->reason)->toBe('Mot-clé « PHP » dans l\'intitulé ou l\'extrait.')
            ->and(SearchResult::firstWhere('external_id', 'DEMOW001')->first_run_id)->toBe($this->run->id);

        expect($this->run->refresh()->counts['robot'])->toMatchArray(['pages' => 1, 'listed' => 5, 'unknown' => 5, 'fetched' => 3, 'skipped' => 2]);
    });

    it('stops at a page that holds no unknown offer', function () {
        $request = firstListing($this->paris);
        sendPage($request, 200, robotFixture('search-page.html'));

        sendPage($request, 200, robotFixture('search-page.html'))->assertExactJson(['requests' => []]);

        expect(SearchResult::count())->toBe(5);
    });

    it('stops at the last page', function () {
        $next = sendPage(firstListing($this->paris), 200, robotFixture('search-page-last.html'))->json('requests');

        expect(collect($next)->pluck('kind')->unique()->all())->toBe(['offer']);
    });

    it('reads the offer of the site that completes an alert offer waiting for its full text (decision 0049)', function () {
        $alert = Offer::create([
            'source_id' => Source::ofType(SourceType::GmailLinkedin)->id, 'title' => 'Développeuse / Développeur Joomla', 'company' => 'Ocrelune',
            'location' => 'Paris, Île-de-France, France', 'fingerprint' => Fingerprint::of('Ocrelune', 'Développeuse / Développeur Joomla', '75056'),
            'completeness' => OfferCompleteness::Excerpt, 'verdict' => Verdict::Incomplete, 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);

        $request = collect(sendPage(firstListing($this->paris), 200, robotFixture('search-page.html'))->json('requests'))->firstWhere('external_id', 'DEMOW005');

        expect(SearchResult::firstWhere('external_id', 'DEMOW005')->decision)->toBe(ListingDecision::FetchedAlert);

        sendPage($request, 200, robotFixture('offer-DEMOW005.json'))->assertExactJson(['requests' => []]);

        $alert->refresh();

        expect($alert->completeness)->toBe(OfferCompleteness::Full)
            ->and($alert->description)->toStartWith('Ocrelune réalise les sites des associations culturelles.')
            ->and($alert->texts()->sole()->source)->toBe(OfferTextSource::Web)
            ->and(Offer::count())->toBe(1)
            ->and(OfferPayload::sole()->outcome)->toBe('duplicate');
    });

    it('records a page that could not be read as an error of the run', function (?int $status, ?string $error, string $message) {
        expect(sendPage(firstListing($this->paris), $status, '', error: $error)->json('requests'))->toBe([]);

        expect($this->run->refresh()->errors[0])->toMatchArray([
            'context' => 'France Travail, Paris et 10 km, CDI et CDD, offres 0 et suivantes',
            'message' => $message,
        ]);
    })->with([
        [503, null, 'Page de résultats non lue : HTTP 503. La suite de cette recherche sera lue au prochain passage.'],
        [null, 'getaddrinfo ENOTFOUND candidat.francetravail.fr', 'Page de résultats non lue : pas de réponse (getaddrinfo ENOTFOUND candidat.francetravail.fr). La suite de cette recherche sera lue au prochain passage.'],
    ]);

    it('resumes a search whose page could not be read at the next run', function () {
        sendPage(firstListing($this->paris), 503, '');

        expect($this->paris->refresh()->resume_since->toDateString())->toBe('2026-12-09')
            ->and($this->run->refresh()->errors[0]['message'])->toContain('sera lue au prochain passage');
    });

    it('searches from the last run that read result pages while no run succeeded', function () {
        Run::create(['trigger' => RunTrigger::Scheduled, 'started_at' => now()->subDays(2), 'finished_at' => now()->subDays(2), 'status' => RunStatus::Partial,
            'counts' => ['robot' => ['pages' => 12]], 'errors' => [['at' => now()->toIso8601String(), 'context' => 'Gmail', 'message' => 'Libellés Gmail illisibles.']]]);
        $this->run = Run::create(['trigger' => RunTrigger::CatchUp, 'started_at' => now(), 'status' => RunStatus::Running, 'counts' => [], 'errors' => []]);

        parse_str(parse_url(firstListing($this->paris)['url'], PHP_URL_QUERY), $query);

        expect($query['emission'])->toBe('3');
    });

    it('records a page whose structure changed', function () {
        sendPage(firstListing($this->paris), 200, '<html><body><h1>Nouveau site</h1></body></html>');

        expect($this->run->refresh()->errors[0]['message'])->toContain('le site a peut-être changé');
    });

    it('stops at the cap of requests per run, and decides those offers again at the next run', function () {
        config(['jobbrew.france_travail.max_requests' => 4]);
        $request = firstListing($this->paris);

        $next = sendPage($request, 200, robotFixture('search-page.html'))->json('requests');

        expect(collect($next)->pluck('kind')->all())->toBe(['offer', 'offer'])
            ->and(SearchResult::firstWhere('external_id', 'DEMOW005')->decision)->toBe(ListingDecision::SkippedCap)
            ->and($this->run->refresh()->errors[0]['message'])->toContain('Plafond de 4 requêtes atteint');

        expect($this->paris->refresh()->resume_since->toDateString())->toBe('2026-12-09');

        $later = Run::create(['trigger' => RunTrigger::Scheduled, 'started_at' => now(), 'status' => RunStatus::Running, 'counts' => [], 'errors' => []]);
        $again = sendPage($request, 200, robotFixture('search-page.html'), $later)->json('requests');

        expect(collect($again)->pluck('external_id')->filter()->values()->all())->toBe(['DEMOW005'])
            ->and(SearchResult::firstWhere('external_id', 'DEMOW005')->decision)->toBe(ListingDecision::FetchedKeyword)
            ->and($this->paris->refresh()->resume_since)->toBeNull();
    });

    it('reads a search stopped by the cap on to the date it stopped at, through known offers (two days off)', function () {
        config(['jobbrew.france_travail.max_requests' => 4]);
        $this->run->update(['since' => now()->subDays(6)]);

        sendPage(firstListing($this->paris), 200, robotFixture('search-page.html'));

        expect($this->paris->refresh()->resume_since->toDateString())->toBe('2026-12-04');

        config(['jobbrew.france_travail.max_requests' => 200]);
        $this->run = Run::create(['trigger' => RunTrigger::CatchUp, 'started_at' => now(), 'since' => now()->subDays(6), 'status' => RunStatus::Running, 'counts' => [], 'errors' => []]);

        $next = sendPage(firstListing($this->paris), 200, robotFixture('search-page.html'))->json('requests');
        $listing = collect($next)->firstWhere('kind', 'listing');

        expect($listing['from'])->toBe(20)
            ->and($this->paris->refresh()->resume_since)->not->toBeNull();

        expect(sendPage($listing, 200, robotFixture('search-page-last.html'))->json('requests'))->toHaveCount(2)
            ->and($this->paris->refresh()->resume_since)->toBeNull()
            ->and(SearchResult::count())->toBe(7);
    });

    it('ignores what arrives for a closed run', function () {
        $request = firstListing($this->paris);
        $this->run->update(['status' => RunStatus::Partial, 'finished_at' => now()]);

        sendPage($request, 200, robotFixture('search-page.html'))
            ->assertOk()
            ->assertJson(['requests' => [], 'reason' => 'Passage déjà clos : rien de plus à lire.']);

        expect(SearchResult::count())->toBe(0);
    });
});

describe('offer pages', function () {
    beforeEach(function () {
        $this->requests = collect(sendPage(firstListing($this->paris), 200, robotFixture('search-page.html'))->json('requests'))->keyBy('external_id');
    });

    it('keeps the offer page byte for byte and turns it into an offer', function () {
        $body = robotFixture('offer-DEMOW001.json');

        sendPage($this->requests['DEMOW001'], 200, $body)->assertExactJson(['requests' => []]);

        $payload = OfferPayload::sole();
        $offer = Offer::sole();

        expect($payload->payload)->toBe($body)
            ->and($payload->format)->toBe('web')
            ->and($payload->outcome)->toBe('created')
            ->and($payload->search_result_id)->toBe(SearchResult::firstWhere('external_id', 'DEMOW001')->id)
            ->and($offer->external_id)->toBe('DEMOW001')
            ->and($offer->url)->toBe('https://candidat.francetravail.fr/offres/recherche/detail/DEMOW001')
            ->and($offer->company)->toBe('Verdanix')
            ->and($offer->location)->toBe('75 - Paris 11e Arrondissement')
            ->and($offer->contract_type)->toBe('CDI')
            ->and([$offer->salary_min, $offer->salary_max])->toBe([48000, 55000])
            ->and($offer->published_at->toDateString())->toBe('2026-12-10')
            ->and($offer->raw_payload)->toBe($body)
            ->and($offer->description)->toContain("Profil : cinq ans d'expérience au moins sur PHP et Laravel.\n\nEntreprise : Verdanix, vingt personnes")
            ->and($offer->description)->toContain('Expérience : 5 An(s) (indispensable)', "Compétences :\n- Développer une application web (indispensable)\n- Concevoir une base de données")
            ->and($offer->texts()->sole()->source)->toBe(OfferTextSource::Web);

        expect($this->run->refresh()->counts['sources']['france_travail'])->toMatchArray(['received' => 1, 'new' => 1, 'pending' => 0]);
    });

    it('keeps an offer read for its title only when its full text holds a keyword', function () {
        sendPage($this->requests['DEMOW003'], 200, robotFixture('offer-DEMOW003.json'));

        expect(Offer::count())->toBe(0)
            ->and(OfferPayload::sole())->outcome->toBe('out_of_scope')
            ->and($this->run->refresh()->counts['sources']['france_travail']['out_of_scope'])->toBe(1);
    });

    it('stores nothing new when the same page comes again', function () {
        sendPage($this->requests['DEMOW001'], 200, robotFixture('offer-DEMOW001.json'));
        sendPage($this->requests['DEMOW001'], 200, robotFixture('offer-DEMOW001.json'));

        expect(OfferPayload::count())->toBe(1)->and(Offer::count())->toBe(1);
    });

    it('notes an offer removed before it was read, without an error of the run', function () {
        sendPage($this->requests['DEMOW001'], 404, '');

        expect(SearchResult::firstWhere('external_id', 'DEMOW001')->error)->toBe('Offre retirée du site avant sa lecture (HTTP 404).')
            ->and($this->run->refresh()->errors)->toBe([]);
    });

    it('records an offer page that is not the expected JSON', function () {
        sendPage($this->requests['DEMOW001'], 200, '<html>Erreur</html>');

        expect($this->run->refresh()->errors[0]['message'])->toContain('Réponse inattendue')
            ->and(OfferPayload::count())->toBe(0);
    });
});

it('refuses an unknown request kind', function () {
    sendPage(['kind' => 'autre', 'url' => 'https://exemple.fr'], 200, '')->assertUnprocessable();
});
