<?php

namespace App\Ingestion;

use App\Enums\AnalysisStatus;
use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\SightingKind;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Ingestion\Filters\ExclusionFilters;
use App\Ingestion\Geo\Communes;
use App\Ingestion\Normalization\Fingerprint;
use App\Ingestion\Normalization\SalaryParser;
use App\Ingestion\Normalization\Text;
use App\Ingestion\Normalization\TextSimilarity;
use App\Ingestion\Normalization\UrlCanonicalizer;
use App\Jobs\AnalyzeOffer;
use App\Models\Offer;
use App\Models\OfferSighting;
use App\Models\OfferText;
use App\Models\Setting;
use App\Models\Source;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Turns an incoming offer into an offer, or into a new sighting of a known one.
 *
 * 1. Normalisation: canonical link, salary range, place, fingerprint.
 * 2. Deduplication: same identifier at the source, same canonical link, same
 *    fingerprint, or a near-identical full text (decision 0040).
 * 3. A known offer gets a sighting (duplicate or repost) and the missing
 *    information; a new full text is added, never replacing an older one.
 * 4. Exclusion filters: the first one triggered gives the "no" verdict; an
 *    excerpt that passes is "to complete"; a full offer is queued for the AI
 *    analysis (decision 0058).
 */
final class OfferIngestor
{
    /** Columns filled on a known offer when it does not have them yet. */
    private const array GAP_COLUMNS = [
        'url', 'canonical_url', 'company', 'location', 'latitude', 'longitude', 'contract_type', 'remote',
        'salary_text', 'salary_min', 'salary_max', 'excerpt', 'published_at', 'raw_payload', 'alert_email_id',
    ];

    public function __construct(
        private readonly Communes $communes,
        private readonly ExclusionFilters $filters,
    ) {}

    public function ingest(IncomingOffer $incoming, ?CarbonInterface $seenAt = null): IngestResult
    {
        $seenAt ??= now();
        $source = Source::ofType($incoming->source);
        $facts = $this->normalize($incoming);

        return DB::transaction(function () use ($incoming, $source, $facts, $seenAt): IngestResult {
            $match = $this->findMatch($source, $incoming, $facts);

            if ($match === null) {
                return new IngestResult(IngestOutcome::Created, $this->create($source, $incoming, $facts, $seenAt));
            }

            return $this->recordSighting($match, $source, $incoming, $facts, $seenAt);
        });
    }

    /**
     * Adds a full text to an offer, never replacing an older one; the offer's
     * description becomes the most complete text. Returns false for a text
     * already known or empty.
     */
    public function attachText(Offer $offer, OfferTextSource $source, string $content, ?CarbonInterface $capturedAt = null): bool
    {
        // Binary comparison: the collation would take a text that differs by case or accents for the same.
        if (trim($content) === '' || $offer->texts()->whereRaw('content = BINARY ?', [$content])->exists()) {
            return false;
        }

        OfferText::query()->create([
            'offer_id' => $offer->id,
            'source' => $source,
            'content' => $content,
            'captured_at' => $capturedAt ?? now(),
        ]);

        $description = (string) $offer->texts()->orderByRaw('CHAR_LENGTH(content) DESC')->orderByDesc('id')->value('content');

        $offer->fill([
            'description' => $description,
            'text_hash' => TextSimilarity::hash($description),
            'completeness' => OfferCompleteness::Full,
        ]);

        $this->applyFilters($offer, newText: true);

        return true;
    }

    /**
     * Applies the exclusion filters, unless the offer already has a verdict
     * from the analysis: a filter verdict, "to complete" or no verdict can change.
     *
     * A full offer that passes every filter is queued for the AI analysis, once:
     * a failed analysis is tried again by itself only when a new text arrives
     * ($newText); otherwise "Relancer l'analyse" does it (decision 0058).
     */
    public function applyFilters(Offer $offer, bool $newText = false): void
    {
        if ($offer->verdict !== null && $offer->verdict !== Verdict::Incomplete && $offer->filtered_by === null) {
            $offer->save();

            return;
        }

        $hit = $this->filters->evaluate($offer);

        if ($hit !== null) {
            $offer->fill(['verdict' => Verdict::No, 'verdict_reason' => $hit->reason(), 'filtered_by' => $hit->key, 'analysis_status' => null]);
        } elseif ($offer->completeness === OfferCompleteness::Excerpt) {
            $offer->fill([
                'verdict' => Verdict::Incomplete,
                'verdict_reason' => 'Extrait d\'alerte seulement : collez le texte complet de l\'offre pour lancer l\'analyse.',
                'filtered_by' => null,
                'analysis_status' => null,
            ]);
        } else {
            // Full offer that passes every filter: it waits for the AI analysis.
            $failed = $offer->analysis_status === AnalysisStatus::Failed && ! $newText;
            $offer->fill([
                'verdict' => null,
                'verdict_reason' => null,
                'filtered_by' => null,
                'analysis_status' => $failed ? AnalysisStatus::Failed : AnalysisStatus::Pending,
                'analysis_error' => $failed ? $offer->analysis_error : null,
            ]);
        }

        $offer->save();

        if ($offer->analysis_status === AnalysisStatus::Pending && $offer->archived_at === null) {
            AnalyzeOffer::dispatch($offer->id)->afterCommit();
        }
    }

    /**
     * @return array{canonical_url: ?string, fingerprint: ?string, latitude: ?float, longitude: ?float, salary_min: ?int, salary_max: ?int}
     */
    private function normalize(IncomingOffer $incoming): array
    {
        $commune = $this->communes->locate($incoming->location);
        $cityKey = $commune?->insee ?? Text::fold(explode(',', (string) $incoming->location)[0]);

        $salary = $incoming->salaryMin !== null || $incoming->salaryMax !== null
            ? ['min' => $incoming->salaryMin, 'max' => $incoming->salaryMax]
            : SalaryParser::parse($incoming->salaryText);

        return [
            'canonical_url' => UrlCanonicalizer::canonical($incoming->url),
            'fingerprint' => Fingerprint::of($incoming->company, $incoming->title, $cityKey),
            'latitude' => $incoming->latitude ?? $commune?->latitude,
            'longitude' => $incoming->longitude ?? $commune?->longitude,
            'salary_min' => $salary['min'],
            'salary_max' => $salary['max'],
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array{offer: Offer, by: string, published_at: ?CarbonInterface}|null
     */
    private function findMatch(Source $source, IncomingOffer $incoming, array $facts): ?array
    {
        if ($incoming->externalId !== null) {
            $offer = Offer::query()->where('source_id', $source->id)->where('external_id', $incoming->externalId)->first();

            if ($offer !== null) {
                return ['offer' => $offer, 'by' => 'external_id', 'published_at' => $offer->published_at];
            }

            $sighting = OfferSighting::query()->with('offer')
                ->where('source_id', $source->id)->where('external_id', $incoming->externalId)
                ->latest('seen_at')->first();

            if ($sighting !== null) {
                return ['offer' => $sighting->offer, 'by' => 'external_id', 'published_at' => $sighting->published_at];
            }
        }

        if ($facts['canonical_url'] !== null) {
            $offer = Offer::query()->where('canonical_url', $facts['canonical_url'])->oldest('id')->first()
                ?? OfferSighting::query()->with('offer')->where('canonical_url', $facts['canonical_url'])->oldest('id')->first()?->offer;

            if ($offer !== null) {
                return ['offer' => $offer, 'by' => 'url', 'published_at' => null];
            }
        }

        if ($facts['fingerprint'] !== null) {
            $offer = Offer::query()->where('fingerprint', $facts['fingerprint'])->oldest('id')->first();

            if ($offer !== null) {
                return ['offer' => $offer, 'by' => 'fingerprint', 'published_at' => null];
            }
        }

        if ($incoming->description !== null) {
            $offer = $this->similarOffer($incoming->description);

            if ($offer !== null) {
                return ['offer' => $offer, 'by' => 'text', 'published_at' => null];
            }
        }

        return null;
    }

    /**
     * Known offer whose full text is at least as similar as the threshold of the settings.
     */
    private function similarOffer(string $description): ?Offer
    {
        $hash = TextSimilarity::hash($description);
        $exact = $hash === null ? null : Offer::query()->where('text_hash', $hash)->oldest('id')->first();

        if ($exact !== null) {
            return $exact;
        }

        $threshold = Setting::integer(Setting::REPOST_SIMILARITY, 90) / 100;
        $length = mb_strlen($description);

        // Texts whose length alone keeps them below the threshold are not compared.
        $ratio = $threshold / (2 - $threshold);
        $best = null;
        $bestScore = $threshold;

        Offer::query()
            ->whereNotNull('description')
            ->whereRaw('CHAR_LENGTH(description) BETWEEN ? AND ?', [(int) floor($length * $ratio * 0.9), (int) ceil($length / ($ratio * 0.9))])
            ->select(['id', 'description'])
            ->orderBy('id')
            ->chunk(100, function ($offers) use ($description, &$best, &$bestScore): void {
                foreach ($offers as $offer) {
                    $score = TextSimilarity::ratio($description, $offer->description);

                    if ($score >= $bestScore) {
                        $best = $offer->id;
                        $bestScore = $score;
                    }
                }
            });

        return $best === null ? null : Offer::query()->find($best);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function create(Source $source, IncomingOffer $incoming, array $facts, CarbonInterface $seenAt): Offer
    {
        $offer = Offer::query()->create([
            'source_id' => $source->id,
            'external_id' => $incoming->externalId,
            'url' => $incoming->url,
            'canonical_url' => $facts['canonical_url'],
            'fingerprint' => $facts['fingerprint'],
            'title' => $incoming->title,
            'company' => $incoming->company,
            'location' => $incoming->location,
            'latitude' => $facts['latitude'],
            'longitude' => $facts['longitude'],
            'contract_type' => $incoming->contractType,
            'remote' => $incoming->remote,
            'salary_text' => $incoming->salaryText,
            'salary_min' => $facts['salary_min'],
            'salary_max' => $facts['salary_max'],
            'excerpt' => $incoming->excerpt,
            'raw_payload' => $incoming->rawPayload,
            'alert_email_id' => $incoming->alertEmailId,
            'published_at' => $incoming->publishedAt,
            'fetched_at' => $seenAt,
            'first_seen_at' => $seenAt,
            'last_seen_at' => $seenAt,
            'repost_count' => 0,
            'completeness' => OfferCompleteness::Excerpt,
        ]);

        if ($incoming->description === null || ! $this->attachText($offer, $this->textSource($incoming), $incoming->description, $seenAt)) {
            $this->applyFilters($offer);
        }

        return $offer;
    }

    /**
     * @param  array{offer: Offer, by: string, published_at: ?CarbonInterface}  $match
     * @param  array<string, mixed>  $facts
     */
    private function recordSighting(array $match, Source $source, IncomingOffer $incoming, array $facts, CarbonInterface $seenAt): IngestResult
    {
        $offer = $match['offer'];
        $seenAtSource = $offer->source_id === $source->id
            || $offer->sightings()->where('source_id', $source->id)->exists();
        $newDate = $incoming->publishedAt !== null && $match['published_at'] !== null
            && ! $incoming->publishedAt->equalTo($match['published_at']);
        $sameAppearance = ! $newDate && (
            $match['by'] === 'external_id'
            || ($match['by'] === 'url' && $seenAtSource && $incoming->externalId === null)
        );

        $outcome = match (true) {
            $sameAppearance => IngestOutcome::SeenAgain,
            $seenAtSource => IngestOutcome::Repost,
            default => IngestOutcome::Duplicate,
        };

        if ($outcome !== IngestOutcome::SeenAgain) {
            OfferSighting::query()->create([
                'offer_id' => $offer->id,
                'source_id' => $source->id,
                'external_id' => $incoming->externalId,
                'url' => $incoming->url,
                'canonical_url' => $facts['canonical_url'],
                'kind' => $outcome === IngestOutcome::Repost ? SightingKind::Repost : SightingKind::Duplicate,
                'published_at' => $incoming->publishedAt,
                'seen_at' => $seenAt,
            ]);
        }

        if ($outcome === IngestOutcome::Repost) {
            $offer->repost_count++;
        }

        $offer->first_seen_at = $offer->first_seen_at === null ? $seenAt : min($offer->first_seen_at, $seenAt);
        $offer->last_seen_at = $offer->last_seen_at === null ? $seenAt : max($offer->last_seen_at, $seenAt);

        $values = array_merge([
            'url' => $incoming->url,
            'company' => $incoming->company,
            'location' => $incoming->location,
            'contract_type' => $incoming->contractType,
            'remote' => $incoming->remote,
            'salary_text' => $incoming->salaryText,
            'excerpt' => $incoming->excerpt,
            'published_at' => $incoming->publishedAt,
            'raw_payload' => $incoming->rawPayload,
            'alert_email_id' => $incoming->alertEmailId,
        ], array_intersect_key($facts, array_flip(['canonical_url', 'latitude', 'longitude', 'salary_min', 'salary_max'])));

        foreach (self::GAP_COLUMNS as $column) {
            if ($offer->{$column} === null && ($values[$column] ?? null) !== null) {
                $offer->{$column} = $values[$column];
            }
        }

        if ($offer->fingerprint === null) {
            $commune = $this->communes->locate($offer->location);
            $offer->fingerprint = Fingerprint::of($offer->company, $offer->title, $commune?->insee ?? Text::fold(explode(',', (string) $offer->location)[0]));
        }

        if ($incoming->description === null || ! $this->attachText($offer, $this->textSource($incoming), $incoming->description, $seenAt)) {
            $this->applyFilters($offer);
        }

        return new IngestResult($outcome, $offer, $match['by']);
    }

    private function textSource(IncomingOffer $incoming): OfferTextSource
    {
        return $incoming->descriptionSource ?? match ($incoming->source) {
            SourceType::FranceTravail => OfferTextSource::Api,
            SourceType::Manual => OfferTextSource::Paste,
            default => OfferTextSource::Email,
        };
    }
}
