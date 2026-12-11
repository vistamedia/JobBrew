<?php

namespace App\Ai;

/**
 * Reads the JSON object of an answer given as text: the whole text, or the
 * text between ```json fences when the model wrapped it.
 */
final class JsonText
{
    /**
     * @return array<string, mixed>|null
     */
    public static function decodeObject(?string $text): ?array
    {
        $text = trim((string) $text);

        if ($text === '') {
            return null;
        }

        $candidates = [$text];

        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $text, $match) === 1) {
            $candidates[] = $match[1];
        }

        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $candidates[] = substr($text, $start, $end - $start + 1);
        }

        foreach ($candidates as $candidate) {
            $decoded = json_decode($candidate, true);

            if (is_array($decoded) && ! array_is_list($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
