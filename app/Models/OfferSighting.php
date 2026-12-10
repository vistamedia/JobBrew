<?php

namespace App\Models;

use App\Enums\SightingKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An already known offer seen again: duplicate from another source, or repost.
 */
#[Fillable(['offer_id', 'source_id', 'external_id', 'url', 'canonical_url', 'kind', 'published_at', 'seen_at'])]
class OfferSighting extends Model
{
    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    protected function casts(): array
    {
        return [
            'kind' => SightingKind::class,
            'published_at' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }
}
