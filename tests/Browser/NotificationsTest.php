<?php

use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use App\Models\OutgoingNotification;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Message;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * Notifications in a real browser (decision 0064): the settings section and
 * its test, the log, "Envoyer maintenant" and "Renvoyer", on the fictional
 * demonstration. The notify webhook of n8n is a fake (tests/TestCase.php).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create(['name' => 'Camille', 'email' => 'camille@example.com']));
});

it('changes the channels and the quiet hours', function () {
    visit('/parametres')
        ->assertSee('Notifications')
        ->assertSee('Plage silencieuse : début')
        ->assertValue('input[id$="ntfy_topic"]', 'jobbrew-demo-camille-7k2m9x4q')
        ->assertValue('input[id$="quiet_hours_start"]', '21:00')
        ->assertValue('input[id$="quiet_hours_end"]', '07:00')
        ->assertSee('Dernier envoi')
        ->assertSee('1 Oui, 1 Peut-être, 1 À compléter')
        ->click('Telegram')
        // The channel list is live: once Livewire took the click, the chat id is required, and the browser refuses to submit without it.
        ->wait(1)
        ->assertAttribute('input[id$="telegram_chat_id"]', 'required', 'required')
        ->fill('input[id$="telegram_chat_id"]', '123456789')
        ->fill('input[id$="quiet_hours_start"]', '22:30')
        ->press('Enregistrer')
        ->assertSee('Paramètres enregistrés')
        ->assertNoJavaScriptErrors();

    expect(Setting::valueOf(Setting::NOTIFICATION_CHANNELS))->toBe(['email', 'telegram', 'ntfy'])
        ->and(Setting::valueOf(Setting::TELEGRAM_CHAT_ID))->toBe('123456789')
        ->and(Setting::valueOf(Setting::QUIET_HOURS_START))->toBe('22:30');
});

it('sends a test with what is on screen, and shows the answer of each channel', function () {
    fakeNotifications()->failOn('ntfy', 'HTTP 404 : sujet inconnu');

    visit('/parametres')
        ->fill('input[id$="notification_email"]', 'essai@example.com')
        ->press('Envoyer un essai')
        ->assertSee('Essai envoyé en partie')
        ->assertSee('E-mail : envoyé')
        ->assertSee('ntfy : échec, HTTP 404 : sujet inconnu')
        ->assertNoJavaScriptErrors();

    $test = OutgoingNotification::query()->where('kind', NotificationKind::Test)->sole();

    expect(Setting::valueOf(Setting::NOTIFICATION_EMAIL))->toBe('essai@example.com')
        ->and(fakeNotifications()->sent[0]['email']['to'])->toBe('essai@example.com')
        ->and($test->status)->toBe(NotificationStatus::Partial);
});

it('lists the notifications and filters them by kind', function () {
    visit('/notifications')
        ->assertSee('Notifications')
        ->assertSee('Oui : Développeur PHP Laravel (H/F)')
        ->assertSee('Relances du jour : 1 candidature')
        ->assertSee('Envoyée en partie')
        ->assertSee('E-mail, ntfy')
        ->assertNoJavaScriptErrors();

    visit('/notifications?filters[kind][value]=run_summary')
        ->assertSee('1 Oui, 1 Peut-être, 1 À compléter')
        ->assertDontSee('Relances du jour')
        ->assertNoJavaScriptErrors();
});

it('shows a notification as sent, with the answer of each channel', function () {
    $summary = OutgoingNotification::query()->where('kind', NotificationKind::RunSummary)->sole();

    visit("/notifications/{$summary->id}")
        ->assertSee('Réponse de chaque canal')
        ->assertSee('E-mail : envoyé')
        ->assertSee('[Oui] Développeur PHP Laravel (H/F)')
        ->assertSee('Fiche JobBrew : ')
        ->assertSee('Passage')
        ->assertNoJavaScriptErrors();
});

it('sends again on the failed channel only', function () {
    $limit = OutgoingNotification::query()->where('kind', NotificationKind::AiLimit)->sole();

    visit("/notifications/{$limit->id}")
        ->assertSee('ntfy : échec, HTTP 429')
        ->click('Renvoyer')
        ->assertSee('Elle repart seulement sur les canaux en échec : ntfy.')
        ->press('Confirmer')
        ->assertSee('Notification envoyée')
        ->assertNoJavaScriptErrors();

    expect($limit->refresh()->status)->toBe(NotificationStatus::Sent)
        ->and(fakeNotifications()->sent[0]['channels'])->toBe(['ntfy']);
});

it('sends at once a notification held by the quiet hours', function () {
    $held = OutgoingNotification::query()->create([
        'kind' => NotificationKind::OfferAlert,
        'dedupe_key' => 'offer_alert:essai',
        'title' => 'Oui : Développeuse PHP — Atelier Nocturne',
        'message' => (new Message('Oui : Développeuse PHP — Atelier Nocturne', ['Atelier Nocturne · Lyon']))->toArray(),
        'channels' => ['email', 'ntfy'],
        'status' => NotificationStatus::Held,
    ]);

    visit('/notifications')
        ->assertSee('En attente')
        ->assertNoJavaScriptErrors();

    visit("/notifications/{$held->id}")
        ->click('Envoyer maintenant')
        ->press('Confirmer')
        ->assertSee('Notification envoyée')
        ->assertNoJavaScriptErrors();

    expect($held->refresh()->status)->toBe(NotificationStatus::Sent);
});
