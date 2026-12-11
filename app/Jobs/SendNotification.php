<?php

namespace App\Jobs;

use App\Enums\NotificationStatus;
use App\Models\OutgoingNotification;
use App\N8n\N8nException;
use App\Notifications\Notifier;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Delivers one notification through n8n, on the "default" queue: it goes
 * before the analyses waiting on the "ai" queue (decision 0062).
 *
 * n8n unreachable (stopped, workflow inactive, secret refused): three tries,
 * after 30 seconds then 2 minutes; the notification stays "À envoyer" and
 * "notifications:process" tries again every 5 minutes for 24 hours. A channel
 * that failed once n8n answered is not tried again here: that would send the
 * notification twice on the channels that worked.
 */
final class SendNotification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $uniqueFor = 900;

    public int $timeout = 150;

    public function __construct(public int $notificationId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return (string) $this->notificationId;
    }

    public function handle(Notifier $notifier): void
    {
        // One delivery at a time per notification, read again under the lock: never sent twice.
        $retryIn = Cache::lock('jobbrew:notification:'.$this->notificationId, $this->timeout)->block(30, function () use ($notifier): ?int {
            $notification = OutgoingNotification::query()->find($this->notificationId);

            if ($notification === null || $notification->status !== NotificationStatus::Pending) {
                return null;
            }

            try {
                $notifier->deliver($notification);
            } catch (N8nException $exception) {
                $notification->update(['error' => $exception->getMessage()]);

                return $this->attempts() < $this->tries ? ($this->backoff[$this->attempts() - 1] ?? 120) : null;
            }

            return null;
        });

        if ($retryIn !== null) {
            $this->release($retryIn);
        }
    }
}
