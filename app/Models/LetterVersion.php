<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cover letter version of a response dossier; every version is kept
 * (decision 0068). body is the letter as Claude wrote it, signature added by
 * JobBrew, and never changes; edited_body is Emmanuel's version, if he edited
 * it. A regenerated version keeps its instruction and the version it comes from.
 */
#[Fillable(['response_dossier_id', 'angle', 'body', 'edited_body', 'highlighted_arguments', 'pros', 'cons', 'target_reader', 'offer_quote', 'instruction', 'based_on_id', 'ai_call_id', 'chosen'])]
class LetterVersion extends Model
{
    /** @return BelongsTo<ResponseDossier, $this> */
    public function responseDossier(): BelongsTo
    {
        return $this->belongsTo(ResponseDossier::class);
    }

    /** @return BelongsTo<LetterVersion, $this> */
    public function basedOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'based_on_id');
    }

    /** @return BelongsTo<AiCall, $this> */
    public function aiCall(): BelongsTo
    {
        return $this->belongsTo(AiCall::class);
    }

    /**
     * The letter as it would be sent: Emmanuel's version if he edited it, Claude's otherwise.
     */
    public function finalText(): string
    {
        return $this->edited_body ?? $this->body;
    }

    public function isEdited(): bool
    {
        return $this->edited_body !== null;
    }

    protected function casts(): array
    {
        return [
            'highlighted_arguments' => 'array',
            'pros' => 'array',
            'cons' => 'array',
            'chosen' => 'boolean',
        ];
    }
}
