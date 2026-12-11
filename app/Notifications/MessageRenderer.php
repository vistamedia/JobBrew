<?php

namespace App\Notifications;

use App\Enums\NotificationKind;

/**
 * Renders a message for each channel (decision 0061):
 *
 * - e-mail: subject, plain text and HTML, with the JobBrew links, which work
 *   on Emmanuel's computer;
 * - Telegram: HTML of the Bot API, at most 4,096 characters, original links only;
 * - ntfy: title, text of at most 4,000 bytes, priority, tag, and the original
 *   offer opened by a tap.
 *
 * When a list does not fit on the phone, it stops on "… et N autres" : the
 * e-mail and JobBrew keep the whole list.
 */
final class MessageRenderer
{
    public const int TELEGRAM_LIMIT = 4096;

    public const int NTFY_LIMIT = 4000;

    public function subject(Message $message): string
    {
        return 'JobBrew · '.$message->title;
    }

    public function text(Message $message): string
    {
        $blocks = [];

        if ($message->lines !== []) {
            $blocks[] = implode("\n", $message->lines);
        }

        foreach ($message->items as $item) {
            $blocks[] = implode("\n", array_filter([
                '• '.$item->title,
                ...array_map(fn (string $line): string => '  '.$line, $item->details),
                $item->url !== null ? '  Offre : '.$item->url : null,
                $item->appUrl !== null ? '  Fiche JobBrew : '.$item->appUrl : null,
            ], fn (?string $line): bool => $line !== null));
        }

        if ($message->footer !== []) {
            $blocks[] = implode("\n", $message->footer);
        }

        $links = array_filter([
            $message->url !== null ? 'Offre d\'origine : '.$message->url : null,
            $message->appUrl !== null ? 'Dans JobBrew (sur l\'ordinateur) : '.$message->appUrl : null,
        ]);

        if ($links !== []) {
            $blocks[] = implode("\n", $links);
        }

        return implode("\n\n", $blocks)."\n";
    }

    public function html(Message $message): string
    {
        return view('notifications.email', ['message' => $message])->render();
    }

    public function telegram(Message $message): string
    {
        return $this->fit($message, self::TELEGRAM_LIMIT, fn (Message $message): string => $this->telegramText($message), mb_strlen(...));
    }

    /**
     * Body of a ntfy publication in JSON (topic added by the payload).
     *
     * @return array{title: string, message: string, tags: list<string>, priority: int, click?: string}
     */
    public function ntfy(Message $message, NotificationKind $kind): array
    {
        $body = [
            'title' => $message->title,
            'message' => $this->fit($message, self::NTFY_LIMIT, fn (Message $message): string => $this->phoneText($message), strlen(...)),
            'tags' => [$kind->tag()],
            'priority' => $kind->priority(),
        ];

        $click = $message->url ?? ($message->items[0]->url ?? null);

        if ($click !== null) {
            $body['click'] = $click;
        }

        return $body;
    }

    private function telegramText(Message $message): string
    {
        // Telegram knows only the named entities &lt; &gt; &amp; and &quot;: the apostrophe stays as is.
        $e = fn (string $text): string => htmlspecialchars($text, ENT_COMPAT | ENT_HTML401, 'UTF-8');
        $link = fn (string $url, string $label): string => '<a href="'.$e($url).'">'.$e($label).'</a>';
        $blocks = ['<b>'.$e($message->title).'</b>'];

        if ($message->lines !== []) {
            $blocks[] = implode("\n", array_map($e, $message->lines));
        }

        foreach ($message->items as $item) {
            $blocks[] = implode("\n", array_filter([
                '• <b>'.$e($item->title).'</b>',
                ...array_map($e, $item->details),
                $item->url !== null ? $link($item->url, 'Voir l\'offre') : null,
            ], fn (?string $line): bool => $line !== null));
        }

        if ($message->footer !== []) {
            $blocks[] = implode("\n", array_map($e, $message->footer));
        }

        if ($message->url !== null) {
            $blocks[] = $link($message->url, 'Voir l\'offre d\'origine');
        }

        return implode("\n\n", $blocks);
    }

    /**
     * Plain text for the phone: no JobBrew link, which only works on the computer.
     */
    private function phoneText(Message $message): string
    {
        $blocks = [];

        if ($message->lines !== []) {
            $blocks[] = implode("\n", $message->lines);
        }

        foreach ($message->items as $item) {
            $blocks[] = implode("\n", array_filter(['• '.$item->title, ...$item->details, $item->url], fn (?string $line): bool => $line !== null));
        }

        if ($message->footer !== []) {
            $blocks[] = implode("\n", $message->footer);
        }

        return implode("\n\n", $blocks);
    }

    /**
     * Drops the last items until the rendered text fits, with a line saying how many are left out.
     *
     * @param  callable(Message): string  $render
     * @param  callable(string): int  $length
     */
    private function fit(Message $message, int $limit, callable $render, callable $length): string
    {
        $text = $render($message);
        $total = count($message->items);

        for ($kept = $total - 1; $length($text) > $limit && $kept >= 0; $kept--) {
            $left = $total - $kept;
            $text = $render(new Message(
                title: $message->title,
                lines: $message->lines,
                items: array_slice($message->items, 0, $kept),
                footer: [...$message->footer, "… et {$left} autre".($left > 1 ? 's' : '').' : la liste complète est dans l\'e-mail et dans JobBrew.'],
                url: $message->url,
                appUrl: $message->appUrl,
            ));
        }

        return $length($text) > $limit ? mb_strcut($text, 0, $limit - 8, 'UTF-8').' […]' : $text;
    }
}
