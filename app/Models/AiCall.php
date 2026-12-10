<?php

namespace App\Models;

use App\Enums\AiDriver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One AI call, with its tokens, cost and duration (step 5).
 */
#[Fillable(['purpose', 'offer_id', 'driver', 'model', 'input_tokens', 'output_tokens', 'cost_eur', 'duration_ms'])]
class AiCall extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    protected function casts(): array
    {
        return [
            'driver' => AiDriver::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_eur' => 'decimal:4',
            'duration_ms' => 'integer',
        ];
    }
}
