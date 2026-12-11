<?php

namespace App\Dossier;

use App\Models\ProfileSetting;

/**
 * The rules of a cover letter that JobBrew checks itself, read from the master
 * profile (decision 0066): its length in words, signature included
 * (writing_rules.letter.length_words, 150 to 200 by default), and the
 * signature (writing_rules.letter.signature, or the name of the identity).
 *
 * Claude never signs and never receives the name: JobBrew adds the signature.
 */
final readonly class LetterRules
{
    public const int DEFAULT_MIN_WORDS = 150;

    public const int DEFAULT_MAX_WORDS = 200;

    public function __construct(
        public int $minWords,
        public int $maxWords,
        public string $signature,
    ) {}

    public static function current(): self
    {
        $writing = (array) ProfileSetting::valueOf('writing_rules', []);
        $letter = (array) ($writing['letter'] ?? []);
        $length = $letter['length_words'] ?? null;
        [$min, $max] = is_array($length) && count($length) === 2 && is_numeric($length[0]) && is_numeric($length[1])
            ? [(int) min($length), (int) max($length)]
            : [self::DEFAULT_MIN_WORDS, self::DEFAULT_MAX_WORDS];
        $signature = trim((string) ($letter['signature'] ?? ''));

        if ($signature === '') {
            $signature = trim((string) (((array) ProfileSetting::valueOf('identity', []))['name'] ?? ''));
        }

        return new self($min, $max, $signature);
    }

    /** Fewest words Claude writes, the signature being added by JobBrew. */
    public function bodyMinWords(): int
    {
        return max(1, $this->minWords - LetterText::words($this->signature));
    }

    /** Most words Claude writes, the signature being added by JobBrew. */
    public function bodyMaxWords(): int
    {
        return max($this->bodyMinWords(), $this->maxWords - LetterText::words($this->signature));
    }

    /**
     * The letter as Claude wrote it, with the signature of the profile below.
     */
    public function sign(string $body): string
    {
        $body = rtrim(str_replace("\r\n", "\n", $body));

        return $this->signature === '' ? $body : $body."\n\n".$this->signature;
    }
}
