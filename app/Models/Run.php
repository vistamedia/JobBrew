<?php

namespace App\Models;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of the robot (step 4).
 */
#[Fillable(['trigger', 'started_at', 'finished_at', 'status', 'since', 'counts', 'errors'])]
class Run extends Model
{
    protected function casts(): array
    {
        return [
            'trigger' => RunTrigger::class,
            'status' => RunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'since' => 'datetime',
            'counts' => 'array',
            'errors' => 'array',
        ];
    }
}
