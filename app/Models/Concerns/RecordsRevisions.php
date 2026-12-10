<?php

namespace App\Models\Concerns;

use App\Enums\RevisionEvent;
use App\Models\ProfileRevision;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the previous version of a master profile item in profile_revisions
 * every time it is changed or deleted (decision 0029).
 *
 * @mixin Model
 */
trait RecordsRevisions
{
    /** Attributes that are never worth a revision. */
    private const array IGNORED_ATTRIBUTES = ['id', 'created_at', 'updated_at'];

    /**
     * Readable name of the item, shown in the history.
     */
    abstract public function revisionLabel(): string;

    protected static function bootRecordsRevisions(): void
    {
        static::updated(function (Model $model): void {
            $keys = array_diff(array_keys($model->getChanges()), self::IGNORED_ATTRIBUTES);

            if ($keys === []) {
                return;
            }

            ProfileRevision::record(
                $model,
                RevisionEvent::Updated,
                old: collect($keys)->mapWithKeys(fn (string $key): array => [$key => $model->getOriginal($key)])->all(),
                new: collect($keys)->mapWithKeys(fn (string $key): array => [$key => $model->getAttribute($key)])->all(),
            );
        });

        static::deleted(function (Model $model): void {
            ProfileRevision::record(
                $model,
                RevisionEvent::Deleted,
                old: collect($model->attributesToArray())->except(self::IGNORED_ATTRIBUTES)->all(),
                new: null,
            );
        });
    }
}
