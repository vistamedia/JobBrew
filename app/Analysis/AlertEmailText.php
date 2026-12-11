<?php

namespace App\Analysis;

use App\Models\AlertEmail;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * The text of an alert e-mail as sent to the AI fallback: its text part when
 * it has one (decision 0042), otherwise its HTML part turned into text, each
 * link followed by its address in brackets. Nothing is opened: the HTML is
 * read as text, no image or link is loaded.
 */
final class AlertEmailText
{
    public static function of(AlertEmail $email): string
    {
        $text = trim((string) $email->body_text);

        return $text !== '' ? $text : self::fromHtml((string) $email->body_html);
    }

    public static function fromHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (iterator_to_array((new DOMXPath($document))->query('//script|//style|//head') ?: []) as $node) {
            $node->parentNode?->removeChild($node);
        }

        $text = self::walk($document->documentElement ?? $document);
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/ *\n */", "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    private static function walk(DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text .= $child->textContent;

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $inner = self::walk($child);
            $name = strtolower($child->nodeName);

            if ($name === 'a' && ($href = trim($child->getAttribute('href'))) !== '' && ! str_starts_with($href, 'mailto:')) {
                $inner = trim($inner) === '' ? "({$href})" : trim($inner)." ({$href})";
            }

            $text .= match ($name) {
                'br' => "\n",
                'p', 'div', 'tr', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'ul', 'ol' => "\n".$inner."\n",
                'td', 'th' => $inner.' ',
                default => $inner,
            };
        }

        return $text;
    }
}
