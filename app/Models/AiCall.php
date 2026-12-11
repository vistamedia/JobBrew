<?php

namespace App\Models;

use App\Enums\AiCallStatus;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One AI call, kept in full: request fingerprint, answer as received, tokens,
 * estimated cost and duration (step 5, decision 0057). A call is written before
 * it is sent ("running"), so the daily cap and the monthly budget count it at once.
 */
#[Fillable([
    'purpose', 'status', 'attempt', 'offer_id', 'alert_email_id', 'driver', 'model', 'prompt_version', 'effort', 'input_hash',
    'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd', 'cost_eur', 'duration_ms',
    'response', 'error', 'finished_at',
])]
class AiCall extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<AlertEmail, $this> */
    public function alertEmail(): BelongsTo
    {
        return $this->belongsTo(AlertEmail::class);
    }

    protected function casts(): array
    {
        return [
            'purpose' => AiPurpose::class,
            'status' => AiCallStatus::class,
            'driver' => AiDriver::class,
            'attempt' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'cost_usd' => 'decimal:4',
            'cost_eur' => 'decimal:4',
            'duration_ms' => 'integer',
            'finished_at' => 'datetime',
        ];
    }
}
