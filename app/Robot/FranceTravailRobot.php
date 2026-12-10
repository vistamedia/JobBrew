<?php

namespace App\Robot;

use App\Enums\OfferCompleteness;
use App\Enums\SourceType;
use App\Ingestion\Filters\ExclusionFilters;
use App\Ingestion\Filters\FilterParameters;
use App\Ingestion\Geo\Communes;
use App\Ingestion\Normalization\Fingerprint;
use App\Ingestion\Normalization\Text;
use App\Jobs\ProcessOfferPayload;
use App\Models\Offer;
use App\Models\OfferPayload;
use App\Models\OfferSighting;
use App\Models\Run;
use App\Models\SearchQuery;
use App\Models\SearchResult;
use App\Models\Source;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use JsonException;

/**
 * The France Travail robot (decision 0045): Laravel chooses each page, n8n reads it.
 *
 * 1. GET /api/search-queries gives the first result page of each active search.
 * 2. n8n reads it and sends it to POST /api/france-travail/responses, which
 *    answers with the next requests: the offer pages worth reading, and the
 *    next result page while the page held offers never seen before.
 * 3. Each offer page (JSON) is kept byte for byte, then processed on the queue
 *    like an offer of the API.
 *
 * The robot never searches by keywords (robots.txt closes it): keywords and
 * broad title words choose the offers to read; the exclusion filters skip
 * the others from their title, contract and place alone.
 */
final class FranceTravailRobot
{
    public const string LISTING = 'listing';

    public const string OFFER = 'offer';

    /** Publication periods the site accepts ("emission" parameter), in days. */
    private const array PERIODS = [1, 3, 7, 14, 31];

    public function __construct(
        private readonly Communes $communes,
        private readonly ExclusionFilters $filters,
    ) {}

    /**
     * First result page of each active search; none when the source is off.
     *
     * @return list<array<string, mixed>>
     */
    public function firstRequests(Run $run): array
    {
        if (! Source::ofType(SourceType::FranceTravail)->active) {
            return [];
        }

        $requests = SearchQuery::query()->where('active', true)->orderBy('id')->get()
            ->map(fn (SearchQuery $query): array => $this->listingRequest($run, $query, 0))
            ->all();

        $this->count($run, ['requests' => count($requests)]);

        return $requests;
    }

    /**
     * Handles what n8n read for a request, and returns the next requests.
     *
     * @param  array<string, mixed>  $request  the request as given, sent back by n8n
     * @return list<array<string, mixed>>
     */
    public function handle(Run $run, array $request, ?int $status, string $body, ?string $error = null): array
    {
        return match ($request['kind'] ?? null) {
            self::LISTING => $this->handleListing($run, $request, $status, $body, $error),
            self::OFFER => $this->handleOffer($run, $request, $status, $body, $error),
            default => throw new InvalidArgumentException('Requête du robot inconnue : « kind » vaut listing ou offer.'),
        };
    }

    /**
     * Address of a result page: domain, place, radius, contracts, newest first.
     */
    public function listingUrl(SearchQuery $query, int $from, ?CarbonImmutable $since, ?CarbonImmutable $now = null): string
    {
        $size = (int) config('jobbrew.france_travail.page_size', 20);
        $parameters = array_filter([
            'lieux' => $query->location_code,
            'rayon' => $query->isCommune() && $query->radius_km !== null ? $query->radius_km : null,
            'domaine' => $query->domain,
            'typeContrat' => implode(',', $query->contracts ?? []),
            'emission' => $this->period($since, $now ?? CarbonImmutable::now()),
            'offresPartenaires' => 'true',
            'tri' => 1,
            'range' => $from.'-'.($from + $size - 1),
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        $url = $this->site().'/offres/recherche?'.str_replace('%2C', ',', http_build_query($parameters));

        return self::allowed($url);
    }

    public function offerUrl(string $externalId): string
    {
        return self::allowed($this->site().'/api-descriptifoffre/offre/'.rawurlencode($externalId));
    }

    /**
     * @param  array<string, mixed>  $request
     * @return list<array<string, mixed>>
     */
    private function handleListing(Run $run, array $request, ?int $status, string $body, ?string $error): array
    {
        $query = SearchQuery::query()->find((int) ($request['search_query_id'] ?? 0));

        if ($query === null) {
            throw new InvalidArgumentException('Recherche France Travail inconnue.');
        }

        $from = (int) ($request['from'] ?? 0);
        $context = "France Travail, {$query->label()}, offres {$from} et suivantes";

        if ($status !== 200 || $error !== null) {
            $this->resumeLater($run, $query);
            $run->recordError($context, 'Page de résultats non lue : '.self::failure($status, $error).' La suite de cette recherche sera lue au prochain passage.');

            return [];
        }

        try {
            $page = SearchResultsPage::parse($body);
        } catch (InvalidArgumentException $exception) {
            $this->resumeLater($run, $query);
            $run->recordError($context, $exception->getMessage());

            return [];
        }

        $source = Source::ofType(SourceType::FranceTravail);
        $parameters = $this->filters->parameters();
        $available = $this->available($run);
        $toFetch = [];
        $unknown = 0;
        $skipped = 0;

        foreach ($page->offers as $listed) {
            $result = SearchResult::query()->where('source_id', $source->id)->where('external_id', $listed->externalId)->first();

            if ($result !== null && $result->decision !== ListingDecision::SkippedCap) {
                $result->update(['last_seen_at' => now()]);

                continue;
            }

            $unknown++;
            [$decision, $reason] = $this->decide($listed, $query, $parameters);

            if ($decision->fetches() && count($toFetch) >= $available) {
                [$decision, $reason] = [ListingDecision::SkippedCap, 'Plafond de requêtes du passage atteint : décidée de nouveau au prochain passage.'];
            }

            $attributes = [
                'search_query_id' => $query->id,
                'title' => mb_substr($listed->title, 0, 255),
                'company' => $listed->company === null ? null : mb_substr($listed->company, 0, 255),
                'location' => $listed->location === null ? null : mb_substr($listed->location, 0, 255),
                'contract' => $listed->contract === null ? null : mb_substr($listed->contract, 0, 64),
                'excerpt' => $listed->excerpt,
                'published_label' => $listed->publishedLabel === null ? null : mb_substr($listed->publishedLabel, 0, 64),
                'published_on' => $listed->publishedOn,
                'decision' => $decision,
                'reason' => mb_substr($reason, 0, 255),
                'last_seen_at' => now(),
                'fetched_at' => $decision->fetches() ? now() : null,
            ];

            if ($result === null) {
                $result = SearchResult::query()->create([
                    ...$attributes,
                    'source_id' => $source->id,
                    'external_id' => $listed->externalId,
                    'first_run_id' => $run->id,
                    'first_seen_at' => now(),
                ]);
            } else {
                $result->update($attributes);
            }

            if ($decision->fetches()) {
                $toFetch[] = $this->offerRequest($result, $query);
            } else {
                $skipped++;
            }
        }

        $next = $toFetch;
        $size = (int) config('jobbrew.france_travail.page_size', 20);
        $resumeSince = $query->resume_since?->toImmutable()->startOfDay();
        $oldest = collect($page->offers)->map(fn (ListedOffer $listed): ?CarbonImmutable => $listed->publishedOn)->filter()->min();
        $listHasMore = $page->hasMore && $from + $size < $page->total;

        // Normally the reading stops at a page without unknown offers. A search stopped
        // by the cap reads on, through known offers, back to the date it stopped at.
        $more = $resumeSince === null
            ? $listHasMore && $unknown > 0
            : $listHasMore && ($oldest === null || $oldest->greaterThanOrEqualTo($resumeSince));

        if ($more && count($toFetch) < $available) {
            $next[] = $this->listingRequest($run, $query, $from + $size);
        } elseif ($more) {
            $this->resumeLater($run, $query);
            $run->recordError($context, 'Plafond de '.config('jobbrew.france_travail.max_requests').' requêtes atteint : la suite de cette recherche sera lue au prochain passage.');
        } elseif ($resumeSince !== null) {
            $query->update(['resume_since' => null]);
        }

        $this->count($run, [
            'pages' => 1,
            'listed' => count($page->offers),
            'unknown' => $unknown,
            'fetched' => count($toFetch),
            'skipped' => $skipped,
            'requests' => count($next),
        ]);

        return $next;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return list<array<string, mixed>>
     */
    private function handleOffer(Run $run, array $request, ?int $status, string $body, ?string $error): array
    {
        $result = SearchResult::query()->find((int) ($request['search_result_id'] ?? 0));
        $id = (string) ($request['external_id'] ?? $result?->external_id ?? '?');
        $context = "France Travail, offre {$id}";

        if (in_array($status, [204, 404, 410], true)) {
            $result?->update(['error' => "Offre retirée du site avant sa lecture (HTTP {$status})."]);

            return [];
        }

        if ($status !== 200 || $error !== null) {
            $message = 'Page de l\'offre non lue : '.self::failure($status, $error);
            $result?->update(['error' => $message]);
            $run->recordError($context, $message);

            return [];
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $data = null;
        }

        if (! is_array($data) || blank($data['referenceOffre'] ?? null)) {
            $message = 'Réponse inattendue pour la page de l\'offre (le site a peut-être changé).';
            $result?->update(['error' => $message]);
            $run->recordError($context, $message);

            return [];
        }

        $payload = OfferPayload::query()->createOrFirst(['payload_hash' => hash('sha256', $body)], [
            'source_id' => Source::ofType(SourceType::FranceTravail)->id,
            'external_id' => (string) $data['referenceOffre'],
            'format' => OfferPayload::FORMAT_WEB,
            'payload' => $body,
            'run_id' => $run->id,
            'search_result_id' => $result?->id,
            'received_at' => now(),
        ]);

        $result?->update(['error' => null]);

        if ($payload->processed_at === null) {
            ProcessOfferPayload::dispatch($payload);
        }

        return [];
    }

    /**
     * Whether the full page of a listed offer is worth reading, and why.
     *
     * @return array{0: ListingDecision, 1: string}
     */
    private function decide(ListedOffer $listed, SearchQuery $query, FilterParameters $parameters): array
    {
        $source = Source::ofType(SourceType::FranceTravail);
        $known = Offer::query()->where('source_id', $source->id)->where('external_id', $listed->externalId)->first()
            ?? OfferSighting::query()->with('offer')->where('source_id', $source->id)->where('external_id', $listed->externalId)->first()?->offer;

        if ($known !== null) {
            return [ListingDecision::SkippedKnown, "Déjà connue : offre n° {$known->id}."];
        }

        $commune = $this->communes->locate($listed->location);
        $fingerprint = Fingerprint::of($listed->company, $listed->title, $commune?->insee ?? Text::fold(explode(',', (string) $listed->location)[0]));
        $same = $fingerprint === null ? null : Offer::query()->where('fingerprint', $fingerprint)->oldest('id')->first();

        if ($same !== null && $same->completeness === OfferCompleteness::Excerpt && $same->archived_at === null) {
            return [ListingDecision::FetchedAlert, "Même entreprise, intitulé et ville que l'offre d'alerte n° {$same->id}, qui attend son texte complet."];
        }

        if ($same !== null) {
            return [ListingDecision::SkippedKnown, "Déjà connue : offre n° {$same->id} (même entreprise, intitulé et ville)."];
        }

        $draft = new Offer([
            'title' => $listed->title,
            'company' => $listed->company,
            'location' => $listed->location,
            'latitude' => $commune?->latitude,
            'longitude' => $commune?->longitude,
            'contract_type' => $listed->contract,
            'remote' => null,
            'salary_text' => null,
            'salary_min' => null,
            'salary_max' => null,
            'description' => null,
            'excerpt' => $listed->excerpt,
        ]);
        $hit = $this->filters->evaluate($draft, $parameters);

        if ($hit !== null) {
            return [ListingDecision::SkippedFilter, $hit->reason()];
        }

        $keyword = Text::firstPhrase($listed->title.' '.$listed->excerpt, $query->keywords ?? []);

        if ($keyword !== null) {
            return [ListingDecision::FetchedKeyword, "Mot-clé « {$keyword} » dans l'intitulé ou l'extrait."];
        }

        $word = Text::firstPhrase($listed->title, $query->title_words ?? []);

        if ($word !== null) {
            return [ListingDecision::FetchedTitle, "Intitulé avec « {$word} » : mots-clés cherchés dans le texte complet."];
        }

        return [ListingDecision::SkippedNoKeyword, 'Aucun mot-clé dans l\'intitulé ni l\'extrait.'];
    }

    /**
     * @return array<string, mixed>
     */
    private function listingRequest(Run $run, SearchQuery $query, int $from): array
    {
        $size = (int) config('jobbrew.france_travail.page_size', 20);

        return [
            'kind' => self::LISTING,
            'url' => $this->listingUrl($query, $from, $this->oldestDate($this->windowStart($run), $query->resume_since?->toImmutable())),
            'headers' => $this->headers('text/html'),
            'search_query_id' => $query->id,
            'from' => $from,
            'label' => "{$query->label()} : offres ".($from + 1).' à '.($from + $size),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function offerRequest(SearchResult $result, SearchQuery $query): array
    {
        return [
            'kind' => self::OFFER,
            'url' => $this->offerUrl($result->external_id),
            'headers' => $this->headers('application/json'),
            'search_query_id' => $query->id,
            'search_result_id' => $result->id,
            'external_id' => $result->external_id,
            'label' => "Offre {$result->external_id} : {$result->title}",
        ];
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $accept): array
    {
        return [
            'User-Agent' => (string) config('jobbrew.france_travail.user_agent'),
            'Accept' => $accept,
            'Accept-Language' => 'fr-FR,fr;q=0.9',
        ];
    }

    /**
     * Smallest publication period of the site that covers the time since the last successful run, plus a day.
     */
    private function period(?CarbonImmutable $since, CarbonImmutable $now): int
    {
        if ($since === null) {
            return self::PERIODS[0];
        }

        $days = (int) ceil(max(0, $since->diffInSeconds($now)) / 86400) + 1;

        foreach (self::PERIODS as $period) {
            if ($period >= $days) {
                return $period;
            }
        }

        return self::PERIODS[array_key_last(self::PERIODS)];
    }

    /**
     * Start of the period the robot searches: the last successful run, or, while
     * no run succeeded (Gmail not connected yet, for instance), the last run in
     * which the robot read result pages; the last 24 hours for the very first one.
     */
    private function windowStart(Run $run): ?CarbonImmutable
    {
        if ($run->since !== null) {
            return $run->since->toImmutable();
        }

        $previous = Run::query()
            ->where('id', '<', $run->id)
            ->whereNotNull('finished_at')
            ->where('counts->robot->pages', '>', 0)
            ->latest('started_at')
            ->first();

        return $previous?->started_at?->toImmutable();
    }

    /**
     * A search stopped before its end (cap, page not read) resumes at the next run, back to this date.
     */
    private function resumeLater(Run $run, SearchQuery $query): void
    {
        $query->update(['resume_since' => $query->resume_since ?? $this->windowStart($run) ?? now()->subDay()]);
    }

    /**
     * Older of the start of the run's search and the date an unfinished search resumes from.
     */
    private function oldestDate(?CarbonImmutable $since, ?CarbonImmutable $resumeSince): ?CarbonImmutable
    {
        if ($since === null || $resumeSince === null) {
            return $resumeSince ?? $since;
        }

        return $since->lessThan($resumeSince) ? $since : $resumeSince;
    }

    /**
     * Requests the run may still make.
     */
    private function available(Run $run): int
    {
        return max(0, (int) config('jobbrew.france_travail.max_requests', 200) - (int) ($run->counts['robot']['requests'] ?? 0));
    }

    /**
     * @param  array<string, int>  $increments
     */
    private function count(Run $run, array $increments): void
    {
        $run->updateCounts(function (array $counts) use ($increments): array {
            $robot = $counts['robot'] ?? [];

            foreach ($increments as $key => $increment) {
                $robot[$key] = (int) ($robot[$key] ?? 0) + $increment;
            }

            $counts['robot'] = $robot;

            return $counts;
        });
    }

    private function site(): string
    {
        return rtrim((string) config('jobbrew.france_travail.site_url'), '/');
    }

    private static function allowed(string $url): string
    {
        if (! RobotsTxt::allows($url)) {
            throw new InvalidArgumentException("Adresse fermée aux robots par robots.txt : {$url}");
        }

        return $url;
    }

    private static function failure(?int $status, ?string $error): string
    {
        return trim(($status !== null ? "HTTP {$status}" : 'pas de réponse').($error !== null && $error !== '' ? " ({$error})" : '').'.');
    }
}
