<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cover letter version of a response dossier; every version is kept (step 7).
 */
#[Fillable(['response_dossier_id', 'angle', 'body', 'edited_body', 'highlighted_arguments', 'pros', 'cons', 'target_reader', 'instruction', 'chosen'])]
class LetterVersion extends Model
{
    /** @return BelongsTo<ResponseDossier, $this> */
    public function responseDossier(): BelongsTo
    {
        return $this->belongsTo(ResponseDossier::class);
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
