<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A job alert e-mail, kept in full (step 3).
 */
#[Fillable(['message_id', 'sender', 'subject', 'received_at', 'headers', 'body_html', 'body_text', 'parsed_at', 'offers_found'])]
class AlertEmail extends Model
{
    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'received_at' => 'datetime',
            'parsed_at' => 'datetime',
            'offers_found' => 'integer',
        ];
    }
}
