<?php

namespace App\Dossier;

use App\Ingestion\Normalization\Text;
use App\Models\ProfileSetting;

/**
 * The forbidden terms of the master profile (profile_settings
 * "forbidden_terms"), looked for in every letter after each generation and
 * each edit (specification, "Garde-fous écrits dans le profil maître";
 * decision 0068): without case or accents, as whole words. The list is never
 * sent to Claude and never written in the repository: it contains names that
 * must not be published.
 */
final readonly class ForbiddenTerms
{
    /**
     * @param  list<string>  $terms
     */
    public function __construct(public array $terms) {}

    public static function current(): self
    {
        $terms = array_values(array_filter(
            array_map(fn (mixed $term): string => is_scalar($term) ? trim((string) $term) : '', (array) ProfileSetting::valueOf('forbidden_terms', [])),
            fn (string $term): bool => $term !== '',
        ));

        return new self($terms);
    }

    /**
     * The terms of the list found in the text, as written in the list.
     *
     * @return list<string>
     */
    public function find(?string $text): array
    {
        $folded = Text::fold($text);

        if ($folded === '') {
            return [];
        }

        return array_values(array_filter($this->terms, fn (string $term): bool => Text::containsPhrase($folded, $term)));
    }
}
