<?php

use App\N8n\N8nClient;
use App\N8n\N8nException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Laravel hands a notification to the notify webhook of n8n (decision 0061),
 * with the secret header, and reads the answer of each channel. Fake webhook.
 */

beforeEach(function () {
    config(['jobbrew.n8n.base_url' => 'http://n8n:5678', 'jobbrew.n8n.webhook_secret' => 'secret-de-test']);
    Http::preventStrayRequests();
});

it('posts the notification with the secret header and reads the answer of each channel', function () {
    Http::fake(['n8n:5678/webhook/notify' => Http::response(['notification_id' => 12, 'results' => ['email' => ['ok' => true], 'ntfy' => ['ok' => false, 'error' => '429 Too Many Requests']]])]);

    $results = app(N8nClient::class)->notify(['notification_id' => 12, 'channels' => ['email', 'ntfy']]);

    expect($results)->toBe(['email' => ['ok' => true], 'ntfy' => ['ok' => false, 'error' => '429 Too Many Requests']]);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://n8n:5678/webhook/notify'
        && $request->header('X-JobBrew-Secret') === ['secret-de-test']
        && $request['channels'] === ['email', 'ntfy']);
});

it('explains why n8n did not take the notification', function (Closure $response, string $message) {
    Http::fake(['n8n:5678/*' => $response]);

    expect(fn () => app(N8nClient::class)->notify(['notification_id' => 1, 'channels' => ['email']]))->toThrow(N8nException::class, $message);
})->with([
    'workflow inactive' => [fn () => Http::response(['code' => 404, 'message' => 'The requested webhook "POST notify" is not registered.'], 404), 'le workflow « JobBrew — Notifications » n\'est pas actif'],
    'secret refused' => [fn () => Http::response('Authorization data is wrong!', 403), 'N8N_WEBHOOK_SECRET diffère'],
    'answer without results' => [fn () => Http::response(['message' => 'Workflow was started']), 'sans le résultat de chaque canal'],
]);

it('refuses to call n8n without a secret', function () {
    config(['jobbrew.n8n.webhook_secret' => '']);

    expect(fn () => app(N8nClient::class)->notify(['channels' => ['email']]))->toThrow(N8nException::class, 'N8N_WEBHOOK_SECRET est vide');
    Http::assertNothingSent();
});
