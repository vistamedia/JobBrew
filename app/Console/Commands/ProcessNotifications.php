<?php

namespace App\Console\Commands;

use App\Enums\NotificationStatus;
use App\Jobs\SendNotification;
use App\Models\OutgoingNotification;
use App\Notifications\RunSummaries;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Takes up the notifications left waiting (decisions 0062 and 0063), every 5
 * minutes from the scheduler:
 *
 * - summaries of the runs finished 30 minutes ago or more whose analyses still
 *   wait (AI limit, pause asked by Claude);
 * - notifications n8n did not take (stopped, workflow inactive): queued again,
 *   for 24 hours; after that, "Échec".
 *
 * Notifications held by the quiet hours are not touched: the first run outside
 * them sends them.
 */
#[Signature('notifications:process')]
#[Description('Send the overdue run summaries and retry the notifications n8n did not take')]
final class ProcessNotifications extends Command
{
    /** Hours during which a notification that n8n did not take is retried. */
    public const int RETRY_HOURS = 24;

    public function handle(RunSummaries $summaries): int
    {
        $decided = $summaries->overdue();

        $expired = OutgoingNotification::query()
            ->where('status', NotificationStatus::Pending)
            ->where('created_at', '<', now()->subHours(self::RETRY_HOURS))
            ->get();

        $expired->each(fn (OutgoingNotification $notification) => $notification->update([
            'status' => NotificationStatus::Failed,
            'error' => trim(($notification->error ?? '')."\nn8n n'a pas pris cette notification en ".self::RETRY_HOURS.' heures : abandon. « Renvoyer » la propose de nouveau.'),
        ]));

        $retried = OutgoingNotification::query()
            ->where('status', NotificationStatus::Pending)
            ->where('updated_at', '<', now()->subMinutes(2))
            ->orderBy('id')
            ->pluck('id');

        $retried->each(fn (int $id) => SendNotification::dispatch($id));

        $this->info(sprintf('%d résumé(s) de passage décidé(s), %d notification(s) remise(s) en file, %d abandonnée(s).', $decided, $retried->count(), $expired->count()));

        return self::SUCCESS;
    }
}
