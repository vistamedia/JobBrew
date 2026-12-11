<?php

namespace App\Models;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * One run of the robot: created by GET /api/schedule/should-run, closed by
 * POST /api/runs/{run}/finish (decisions 0046 and 0047). The data received
 * during the run carries its identifier; its errors are kept in full.
 */
#[Fillable(['trigger', 'n8n_execution_id', 'retry_of_id', 'started_at', 'finished_at', 'summarized_at', 'status', 'since', 'counts', 'errors'])]
class Run extends Model
{
    /**
     * The last run that succeeded: the next run searches from its start.
     */
    public static function lastSucceeded(): ?self
    {
        return static::query()->where('status', RunStatus::Succeeded)->latest('started_at')->latest('id')->first();
    }

    /**
     * Adds an error to the run, with its date and context.
     */
    public function recordError(string $context, string $message): void
    {
        DB::transaction(function () use ($context, $message): void {
            $run = static::query()->lockForUpdate()->findOrFail($this->id);
            $errors = $run->errors ?? [];
            $errors[] = ['at' => now()->toIso8601String(), 'context' => $context, 'message' => $message];
            $run->update(['errors' => $errors]);
            $this->setRawAttributes($run->getAttributes(), true);
        });
    }

    /**
     * Applies a change to the counters, under a row lock: the API and the queue update them concurrently.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    public function updateCounts(callable $change): void
    {
        DB::transaction(function () use ($change): void {
            $run = static::query()->lockForUpdate()->findOrFail($this->id);
            $run->update(['counts' => $change($run->counts ?? [])]);
            $this->setRawAttributes($run->getAttributes(), true);
        });
    }

    public function isRunning(): bool
    {
        return $this->status === RunStatus::Running;
    }

    /** @return BelongsTo<Run, $this> */
    public function retryOf(): BelongsTo
    {
        return $this->belongsTo(Run::class, 'retry_of_id');
    }

    /** @return HasMany<OfferPayload, $this> */
    public function payloads(): HasMany
    {
        return $this->hasMany(OfferPayload::class);
    }

    /** @return HasMany<AlertEmail, $this> */
    public function alertEmails(): HasMany
    {
        return $this->hasMany(AlertEmail::class);
    }

    /** @return HasMany<SearchResult, $this> */
    public function searchResults(): HasMany
    {
        return $this->hasMany(SearchResult::class, 'first_run_id');
    }

    protected function casts(): array
    {
        return [
            'trigger' => RunTrigger::class,
            'status' => RunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'summarized_at' => 'datetime',
            'since' => 'datetime',
            'counts' => 'array',
            'errors' => 'array',
        ];
    }
}
