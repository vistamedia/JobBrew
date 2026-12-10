<?php

namespace App\Models;

use App\Enums\OfferTextSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A full text of an offer; a new text never replaces an older one.
 */
#[Fillable(['offer_id', 'source', 'content', 'captured_at'])]
class OfferText extends Model
{
    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    protected function casts(): array
    {
        return [
            'source' => OfferTextSource::class,
            'captured_at' => 'datetime',
        ];
    }
}
