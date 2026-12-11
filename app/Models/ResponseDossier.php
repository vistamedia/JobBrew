<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Response dossier of an offer, prepared on demand by Claude (specification,
 * "Dossier de réponse"; decision 0066): reading of the offer, arguments with
 * their proofs, weaknesses, two or three letter versions, recommendation and
 * CV version. A new dossier never replaces the previous one.
 *
 * reading: {expectations: [{expectation, kind, quote}], probable_reader, reader_detail, what_matters}
 * arguments: [{id: "A1", claim, requirement: "R2", requirement_label, proofs: [{id, text}], strength}]
 * weaknesses: [{requirement: "R1"|null, requirement_label, gap, weakness, approach, advice}]
 */
#[Fillable(['offer_id', 'reading', 'arguments', 'weaknesses', 'recommendation', 'recommended_letter_version_id', 'recommended_cv_version_id', 'cv_recommendation', 'warnings', 'ai_call_id'])]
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

    /** @return BelongsTo<LetterVersion, $this> */
    public function recommendedLetterVersion(): BelongsTo
    {
        return $this->belongsTo(LetterVersion::class, 'recommended_letter_version_id');
    }

    /** @return BelongsTo<AiCall, $this> */
    public function aiCall(): BelongsTo
    {
        return $this->belongsTo(AiCall::class);
    }

    /** @return HasMany<LetterVersion, $this> */
    public function letterVersions(): HasMany
    {
        return $this->hasMany(LetterVersion::class)->orderBy('id');
    }

    /**
     * Arguments by their number (A1, A2...).
     *
     * @return array<string, array<string, mixed>>
     */
    public function argumentsById(): array
    {
        return collect($this->arguments ?? [])->keyBy('id')->all();
    }

    protected function casts(): array
    {
        return [
            'reading' => 'array',
            'arguments' => 'array',
            'weaknesses' => 'array',
            'warnings' => 'array',
        ];
    }
}
