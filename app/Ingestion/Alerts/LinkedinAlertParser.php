<?php

namespace App\Ingestion\Alerts;

use App\Enums\SourceType;
use App\Ingestion\IncomingOffer;

/**
 * LinkedIn job alerts (jobalerts-noreply@linkedin.com).
 *
 * Reads the text part: one card per block between lines of dashes, the title,
 * the company and the place on three lines, then details ("Easy Apply",
 * "3 school alumni", sometimes a salary) and the "View job:" link.
 */
final class LinkedinAlertParser implements AlertParser
{
    public function name(): string
    {
        return 'linkedin';
    }

    public function supports(string $domain): bool
    {
        return AlertParsers::belongsTo($domain, 'linkedin.com');
    }

    public function parse(?string $text, ?string $html, ?int $alertEmailId = null): array
    {
        $text = str_replace("\r\n", "\n", (string) $text);
        $offers = [];

        foreach (preg_split('/^\s*-{10,}\s*$/m', $text) ?: [] as $block) {
            $offer = $this->card($block, $alertEmailId);

            if ($offer !== null) {
                $offers[] = $offer;
            }
        }

        return $offers;
    }

    private function card(string $block, ?int $alertEmailId): ?IncomingOffer
    {
        if (preg_match('/^\s*View job:\s*(\S+)\s*$/mi', $block, $link) !== 1) {
            return null;
        }

        $paragraphs = $this->paragraphs(substr($block, 0, (int) strpos($block, $link[0])));

        if ($paragraphs === []) {
            return null;
        }

        // Details ("Easy Apply"...) follow the card after a blank line; without them, the card is the last paragraph.
        $details = count($paragraphs) > 1 ? array_pop($paragraphs) : [];
        $card = array_slice(array_pop($paragraphs), -3);

        if (count($card) < 3 && $details !== []) {
            [$card, $details] = [array_slice($details, 0, 3), array_slice($details, 3)];
        }

        $title = $card[0] ?? null;

        if ($title === null) {
            return null;
        }

        $location = $card[2] ?? null;
        $remote = $location !== null && preg_match('/\((remote|hybrid|on-site|à distance|hybride|sur site)\)\s*$/i', $location, $mode) === 1 ? $mode[1] : null;
        $salary = collect($details)->first(fn (string $line): bool => preg_match('/[€$£]|\d\s*k\b|\/yr|\/an\b/i', $line) === 1);

        return new IncomingOffer(
            source: SourceType::GmailLinkedin,
            title: $title,
            externalId: preg_match('#/jobs/view/(?:[^/?]*-)?(\d+)#', $link[1], $id) === 1 ? $id[1] : null,
            url: $link[1],
            company: $card[1] ?? null,
            location: $location,
            remote: $remote,
            salaryText: $salary,
            excerpt: implode("\n", array_merge($card, $details)),
            alertEmailId: $alertEmailId,
        );
    }

    /**
     * Non-empty lines, grouped by blank lines.
     *
     * @return list<list<string>>
     */
    private function paragraphs(string $text): array
    {
        $paragraphs = [];
        $current = [];

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);

            if ($line === '') {
                if ($current !== []) {
                    $paragraphs[] = $current;
                    $current = [];
                }

                continue;
            }

            $current[] = html_entity_decode($line, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if ($current !== []) {
            $paragraphs[] = $current;
        }

        return $paragraphs;
    }
}
