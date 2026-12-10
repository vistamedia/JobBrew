<?php

namespace App\Ingestion\FranceTravail;

use InvalidArgumentException;
use JsonException;

/**
 * Cuts a France Travail search response into its offers, byte for byte (decision 0037).
 *
 * Decoding the response and encoding each offer again would change the text
 * (key order, number and character escaping): the offers are instead cut out
 * of the response as received, by a small scanner that follows strings and
 * brackets. Accepted bodies: {"resultats": [...], ...}, a bare list [...], or
 * a single offer {"id": ...}. An empty body (HTTP 204, no results) gives no offer.
 */
final class FranceTravailResponse
{
    /**
     * @return list<string> The JSON text of each offer, exactly as received.
     *
     * @throws InvalidArgumentException when the body is not JSON or not a search response.
     */
    public static function offers(string $body): array
    {
        if (trim($body) === '') {
            return [];
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('La réponse de France Travail n\'est pas un JSON valide : '.$exception->getMessage());
        }

        $start = strspn($body, " \t\n\r");

        if (is_array($decoded) && array_is_list($decoded)) {
            return self::elements($body, $start);
        }

        if (is_array($decoded) && array_key_exists('resultats', $decoded)) {
            if (! is_array($decoded['resultats'])) {
                throw new InvalidArgumentException('Le champ « resultats » de la réponse de France Travail n\'est pas une liste.');
            }

            return self::elements($body, self::valueStart($body, $start, 'resultats'));
        }

        if (is_array($decoded) && array_key_exists('id', $decoded)) {
            return [rtrim(substr($body, $start), " \t\n\r")];
        }

        throw new InvalidArgumentException('La réponse de France Travail ne contient ni « resultats » ni offre.');
    }

    /**
     * Elements of the JSON array opening at $start, as written.
     *
     * @return list<string>
     */
    private static function elements(string $json, int $start): array
    {
        $elements = [];
        $depth = 0;
        $inString = false;
        $escaped = false;
        $elementStart = null;

        for ($i = $start, $length = strlen($json); $i < $length; $i++) {
            $char = $json[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($depth === 1 && $elementStart === null && ! in_array($char, [' ', "\t", "\n", "\r", ',', ']'], true)) {
                $elementStart = $i;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '[' || $char === '{') {
                $depth++;
            } elseif ($char === ']' || $char === '}') {
                if ($depth === 1) {
                    if ($elementStart !== null) {
                        $elements[] = rtrim(substr($json, $elementStart, $i - $elementStart), " \t\n\r");
                    }

                    return $elements;
                }

                $depth--;
            } elseif ($char === ',' && $depth === 1) {
                $elements[] = rtrim(substr($json, $elementStart, $i - $elementStart), " \t\n\r");
                $elementStart = null;
            }
        }

        throw new InvalidArgumentException('Liste JSON non fermée dans la réponse de France Travail.');
    }

    /**
     * Position of the value of a key of the top-level object.
     */
    private static function valueStart(string $json, int $start, string $key): int
    {
        $depth = 0;

        for ($i = $start, $length = strlen($json); $i < $length; $i++) {
            $char = $json[$i];

            if ($char === '"') {
                $end = self::stringEnd($json, $i);

                if ($depth === 1) {
                    $after = $end + 1 + strspn($json, " \t\n\r", $end + 1);

                    if (($json[$after] ?? '') === ':' && json_decode(substr($json, $i, $end - $i + 1)) === $key) {
                        return $after + 1 + strspn($json, " \t\n\r", $after + 1);
                    }
                }

                $i = $end;
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } elseif ($char === '}' || $char === ']') {
                $depth--;
            }
        }

        throw new InvalidArgumentException("Clé « {$key} » introuvable dans la réponse de France Travail.");
    }

    /**
     * Position of the closing quote of the string opening at $start.
     */
    private static function stringEnd(string $json, int $start): int
    {
        for ($i = $start + 1, $length = strlen($json); $i < $length; $i++) {
            if ($json[$i] === '\\') {
                $i++;
            } elseif ($json[$i] === '"') {
                return $i;
            }
        }

        return $length - 1;
    }
}
