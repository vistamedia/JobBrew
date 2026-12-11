<?php

namespace App\N8n;

use App\Enums\RunTrigger;
use App\Models\Run;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Calls the webhooks of n8n, on the internal Docker network, with the secret
 * header N8N_WEBHOOK_SECRET that n8n checks (decision 0048). Laravel only asks
 * n8n to act: n8n reaches the outside world.
 */
final class N8nClient
{
    public const string RUN_WORKFLOW = 'JobBrew — Passage';

    public const string NOTIFICATIONS_WORKFLOW = 'JobBrew — Notifications';

    /**
     * Webhook run-now: n8n asks should-run for a run of this trigger, answers
     * with the decision, then runs. The answer comes before the run is over.
     *
     * @throws N8nException
     */
    public function runNow(RunTrigger $trigger, ?Run $retryOf = null): RunNowResult
    {
        $data = $this->post('run-now', ['trigger' => $trigger->value, 'retry_of' => $retryOf?->id]);

        if (isset($data['error'])) {
            $message = is_array($data['error']) ? (string) ($data['error']['message'] ?? json_encode($data['error'])) : (string) $data['error'];

            throw new N8nException('n8n n\'a pas pu demander le passage à Laravel : '.mb_substr($message, 0, 300));
        }

        return new RunNowResult(
            started: ($data['run'] ?? false) === true,
            runId: is_numeric($data['run_id'] ?? null) ? (int) $data['run_id'] : null,
            reason: is_string($data['reason'] ?? null) ? $data['reason'] : '',
        );
    }

    /**
     * Webhook notify (decision 0061): n8n delivers the notification on each
     * channel asked for, then answers how each one went. The answer comes once
     * every channel was tried: a few seconds.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> answer for each channel
     *
     * @throws N8nException
     */
    public function notify(array $payload): array
    {
        $data = $this->post('notify', $payload, self::NOTIFICATIONS_WORKFLOW, timeout: 90);

        if (! isset($data['results']) || ! is_array($data['results'])) {
            throw new N8nException('n8n a répondu sans le résultat de chaque canal : '.mb_substr((string) json_encode($data, JSON_UNESCAPED_UNICODE), 0, 300));
        }

        return $data['results'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws N8nException
     */
    private function post(string $webhook, array $payload, string $workflow = self::RUN_WORKFLOW, int $timeout = 30): array
    {
        $secret = (string) config('jobbrew.n8n.webhook_secret');

        if ($secret === '') {
            throw new N8nException('N8N_WEBHOOK_SECRET est vide dans .env : Laravel ne peut pas appeler n8n.');
        }

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders([config('jobbrew.n8n.webhook_header') => $secret])
                ->post(rtrim((string) config('jobbrew.n8n.base_url'), '/')."/webhook/{$webhook}", $payload);
        } catch (ConnectionException $exception) {
            throw new N8nException('n8n ne répond pas. Vérifiez que son conteneur tourne (make ps). Détail : '.$exception->getMessage(), previous: $exception);
        }

        return match (true) {
            $response->successful() => (array) $response->json(),
            $response->status() === 404 => throw new N8nException("Le webhook « {$webhook} » de n8n est introuvable : le workflow « {$workflow} » n'est pas actif."),
            in_array($response->status(), [401, 403], true) => throw new N8nException('n8n a refusé le secret du webhook : N8N_WEBHOOK_SECRET diffère entre .env et n8n. Relancez make up pour mettre n8n à jour.'),
            default => throw new N8nException("n8n a répondu HTTP {$response->status()} : ".mb_substr(trim($response->body()), 0, 300)),
        };
    }
}
