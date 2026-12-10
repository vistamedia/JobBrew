<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Response dossier of an offer: reading, arguments, weaknesses, letters, recommendation (step 7).
 */
#[Fillable(['offer_id', 'reading', 'arguments', 'weaknesses', 'recommendation', 'recommended_cv_version_id', 'ai_call_id'])]
class ResponseDossier extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<CvVersion, $this> */
    public function recommendedCvVersion(): BelongsTo
    {
        return $this->belongsTo(CvVersion::class, 'recommended_cv_version_id');
    }

    /** @return BelongsTo<AiCall, $this> */
    public function aiCall(): BelongsTo
    {
        return $this->belongsTo(AiCall::class);
    }

    /** @return HasMany<LetterVersion, $this> */
    public function letterVersions(): HasMany
    {
        return $this->hasMany(LetterVersion::class);
    }

    protected function casts(): array
    {
        return [
            'reading' => 'array',
            'arguments' => 'array',
            'weaknesses' => 'array',
        ];
    }
}
