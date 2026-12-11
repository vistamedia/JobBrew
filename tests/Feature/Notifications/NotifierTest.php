<?php

use App\Enums\NotificationChannel;
use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Jobs\SendNotification;
use App\Models\OutgoingNotification;
use App\Models\Run;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Message;
use App\Notifications\MessageItem;
use App\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

/*
 * Creation and delivery of the notifications (decisions 0061 to 0063): once
 * per key, held during the quiet hours, delivered by n8n channel by channel.
 * The notify webhook is a fake (tests/TestCase.php).
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
    User::factory()->create(['email' => 'emmanuel@example.com']);
    config(['services.n8n.api_token' => 'jeton-notif']);
});

function notifyMessage(string $title = 'Oui : Développeur PHP — Verdanix'): Message
{
    return new Message(
        title: $title,
        lines: ['Verdanix · 69 - Lyon 3e', 'CDI · 45 – 52 k€'],
        url: 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO7001',
        appUrl: 'http://127.0.0.1/offres/1',
    );
}

it('creates a notification once per key and sends it at once', function () {
    $notifier = app(Notifier::class);

    $first = $notifier->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());
    $second = $notifier->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());

    expect($second)->toBeNull()
        ->and(OutgoingNotification::count())->toBe(1)
        ->and($first->refresh())->status->toBe(NotificationStatus::Sent)
        ->and($first->sent_at)->not->toBeNull()
        ->and($first->attempts)->toBe(1)
        ->and($first->results)->toBe(['email' => ['ok' => true]])
        ->and(fakeNotifications()->sent)->toHaveCount(1);
});

it('sends on the channels of the settings, each with its own text', function () {
    Setting::put(Setting::NOTIFICATION_CHANNELS, ['email', 'telegram', 'ntfy']);
    Setting::put(Setting::TELEGRAM_CHAT_ID, '123456789');
    Setting::put(Setting::NTFY_TOPIC, 'jobbrew-sujet-de-test');

    app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());
    $payload = fakeNotifications()->sent[0];

    expect($payload['channels'])->toBe(['email', 'telegram', 'ntfy'])
        ->and($payload['kind'])->toBe('offer_alert')
        ->and($payload['email'])->toMatchArray(['from' => 'JobBrew <emmanuel@example.com>', 'to' => 'emmanuel@example.com', 'subject' => 'JobBrew · Oui : Développeur PHP — Verdanix'])
        ->and($payload['email']['text'])->toContain('Verdanix · 69 - Lyon 3e', 'Offre d\'origine : https://candidat.francetravail.fr/offres/recherche/detail/DEMO7001', 'Dans JobBrew (sur l\'ordinateur) : http://127.0.0.1/offres/1')
        ->and($payload['email']['html'])->toContain('<h1', 'Voir l\'offre d\'origine', 'href="http://127.0.0.1/offres/1"')
        ->and($payload['telegram']['chat_id'])->toBe('123456789')
        ->and($payload['telegram']['text'])->toStartWith('<b>Oui : Développeur PHP — Verdanix</b>')
        ->and($payload['telegram']['text'])->not->toContain('127.0.0.1')
        ->and($payload['ntfy'])->toEqual([
            'server' => 'https://ntfy.sh',
            'body' => [
                'topic' => 'jobbrew-sujet-de-test',
                'title' => 'Oui : Développeur PHP — Verdanix',
                'message' => "Verdanix · 69 - Lyon 3e\nCDI · 45 – 52 k€",
                'tags' => ['briefcase'],
                'priority' => 4,
                'click' => 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO7001',
            ],
        ]);
});

it('uses the address of the settings rather than the one of the account', function () {
    Setting::put(Setting::NOTIFICATION_EMAIL, 'alertes@example.com');

    app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());

    expect(fakeNotifications()->sent[0]['email'])->toMatchArray(['to' => 'alertes@example.com', 'from' => 'JobBrew <alertes@example.com>']);
});

it('keeps the answer of each channel: a failed one makes the notification partial', function () {
    Setting::put(Setting::NOTIFICATION_CHANNELS, ['email', 'ntfy']);
    fakeNotifications()->failOn('email', 'Connection refused: mailpit:1025');

    $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage())->refresh();

    expect($notification->status)->toBe(NotificationStatus::Partial)
        ->and($notification->results)->toEqual(['email' => ['ok' => false, 'error' => 'Connection refused: mailpit:1025'], 'ntfy' => ['ok' => true]])
        ->and($notification->error)->toBe('E-mail : Connection refused: mailpit:1025')
        ->and($notification->failedChannels())->toBe([NotificationChannel::Email]);
});

it('fails a channel without settings without asking n8n', function () {
    Setting::put(Setting::NOTIFICATION_CHANNELS, ['email', 'telegram']);

    $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage())->refresh();

    expect($notification->status)->toBe(NotificationStatus::Partial)
        ->and($notification->results['telegram'])->toBe(['ok' => false, 'error' => 'Aucun numéro de conversation Telegram : réglez-le dans « Paramètres ».'])
        ->and(fakeNotifications()->sent[0]['channels'])->toBe(['email']);
});

it('fails when no channel is chosen', function () {
    Setting::put(Setting::NOTIFICATION_CHANNELS, []);

    $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage())->refresh();

    expect($notification->status)->toBe(NotificationStatus::Failed)
        ->and($notification->error)->toContain('Aucun canal')
        ->and(fakeNotifications()->sent)->toBe([]);
});

it('sends again on the failed channels only', function () {
    Setting::put(Setting::NOTIFICATION_CHANNELS, ['email', 'ntfy']);
    fakeNotifications()->failOn('ntfy', 'HTTP 429');
    $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage())->refresh();
    $sentAt = $notification->sent_at;

    fakeNotifications()->reachable();
    $this->travel(10)->minutes();
    app(Notifier::class)->deliver($notification, $notification->failedChannels());

    expect($notification->refresh()->status)->toBe(NotificationStatus::Sent)
        ->and($notification->results)->toEqual(['email' => ['ok' => true], 'ntfy' => ['ok' => true]])
        ->and($notification->error)->toBeNull()
        ->and($notification->sent_at->equalTo($sentAt))->toBeTrue()
        ->and(fakeNotifications()->sent[1]['channels'])->toBe(['ntfy']);
});

describe('when n8n does not take it', function () {
    it('stays to be sent, with the reason, and is tried again by the scheduled command', function () {
        fakeNotifications()->unreachable('n8n ne répond pas. Vérifiez que son conteneur tourne (make ps).');

        $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage())->refresh();

        expect($notification->status)->toBe(NotificationStatus::Pending)
            ->and($notification->attempts)->toBe(1)
            ->and($notification->error)->toContain('n8n ne répond pas');

        // The job tried three times meanwhile; its unique lock lasts 15 minutes.
        fakeNotifications()->reachable();
        $this->travel(16)->minutes();
        $this->artisan('notifications:process')->expectsOutputToContain('1 notification(s) remise(s) en file')->assertSuccessful();

        expect($notification->refresh()->status)->toBe(NotificationStatus::Sent)
            ->and($notification->attempts)->toBe(2);
    });

    it('gives up after 24 hours', function () {
        fakeNotifications()->unreachable();
        $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());

        $this->travel(25)->hours();
        $this->artisan('notifications:process')->assertSuccessful();

        expect($notification->refresh()->status)->toBe(NotificationStatus::Failed)
            ->and($notification->error)->toContain('en 24 heures')
            ->and($notification->canBeResent())->toBeTrue();
    });

    it('queues the delivery on the default queue, before the analyses of the ai queue', function () {
        Queue::fake();
        $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());
        Queue::assertPushed(SendNotification::class, fn (SendNotification $job): bool => $job->notificationId === $notification->id && $job->queue === 'default');
    });
});

describe('quiet hours (decision 0063)', function () {
    it('holds what is created between 21:00 and 07:00', function (string $time, NotificationStatus $status) {
        $this->travelTo(Carbon::parse("2026-12-10 {$time}"));

        $notification = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());

        expect($notification->refresh()->status)->toBe($status);
    })->with([
        ['20:59:59', NotificationStatus::Sent],
        ['21:00:00', NotificationStatus::Held],
        ['23:30:00', NotificationStatus::Held],
        ['06:59:59', NotificationStatus::Held],
        ['07:00:00', NotificationStatus::Sent],
    ]);

    it('follows the hours of the settings, and none when start and end are equal', function () {
        Setting::put(Setting::QUIET_HOURS_START, '12:00');
        Setting::put(Setting::QUIET_HOURS_END, '14:00');
        $this->travelTo(Carbon::parse('2026-12-10 13:00'));

        expect(app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage())->status)->toBe(NotificationStatus::Held);

        Setting::put(Setting::QUIET_HOURS_END, '12:00');

        expect(app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:2', notifyMessage())->refresh()->status)->toBe(NotificationStatus::Sent);
    });

    it('sends what was held at the start of the first run outside the quiet hours', function () {
        $this->travelTo(Carbon::parse('2026-12-10 22:15'));
        $held = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());

        $this->travelTo(Carbon::parse('2026-12-11 06:30'));
        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=catch_up')->assertJson(['run' => true]);
        expect($held->refresh()->status)->toBe(NotificationStatus::Held);

        Run::query()->update(['status' => RunStatus::Succeeded, 'finished_at' => now()]);
        $this->travelTo(Carbon::parse('2026-12-11 07:30'));
        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=scheduled')->assertJson(['run' => true]);

        expect($held->refresh()->status)->toBe(NotificationStatus::Sent)
            ->and(fakeNotifications()->sent)->toHaveCount(1);
    });

    it('does not release anything when should-run refuses the run', function () {
        $this->travelTo(Carbon::parse('2026-12-10 22:15'));
        $held = app(Notifier::class)->notify(NotificationKind::OfferAlert, 'offer_alert:1', notifyMessage());
        Run::create(['trigger' => RunTrigger::Manual, 'started_at' => Carbon::parse('2026-12-11 07:55'), 'status' => RunStatus::Running]);

        $this->travelTo(Carbon::parse('2026-12-11 08:00'));
        test()->withToken('jeton-notif')->getJson('/api/schedule/should-run?trigger=manual')->assertJson(['run' => false]);

        expect($held->refresh()->status)->toBe(NotificationStatus::Held);
    });

    it('never holds the test, sent at once', function () {
        $this->travelTo(Carbon::parse('2026-12-10 23:00'));
        Setting::put(Setting::NOTIFICATION_CHANNELS, ['email', 'ntfy']);

        $test = app(Notifier::class)->sendTest();

        expect($test->kind)->toBe(NotificationKind::Test)
            ->and($test->status)->toBe(NotificationStatus::Sent)
            ->and(fakeNotifications()->sent[0]['email']['text'])->toContain('Canaux choisis : E-mail, ntfy.', 'Plage silencieuse : de 21 h à 7 h.');
    });
});

it('keeps the whole message, items included, to render it again later', function () {
    $message = new Message(
        title: 'Passage de 10:30 : 1 Oui',
        lines: ['Passage n° 3 (planifié), du 10/12 de 10:30 à 10:36 : réussi.'],
        items: [new MessageItem('[Oui] Développeur PHP — Verdanix', ['69 - Lyon 3e', 'Score : 88/100'], 'https://example.com/1', 'http://127.0.0.1/offres/1')],
        footer: ['Pied.'],
        appUrl: 'http://127.0.0.1/passages/3',
    );

    $notification = app(Notifier::class)->notify(NotificationKind::RunSummary, 'run_summary:3', $message);

    expect($notification->refresh()->toMessage())->toEqual($message);
});
