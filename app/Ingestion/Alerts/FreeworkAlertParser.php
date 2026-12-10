<?php

namespace App\Ingestion\Alerts;

use App\Enums\SourceType;
use App\Ingestion\IncomingOffer;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Free-Work job alerts (jobs@free-work.com).
 *
 * An e-mail holds one section per alert ("6 nouvelles offres correspondant à
 * votre alerte PHP - CDI - France"), each offer giving its title, its contracts,
 * then the duration, salary, daily rate and place. Free-Work gives no company.
 * Any other Free-Work e-mail (newsletter) holds no alert offer: it gives none
 * (decision 0042). The text part is read; the HTML part when there is no text.
 */
final class FreeworkAlertParser implements AlertParser
{
    private const string ALERT_MARKER = 'correspondant à votre alerte';

    public function name(): string
    {
        return 'freework';
    }

    public function supports(string $domain): bool
    {
        return AlertParsers::belongsTo($domain, 'free-work.com');
    }

    public function parse(?string $text, ?string $html, ?int $alertEmailId = null): array
    {
        if (filled($text)) {
            return str_contains($text, self::ALERT_MARKER) ? $this->fromText($text, $alertEmailId) : [];
        }

        return filled($html) && str_contains($html, self::ALERT_MARKER) ? $this->fromHtml($html, $alertEmailId) : [];
    }

    /**
     * @return list<IncomingOffer>
     */
    private function fromText(string $text, ?int $alertEmailId): array
    {
        $offers = [];
        $sections = explode(self::ALERT_MARKER, str_replace("\r\n", "\n", $text));
        array_shift($sections);

        foreach ($sections as $section) {
            $alert = preg_match('/^\s*\*\*(.+?)\*\*/u', $section, $name) === 1 ? self::clean($name[1]) : null;

            preg_match_all('/-\s*\[\s*\*\*(.+?)\*\*\s*(.*?)\s*\]\((https?:\/\/[^)\s]+)\)/su', $section, $items, PREG_SET_ORDER);

            foreach ($items as [, $head, $details, $url]) {
                $offers[] = $this->offer(self::clean($head), self::clean($details), $url, $alert, $alertEmailId, doubleSpaced: $head);
            }
        }

        return $offers;
    }

    /**
     * @return list<IncomingOffer>
     */
    private function fromHtml(string $html, ?int $alertEmailId): array
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $offers = [];

        $links = $xpath->query('//li/a[.//span[contains(@class, "contractor") or contains(@class, "worker")]]');

        foreach ($links === false ? [] : $links as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $bold = $xpath->query('.//b', $link)?->item(0);
            $span = $xpath->query('.//span', $link)?->item(0);
            $alert = $xpath->query('preceding::span[contains(@class, "alerts") and contains(@class, "title")][1]', $link)?->item(0);

            $contracts = self::clean($span?->textContent ?? '');
            $title = self::clean(preg_replace('/\s*-\s*$/u', '', str_replace((string) $span?->textContent, '', (string) $bold?->textContent)) ?? '');
            $details = self::clean(str_replace((string) $bold?->textContent, '', $link->textContent));

            $offers[] = $this->offer(
                $title.' - '.$contracts,
                $details,
                self::unwrapRedirect($link->getAttribute('href')),
                $alert === null ? null : self::clean($alert->textContent),
                $alertEmailId,
                doubleSpaced: $title.' -  '.$contracts,
            );
        }

        return $offers;
    }

    /**
     * @param  string  $doubleSpaced  Head as written, where " -  " (two spaces) sets the contracts apart.
     */
    private function offer(string $head, string $details, string $url, ?string $alert, ?int $alertEmailId, string $doubleSpaced): IncomingOffer
    {
        [$title, $contracts] = self::splitHead($head, $doubleSpaced);
        $segments = preg_split('/\s+-\s+/u', $details) ?: [];
        $location = null;
        $salary = null;

        foreach ($segments as $segment) {
            if ($salary === null && preg_match('/\d\s*k\b/iu', $segment) === 1) {
                $salary = $segment;
            }
        }

        $last = end($segments);

        if ($last !== false && preg_match('/€|\bmois\b|^\d+\s*(jours?|ans?)$/u', $last) !== 1) {
            $location = $last;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        return new IncomingOffer(
            source: SourceType::GmailFreework,
            title: $title,
            externalId: $path === '' ? null : basename(rtrim($path, '/')),
            url: $url,
            location: $location,
            contractType: $contracts,
            salaryText: $salary,
            excerpt: implode("\n", array_filter([$head, $details, $alert === null ? null : "Alerte : {$alert}"])),
            alertEmailId: $alertEmailId,
        );
    }

    /**
     * Title and contracts: "Développeur PHP / Laravel - API - F/H -  CDI, Freelance".
     *
     * @return array{0: string, 1: ?string}
     */
    private static function splitHead(string $head, string $doubleSpaced): array
    {
        $raw = html_entity_decode(str_replace("\n", ' ', $doubleSpaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('/^(.*)\s-\s{2,}(\S.*)$/su', trim($raw), $match) === 1) {
            return [self::clean($match[1]), self::clean($match[2])];
        }

        if (preg_match('/^(.*)\s+-\s+([^-]+)$/u', $head, $match) === 1) {
            return [trim($match[1]), trim($match[2])];
        }

        return [$head, null];
    }

    /**
     * Target of a Mailjet tracking link, decoded locally (the link is never opened).
     */
    private static function unwrapRedirect(string $url): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (! str_ends_with($host, 'mjt.lu') || preg_match('#/lnk/[^/]+/\d+/[^/]+/([A-Za-z0-9_-]+)#', $url, $match) !== 1) {
            return $url;
        }

        $target = base64_decode(strtr($match[1], '-_', '+/'), true);

        return is_string($target) && preg_match('#^https?://#', $target) === 1 ? $target : $url;
    }

    private static function clean(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
