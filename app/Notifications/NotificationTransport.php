<?php

namespace App\Notifications;

use App\N8n\N8nException;

/**
 * Hands a notification to whatever delivers it: the notify webhook of n8n
 * (decision 0061). Tests put a fake in place (tests/TestCase.php).
 */
interface NotificationTransport
{
    /**
     * @param  array<string, mixed>  $payload  channels asked for and the text for each one
     * @return array<string, mixed> answer for each channel: {"email": {"ok": true}, "ntfy": {"ok": false, "error": "..."}}
     *
     * @throws N8nException when nothing was delivered: n8n unreachable, workflow inactive, secret refused
     */
    public function deliver(array $payload): array;
}
