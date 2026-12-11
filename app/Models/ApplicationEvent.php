<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One status change of an application, with its date (decision 0069): the
 * sending, a follow-up, an interview... The CSV export of the démarches reads them.
 */
#[Fillable(['application_id', 'status', 'occurred_at', 'note'])]
class ApplicationEvent extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'occurred_at' => 'datetime',
        ];
    }
}
