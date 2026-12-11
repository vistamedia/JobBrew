<?php

namespace App\Dossier;

/**
 * Word count of a letter (decision 0066): a word is a run of characters
 * without spaces that contains a letter or a digit. "l'offre" and
 * "c'est-à-dire" count as one word, like in a word processor; a dash or a
 * punctuation mark standing alone counts for none.
 */
final class LetterText
{
    public static function words(string $text): int
    {
        $tokens = preg_split('/\s+/u', trim($text), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return count(array_filter($tokens, fn (string $token): bool => preg_match('/[\p{L}\p{N}]/u', $token) === 1));
    }
}
