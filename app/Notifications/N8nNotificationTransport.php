<?php

namespace App\Notifications;

use App\N8n\N8nClient;

/**
 * Delivers through the notify webhook of the n8n workflow "JobBrew — Notifications".
 */
final readonly class N8nNotificationTransport implements NotificationTransport
{
    public function __construct(private N8nClient $n8n) {}

    public function deliver(array $payload): array
    {
        return $this->n8n->notify($payload);
    }
}
