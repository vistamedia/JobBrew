<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;
use App\Enums\NotificationKind;
use App\Models\Application;
use App\Models\OutgoingNotification;
use Illuminate\Database\Eloquent\Collection;

/**
 * Follow-ups, "every morning at the first run" (specification; decision
 * 0063): the applications "Envoyée" whose follow-up date is reached, at the
 * start of the first run of the day outside the quiet hours; once a day.
 * They come back every morning while they stay "Envoyée".
 */
final readonly class FollowUpReminder
{
    public function __construct(private Notifier $notifier) {}

    public function remind(): ?OutgoingNotification
    {
        if (NotificationSettings::current()->isQuiet(now())) {
            return null;
        }

        $key = 'follow_ups:'.now()->format('Y-m-d');

        if (OutgoingNotification::query()->where('dedupe_key', $key)->exists()) {
            return null;
        }

        $applications = $this->due();

        if ($applications->isEmpty()) {
            return null;
        }

        return $this->notifier->notify(NotificationKind::FollowUps, $key, self::message($applications));
    }

    /**
     * @param  Collection<int, Application>  $applications  with their offer
     */
    public static function message(Collection $applications): Message
    {
        $count = $applications->count();

        return new Message(
            title: 'Relances du jour : '.($count === 1 ? '1 candidature' : "{$count} candidatures"),
            lines: [
                $count === 1
                    ? 'Cette candidature envoyée a atteint sa date de relance, sans réponse notée :'
                    : 'Ces candidatures envoyées ont atteint leur date de relance, sans réponse notée :',
            ],
            items: $applications->map(fn (Application $application): MessageItem => new MessageItem(
                title: OfferLines::title($application->offer),
                details: [sprintf(
                    'Envoyée le %s · relance prévue le %s',
                    $application->sent_at?->format('d/m/Y') ?? '?',
                    $application->follow_up_at->format('d/m/Y'),
                )],
                url: OfferLines::url($application->offer),
                appUrl: OfferLines::appUrl($application->offer),
            ))->all(),
            footer: ['Une fois la relance faite, passez la candidature en « Relancée » dans JobBrew : elle ne reviendra plus ici.'],
        );
    }

    /**
     * @return Collection<int, Application>
     */
    public function due(): Collection
    {
        return Application::query()
            ->with('offer')
            ->where('status', ApplicationStatus::Sent)
            ->whereNotNull('follow_up_at')
            ->whereDate('follow_up_at', '<=', now()->toDateString())
            ->orderBy('follow_up_at')
            ->orderBy('id')
            ->get();
    }
}
