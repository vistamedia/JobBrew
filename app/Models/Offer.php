<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\DossierStatus;
use App\Enums\OfferCompleteness;
use App\Enums\Verdict;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A job offer, kept in full and never deleted: discarding it archives it.
 *
 * raw_payload holds the France Travail JSON exactly as received, as text (decision 0033).
 * An offer is "old or recycled" when it has been online for too long or reposted
 * too often (thresholds in the settings, decision 0040): a badge, never a verdict.
 *
 * A full offer that passes the filters waits for its AI analysis
 * (analysis_status "pending"); the analysis gives the verdict, the score and
 * the table of gaps (analysis, decision 0056).
 *
 * A "Oui" or "Peut-être" offer gets response dossiers on demand; the work in
 * progress or failed is noted in dossier_status and dossier_task (decision 0067).
 */
#[Fillable([
    'source_id', 'external_id', 'url', 'canonical_url', 'fingerprint', 'text_hash',
    'title', 'company', 'location', 'latitude', 'longitude', 'contract_type', 'remote',
    'salary_text', 'salary_min', 'salary_max', 'description', 'excerpt', 'raw_payload',
    'alert_email_id', 'published_at', 'fetched_at', 'first_seen_at', 'last_seen_at', 'repost_count',
    'completeness', 'verdict', 'verdict_reason', 'filtered_by', 'score', 'analysis', 'ai_prompt_version', 'archived_at',
    'analysis_status', 'analysis_error', 'analysis_ai_call_id', 'analyzed_at',
    'dossier_status', 'dossier_task', 'dossier_error',
])]
class Offer extends Model
{
    /**
     * First known date of the offer: its publication, or the first time it was seen.
     */
    public function onlineSince(): ?CarbonInterface
    {
        $dates = array_filter([$this->published_at, $this->first_seen_at]);

        return $dates === [] ? null : min($dates);
    }

    /**
     * Days between the first known date and the last time the offer was seen.
     */
    public function onlineDays(): ?int
    {
        $since = $this->onlineSince();

        return $since === null ? null : (int) $since->copy()->startOfDay()->diffInDays(($this->last_seen_at ?? now())->copy()->startOfDay());
    }

    public function isRecycled(int $days, int $reposts): bool
    {
        return $this->repost_count >= $reposts || ($this->onlineDays() ?? 0) > $days;
    }

    /**
     * Offers online for more than $days days or reposted $reposts times or more.
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeRecycled(Builder $query, int $days, int $reposts): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('repost_count', '>=', $reposts)
            ->orWhereRaw(
                'DATEDIFF(COALESCE(last_seen_at, NOW()), LEAST(COALESCE(published_at, first_seen_at), COALESCE(first_seen_at, published_at))) > ?',
                [$days],
            ));
    }

    /**
     * Names of every source where the offer was seen, the first one included.
     * Needs the "source" and "sightings.source" relations loaded.
     *
     * @return list<string>
     */
    public function sourceNames(): array
    {
        return collect([$this->source])
            ->merge($this->sightings->map(fn (OfferSighting $sighting): Source => $sighting->source))
            ->map(fn (Source $source): string => $source->name)
            ->unique()
            ->values()
            ->all();
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /** @return BelongsTo<AlertEmail, $this> */
    public function alertEmail(): BelongsTo
    {
        return $this->belongsTo(AlertEmail::class);
    }

    /** @return HasMany<OfferSighting, $this> */
    public function sightings(): HasMany
    {
        return $this->hasMany(OfferSighting::class);
    }

    /** @return HasMany<OfferText, $this> */
    public function texts(): HasMany
    {
        return $this->hasMany(OfferText::class);
    }

    /** @return HasMany<OfferPayload, $this> */
    public function payloads(): HasMany
    {
        return $this->hasMany(OfferPayload::class);
    }

    /** @return HasMany<ResponseDossier, $this> */
    public function responseDossiers(): HasMany
    {
        return $this->hasMany(ResponseDossier::class);
    }

    /**
     * Whether a response dossier can be asked for: a "Oui" or "Peut-être"
     * offer, analysed, not discarded (specification, "Dossier de réponse").
     */
    public function canHaveDossier(): bool
    {
        return in_array($this->verdict, [Verdict::Yes, Verdict::Maybe], true)
            && $this->archived_at === null
            && ($this->analysis['requirements'] ?? []) !== [];
    }

    /** @return BelongsTo<AiCall, $this> */
    public function analysisCall(): BelongsTo
    {
        return $this->belongsTo(AiCall::class, 'analysis_ai_call_id');
    }

    /** @return HasMany<AiCall, $this> */
    public function aiCalls(): HasMany
    {
        return $this->hasMany(AiCall::class);
    }

    /** @return HasOne<Application, $this> */
    public function application(): HasOne
    {
        return $this->hasOne(Application::class);
    }

    protected function casts(): array
    {
        return [
            'analysis' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'repost_count' => 'integer',
            'score' => 'integer',
            'completeness' => OfferCompleteness::class,
            'verdict' => Verdict::class,
            'analysis_status' => AnalysisStatus::class,
            'analyzed_at' => 'datetime',
            'dossier_status' => DossierStatus::class,
            'dossier_task' => 'array',
            'published_at' => 'datetime',
            'fetched_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }
}
