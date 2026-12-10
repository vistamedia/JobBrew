<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Follow-up of an application. JobBrew records; Emmanuel sends it himself.
 */
#[Fillable(['offer_id', 'cv_version_id', 'letter_version_id', 'cover_letter', 'status', 'validated_at', 'sent_at', 'follow_up_at', 'notes'])]
class Application extends Model
{
    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<CvVersion, $this> */
    public function cvVersion(): BelongsTo
    {
        return $this->belongsTo(CvVersion::class);
    }

    /** @return BelongsTo<LetterVersion, $this> */
    public function letterVersion(): BelongsTo
    {
        return $this->belongsTo(LetterVersion::class);
    }

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'validated_at' => 'datetime',
            'sent_at' => 'datetime',
            'follow_up_at' => 'date',
        ];
    }
}
