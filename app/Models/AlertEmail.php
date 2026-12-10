<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A job alert e-mail, kept in full and never deleted.
 *
 * parsed_at stays empty while the format is unknown: the AI fallback reads
 * those e-mails at step 5.
 */
#[Fillable(['message_id', 'run_id', 'sender', 'subject', 'received_at', 'headers', 'body_html', 'body_text', 'parsed_at', 'parser', 'offers_found', 'outcomes', 'error'])]
class AlertEmail extends Model
{
    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'received_at' => 'datetime',
            'parsed_at' => 'datetime',
            'offers_found' => 'integer',
            'outcomes' => 'array',
        ];
    }
}
