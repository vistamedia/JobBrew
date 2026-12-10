<?php

namespace App\Ingestion\Normalization;

use Normalizer;
use Transliterator;

/**
 * Text folding shared by deduplication, filters and place lookup: lower case,
 * no accents, no punctuation, single spaces. "+" and "#" are kept for C++ and C#.
 */
final class Text
{
    public static function fold(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        static $transliterator = null;
        $transliterator ??= Transliterator::create('Any-Latin; Latin-ASCII; Lower()');

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text;
        $text = $transliterator?->transliterate($text) ?: mb_strtolower($text);
        $text = preg_replace('/[^a-z0-9+#]+/', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    /**
     * Whether the folded text contains the folded phrase as whole words.
     */
    public static function containsPhrase(string $foldedText, string $phrase): bool
    {
        $phrase = self::fold($phrase);

        if ($phrase === '' || $foldedText === '') {
            return false;
        }

        return str_contains(" {$foldedText} ", " {$phrase} ");
    }

    /**
     * First phrase of the list found in the text, or null.
     *
     * @param  list<string>  $phrases
     */
    public static function firstPhrase(?string $text, array $phrases): ?string
    {
        $folded = self::fold($text);

        foreach ($phrases as $phrase) {
            if (self::containsPhrase($folded, $phrase)) {
                return $phrase;
            }
        }

        return null;
    }

    /**
     * Removes the given words from a folded text.
     *
     * @param  list<string>  $words
     */
    public static function withoutWords(string $folded, array $words): string
    {
        $kept = array_filter(explode(' ', $folded), fn (string $word): bool => $word !== '' && ! in_array($word, $words, true));

        return implode(' ', $kept);
    }
}
