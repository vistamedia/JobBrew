<?php

namespace App\Models;

use App\Enums\RevisionEvent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Previous version of a master profile item, kept when it was changed or deleted (decision 0029).
 */
#[Fillable(['subject_type', 'subject_id', 'subject_label', 'event', 'old_values', 'new_values'])]
class ProfileRevision extends Model
{
    public const UPDATED_AT = null;

    /** Labels of the morph aliases registered in AppServiceProvider. */
    public const array SUBJECT_LABELS = [
        'skill' => 'Compétence',
        'experience' => 'Expérience',
        'profile_setting' => 'Critères et textes',
        'cv_version' => 'Version du CV',
    ];

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(Model $subject, RevisionEvent $event, array $old, ?array $new): self
    {
        return static::query()->create([
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'subject_label' => $subject->revisionLabel(),
            'event' => $event,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function subjectTypeLabel(): string
    {
        return self::SUBJECT_LABELS[$this->subject_type] ?? $this->subject_type;
    }

    /**
     * Puts the item back as it was before this change. The restoration is itself
     * a change, so the current version is kept in the history too.
     */
    public function restore(): Model
    {
        return DB::transaction(function (): Model {
            $class = Relation::getMorphedModel($this->subject_type) ?? $this->subject_type;

            /** @var Model|null $current */
            $current = $class::query()->find($this->subject_id);

            if ($current !== null) {
                $current->fill($this->old_values)->save();

                return $current;
            }

            if ($this->event === RevisionEvent::Updated) {
                throw new LogicException('Cet élément a été supprimé depuis : restaurez plutôt sa suppression.');
            }

            /** @var Model $restored */
            $restored = new $class;
            $restored->forceFill(['id' => $this->subject_id] + $this->old_values)->save();

            return $restored;
        });
    }

    protected function casts(): array
    {
        return [
            'event' => RevisionEvent::class,
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }
}
