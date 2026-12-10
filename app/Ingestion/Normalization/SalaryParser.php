<?php

namespace App\Ingestion\Normalization;

/**
 * Reads a yearly gross salary range, in euros, from the salary text of an offer.
 *
 * Understands France Travail ("Annuel de 45000.0 Euros à 52000.0 Euros sur 12 mois",
 * "Mensuel de 2500.0 Euros sur 13 mois", "Horaire de 11.88 Euros"), alerts
 * ("40k-48k €", "€45K/yr - €55K/yr", "40k - 56k €⁄an") and free text
 * ("45 000 à 52 000 € brut par an"). A daily rate is not a salary: it gives nothing.
 */
final class SalaryParser
{
    /** Monthly hours of a full-time job in France (35 hours a week). */
    private const float MONTHLY_HOURS = 151.67;

    /**
     * @return array{min: ?int, max: ?int}
     */
    public static function parse(?string $text): array
    {
        $none = ['min' => null, 'max' => null];
        $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $folded = Text::fold($text);

        if ($folded === '') {
            return $none;
        }

        $months = preg_match('/\bsur (\d{1,2}) mois\b/', $folded, $match) === 1 ? (int) $match[1] : 12;
        $text = preg_replace('/\bsur\s+\d{1,2}\s+mois\b/iu', '', $text) ?? $text;
        $folded = preg_replace('/\bsur \d{1,2} mois\b/', '', $folded) ?? $folded;
        [$amounts, $thousands] = self::amounts($text);

        if ($amounts === []) {
            return $none;
        }

        $factor = match (self::period($folded, $amounts, $thousands)) {
            'year' => 1.0,
            'month' => (float) $months,
            'hour' => self::MONTHLY_HOURS * $months,
            default => null,
        };

        if ($factor === null) {
            return $none;
        }

        $values = array_map(fn (float $amount): int => (int) round($amount * $factor), $amounts);

        if (count($values) === 1 && preg_match('/\b(a partir de|des|minimum|min|from)\b/', $folded) === 1) {
            return ['min' => $values[0], 'max' => null];
        }

        if (count($values) === 1 && preg_match('/\b(jusqu a|maximum|max|up to)\b/', $folded) === 1) {
            return ['min' => null, 'max' => $values[0]];
        }

        return ['min' => min($values), 'max' => max($values)];
    }

    /**
     * Amounts in euros, at most two (a range), "k" multiplied out.
     *
     * @return array{0: list<float>, 1: bool}
     */
    private static function amounts(string $text): array
    {
        // Thousands written with a space, a no-break space, a dot or a comma, or a plain number.
        $pattern = '/(?<![\d.,])(\d{1,3}(?:[ \x{00A0}\x{202F}.,]\d{3})+|\d+(?:[.,]\d+)?)\s*([kK](?![a-zA-Z]))?/u';
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER);

        $amounts = [];
        $thousands = false;

        foreach (array_slice($matches, 0, 2) as $match) {
            $number = $match[1];
            $value = preg_match('/^\d{1,3}(?:[ \x{00A0}\x{202F}.,]\d{3})+$/u', $number) === 1
                ? (float) preg_replace('/\D/', '', $number)
                : (float) str_replace(',', '.', $number);

            if (($match[2] ?? '') !== '') {
                $value *= 1000;
                $thousands = true;
            }

            if ($value > 0) {
                $amounts[] = $value;
            }
        }

        // "45-52 k€": the "k" applies to both ends of the range.
        if ($thousands) {
            $amounts = array_map(fn (float $amount): float => $amount < 1000 ? $amount * 1000 : $amount, $amounts);
        }

        return [$amounts, $thousands];
    }

    /**
     * @param  list<float>  $amounts
     */
    private static function period(string $folded, array $amounts, bool $thousands): ?string
    {
        return match (true) {
            preg_match('/\b(annuel|annuelle|an|annee|yr|year|annum|annual|pa)\b/', $folded) === 1 => 'year',
            preg_match('/\b(mensuel|mensuelle|mois|month|monthly|mo)\b/', $folded) === 1 => 'month',
            preg_match('/\b(horaire|heure|hour|hourly|hr|h)\b/', $folded) === 1 => 'hour',
            preg_match('/\b(jour|journalier|journaliere|tjm|day|daily|j)\b/', $folded) === 1 => null,
            $thousands, max($amounts) >= 10000 => 'year',
            max($amounts) >= 1000 => 'month',
            default => null,
        };
    }
}
