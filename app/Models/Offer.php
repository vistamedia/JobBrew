<?php

namespace App\Models;

use App\Enums\OfferCompleteness;
use App\Enums\Verdict;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A job offer, kept in full and never deleted: discarding it archives it.
 *
 * raw_payload holds the France Travail JSON exactly as received, as text (decision 0033).
 */
#[Fillable([
    'source_id', 'external_id', 'url', 'canonical_url', 'fingerprint', 'text_hash',
    'title', 'company', 'location', 'contract_type', 'remote',
    'salary_text', 'salary_min', 'salary_max', 'description', 'excerpt', 'raw_payload',
    'alert_email_id', 'published_at', 'fetched_at', 'first_seen_at', 'last_seen_at', 'repost_count',
    'completeness', 'verdict', 'verdict_reason', 'score', 'analysis', 'ai_prompt_version', 'archived_at',
])]
class Offer extends Model
{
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

    /** @return HasMany<ResponseDossier, $this> */
    public function responseDossiers(): HasMany
    {
        return $this->hasMany(ResponseDossier::class);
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
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'repost_count' => 'integer',
            'score' => 'integer',
            'completeness' => OfferCompleteness::class,
            'verdict' => Verdict::class,
            'published_at' => 'datetime',
            'fetched_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }
}
