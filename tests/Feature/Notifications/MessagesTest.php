<?php

use App\Enums\NotificationKind;
use App\Notifications\Message;
use App\Notifications\MessageItem;
use App\Notifications\MessageRenderer;

/*
 * A message rendered for each channel (decision 0061): the e-mail keeps
 * everything; the phone gets the original links only, within the size limits
 * of Telegram and ntfy.
 */

function summaryWith(int $items, string $title = 'Développeur PHP'): Message
{
    return new Message(
        title: "Passage de 10:30 : {$items} Oui",
        lines: ['Passage n° 3 (planifié), du 10/12 de 10:30 à 10:36 : réussi.'],
        items: array_map(fn (int $index): MessageItem => new MessageItem(
            title: "[Oui] {$title} {$index} — Verdanix",
            details: ['69 - Lyon 3e · CDI · 45 – 52 k€', 'Score : 88/100', str_repeat('Toutes les exigences sont couvertes au niveau demandé. ', 3)],
            url: "https://candidat.francetravail.fr/offres/recherche/detail/DEMO{$index}",
            appUrl: "http://127.0.0.1/offres/{$index}",
        ), range(1, $items)),
        appUrl: 'http://127.0.0.1/passages/3',
    );
}

it('writes the e-mail text with every offer and both links', function () {
    $text = app(MessageRenderer::class)->text(summaryWith(2));

    expect($text)->toBe(<<<'TEXT'
        Passage n° 3 (planifié), du 10/12 de 10:30 à 10:36 : réussi.

        • [Oui] Développeur PHP 1 — Verdanix
          69 - Lyon 3e · CDI · 45 – 52 k€
          Score : 88/100
          Toutes les exigences sont couvertes au niveau demandé. Toutes les exigences sont couvertes au niveau demandé. Toutes les exigences sont couvertes au niveau demandé. 
          Offre : https://candidat.francetravail.fr/offres/recherche/detail/DEMO1
          Fiche JobBrew : http://127.0.0.1/offres/1

        • [Oui] Développeur PHP 2 — Verdanix
          69 - Lyon 3e · CDI · 45 – 52 k€
          Score : 88/100
          Toutes les exigences sont couvertes au niveau demandé. Toutes les exigences sont couvertes au niveau demandé. Toutes les exigences sont couvertes au niveau demandé. 
          Offre : https://candidat.francetravail.fr/offres/recherche/detail/DEMO2
          Fiche JobBrew : http://127.0.0.1/offres/2

        Dans JobBrew (sur l'ordinateur) : http://127.0.0.1/passages/3

        TEXT);
});

it('escapes the text of Telegram, which reads HTML and knows four named entities only', function () {
    $text = app(MessageRenderer::class)->telegram(new Message(
        title: 'Oui : Développeur <PHP> & Laravel — "Brumaire"',
        lines: ['Salaire < 50 k€ & télétravail'],
        url: 'https://example.com/offre?id=1&source=alerte',
    ));

    expect($text)->toBe("<b>Oui : Développeur &lt;PHP&gt; &amp; Laravel — &quot;Brumaire&quot;</b>\n\nSalaire &lt; 50 k€ &amp; télétravail\n\n<a href=\"https://example.com/offre?id=1&amp;source=alerte\">Voir l'offre d'origine</a>");
});

it('keeps the phone messages within the limits of Telegram and ntfy, saying how many offers are left out', function () {
    $renderer = app(MessageRenderer::class);
    $message = summaryWith(40);

    $telegram = $renderer->telegram($message);
    $ntfy = $renderer->ntfy($message, NotificationKind::RunSummary);

    expect(mb_strlen($telegram))->toBeLessThanOrEqual(MessageRenderer::TELEGRAM_LIMIT)
        ->and($telegram)->toContain('[Oui] Développeur PHP 1 — Verdanix')
        ->and($telegram)->toMatch('/… et \d+ autres : la liste complète est dans l\'e-mail et dans JobBrew\./')
        ->and($telegram)->not->toContain('127.0.0.1')
        ->and(strlen($ntfy['message']))->toBeLessThanOrEqual(MessageRenderer::NTFY_LIMIT)
        ->and($ntfy['message'])->toMatch('/… et \d+ autres/')
        ->and($ntfy)->toMatchArray(['title' => 'Passage de 10:30 : 40 Oui', 'tags' => ['clipboard'], 'priority' => 3, 'click' => 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO1'])
        ->and($renderer->text($message))->toContain('[Oui] Développeur PHP 40 — Verdanix');
});

it('leaves the phone messages whole when they fit', function () {
    $ntfy = app(MessageRenderer::class)->ntfy(summaryWith(2), NotificationKind::RunSummary);

    expect($ntfy['message'])->not->toContain('… et')
        ->and($ntfy['message'])->toContain('https://candidat.francetravail.fr/offres/recherche/detail/DEMO2')
        ->and($ntfy['message'])->not->toContain('127.0.0.1');
});

it('writes an HTML e-mail without remote content', function () {
    $html = app(MessageRenderer::class)->html(summaryWith(1, 'Développeur <script>'));

    expect($html)->toContain('<!DOCTYPE html>', 'Développeur &lt;script&gt; 1', 'href="https://candidat.francetravail.fr/offres/recherche/detail/DEMO1"')
        ->and($html)->not->toContain('<img', '<script>', 'src=');
});
