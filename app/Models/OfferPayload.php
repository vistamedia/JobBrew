<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An offer received from France Travail, kept byte for byte: from the API
 * (decision 0037) or from the JSON loaded by the offer page of the site
 * (decision 0045). One row per distinct payload: receiving the same one again
 * stores nothing.
 */
#[Fillable(['source_id', 'external_id', 'format', 'payload', 'payload_hash', 'run_id', 'search_result_id', 'offer_id', 'received_at', 'processed_at', 'outcome', 'error'])]
class OfferPayload extends Model
{
    /** Payload of the API "Offres d'emploi" (decision 0037). */
    public const string FORMAT_API = 'api';

    /** JSON loaded by the offer page of the site, read by the robot (decision 0045). */
    public const string FORMAT_WEB = 'web';

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /** @return BelongsTo<SearchResult, $this> */
    public function searchResult(): BelongsTo
    {
        return $this->belongsTo(SearchResult::class);
    }

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
