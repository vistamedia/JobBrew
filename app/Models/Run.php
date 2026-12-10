<?php

namespace App\Models;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of the robot (step 4). The ingestion attaches its errors to the run
 * that sent the data, when n8n gives its identifier (step 3).
 */
#[Fillable(['trigger', 'started_at', 'finished_at', 'status', 'since', 'counts', 'errors'])]
class Run extends Model
{
    /**
     * Adds an error to the run, with its date and context.
     */
    public function recordError(string $context, string $message): void
    {
        $errors = $this->errors ?? [];
        $errors[] = ['at' => now()->toIso8601String(), 'context' => $context, 'message' => $message];

        $this->update(['errors' => $errors]);
    }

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
