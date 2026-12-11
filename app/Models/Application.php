<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Follow-up of an application. JobBrew records; Emmanuel sends it himself.
 * Every status change is kept in application_events (decision 0069); changes
 * go through App\Tracking\ApplicationTracker.
 */
#[Fillable(['offer_id', 'cv_version_id', 'letter_version_id', 'cover_letter', 'status', 'validated_at', 'sent_at', 'follow_up_at', 'notes'])]
class Application extends Model
{
    /**
     * The application of an offer, created "À valider" with its first event if
     * there is none yet (a "Oui" or "Peut-être" verdict, a letter chosen).
     */
    public static function openFor(Offer $offer): self
    {
        $application = self::query()->firstOrCreate(['offer_id' => $offer->id], ['status' => ApplicationStatus::ToValidate]);

        if ($application->wasRecentlyCreated) {
            $application->events()->create(['status' => ApplicationStatus::ToValidate, 'occurred_at' => $application->created_at]);
        }

        return $application;
    }

    /**
     * Whether its follow-up date is reached while it is still "Envoyée": it is
     * in the follow-ups of the morning (decision 0063).
     */
    public function isFollowUpDue(): bool
    {
        return $this->status === ApplicationStatus::Sent
            && $this->follow_up_at !== null
            && $this->follow_up_at->lte(now()->startOfDay());
    }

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

    /** @return HasMany<ApplicationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class)->orderBy('occurred_at')->orderBy('id');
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
