<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Reads an .eml file into what n8n sends to POST /api/alerts/ingest: sender,
 * subject, date, headers, HTML and text bodies (decision 0041).
 *
 * A small MIME reader for the test fixtures: nested multipart bodies,
 * quoted-printable and base64 transfer encodings, encoded-word headers.
 */
final class EmlFile
{
    /**
     * @return array{message_id: string, sender: string, subject: ?string, received_at: ?string, headers: array<string, string>, html: ?string, text: ?string}
     */
    public static function payload(string $path, ?string $gmailId = null): array
    {
        $message = self::parse(self::read($path));
        $headers = $message['headers'];

        return [
            'message_id' => $gmailId ?? substr(hash('sha256', basename($path)), 0, 16),
            'sender' => $headers['from'] ?? '',
            'subject' => $headers['subject'] ?? null,
            'received_at' => isset($headers['date']) ? date(DATE_ATOM, strtotime($headers['date'])) : null,
            'headers' => $headers,
            'html' => $message['html'],
            'text' => $message['text'],
        ];
    }

    public static function fixture(string $name): string
    {
        return dirname(__DIR__).'/fixtures/emails/'.$name;
    }

    /**
     * @return array{headers: array<string, string>, html: ?string, text: ?string}
     */
    public static function parse(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        [$headers, $body] = self::split($raw);
        $result = ['headers' => $headers, 'html' => null, 'text' => null];

        self::collect($headers, $body, $result);

        return $result;
    }

    private static function read(string $path): string
    {
        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Fichier introuvable : {$path}");
        }

        return $raw;
    }

    /**
     * @return array{0: array<string, string>, 1: string}
     */
    private static function split(string $raw): array
    {
        $position = strpos($raw, "\n\n");
        $head = $position === false ? $raw : substr($raw, 0, $position);
        $body = $position === false ? '' : substr($raw, $position + 2);
        $headers = [];
        $current = null;

        foreach (explode("\n", $head) as $line) {
            if ($current !== null && ($line[0] ?? '') !== '' && in_array($line[0], [' ', "\t"], true)) {
                $headers[$current] .= ' '.trim($line);

                continue;
            }

            if (! str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $current = strtolower(trim($name));
            $headers[$current] = isset($headers[$current]) ? $headers[$current].', '.trim($value) : trim($value);
        }

        return [array_map(fn (string $value): string => iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $value, $headers), $body];
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array{headers: array<string, string>, html: ?string, text: ?string}  $result
     */
    private static function collect(array $headers, string $body, array &$result): void
    {
        $type = strtolower($headers['content-type'] ?? 'text/plain');

        if (str_starts_with($type, 'multipart/')) {
            if (preg_match('/boundary="?([^";]+)"?/i', $headers['content-type'], $match) !== 1) {
                return;
            }

            $parts = explode("\n--".$match[1], "\n".$body);
            array_shift($parts);

            foreach ($parts as $part) {
                if (str_starts_with($part, '--')) {
                    break;
                }

                [$partHeaders, $partBody] = self::split(ltrim(substr($part, strpos($part, "\n") ?: 0), "\n"));
                self::collect($partHeaders, $partBody, $result);
            }

            return;
        }

        $field = match (true) {
            str_starts_with($type, 'text/html') => 'html',
            str_starts_with($type, 'text/plain') => 'text',
            default => null,
        };

        if ($field === null || $result[$field] !== null) {
            return;
        }

        $content = match (strtolower(trim($headers['content-transfer-encoding'] ?? ''))) {
            'quoted-printable' => quoted_printable_decode($body),
            'base64' => base64_decode($body),
            default => $body,
        };

        $charset = preg_match('/charset="?([^";]+)"?/i', $type, $match) === 1 ? $match[1] : 'utf-8';
        $result[$field] = strtolower($charset) === 'utf-8' ? $content : mb_convert_encoding($content, 'UTF-8', $charset);
    }
}
