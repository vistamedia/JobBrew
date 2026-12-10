<?php

namespace App\Ingestion\Normalization;

/**
 * Similarity of two full texts, to recognise a repost whose title or place
 * changed slightly (decision 0040).
 *
 * Dice coefficient on the pairs of consecutive words of the folded texts:
 * 1.0 for the same words in the same order, still above 0.9 when a few words
 * change in a long text. Fast enough to compare a new offer with every known one.
 */
final class TextSimilarity
{
    public static function ratio(?string $a, ?string $b): float
    {
        $pairsA = self::pairs($a);
        $pairsB = self::pairs($b);
        $total = array_sum($pairsA) + array_sum($pairsB);

        if ($total === 0) {
            return 0.0;
        }

        $common = 0;

        foreach ($pairsA as $pair => $count) {
            $common += min($count, $pairsB[$pair] ?? 0);
        }

        return 2 * $common / $total;
    }

    /**
     * Number of word pairs, to skip texts whose length alone rules out the threshold.
     */
    public static function size(?string $text): int
    {
        return max(0, count(self::words($text)) - 1);
    }

    /**
     * Fingerprint of a full text: equal for texts that differ only by case, accents or punctuation.
     */
    public static function hash(?string $text): ?string
    {
        $folded = Text::fold($text);

        return $folded === '' ? null : hash('sha256', $folded);
    }

    /**
     * @return array<string, int>
     */
    private static function pairs(?string $text): array
    {
        $words = self::words($text);
        $pairs = [];

        for ($i = 0, $last = count($words) - 1; $i < $last; $i++) {
            $pair = $words[$i].' '.$words[$i + 1];
            $pairs[$pair] = ($pairs[$pair] ?? 0) + 1;
        }

        return $pairs;
    }

    /**
     * @return list<string>
     */
    private static function words(?string $text): array
    {
        $folded = Text::fold($text);

        return $folded === '' ? [] : explode(' ', $folded);
    }
}
