<?php

use Symfony\Component\Process\Process;

/*
 * No private data in the public repository (CLAUDE.md, decision 0020): when
 * the real master profile is on this computer, none of its private texts
 * (skills and proofs, experiences, identity, writing rules...) may appear in a
 * versioned file, prompts and test fixtures first. Search criteria may be
 * published. Skipped elsewhere (CI, clone).
 */

it('keeps every text of the real master profile out of the versioned files', function () {
    $path = dirname(__DIR__, 2).'/storage/app/private/profile.json';

    if (! is_file($path)) {
        $this->markTestSkipped('Pas de profil maître réel sur cet ordinateur.');
    }

    $profile = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    // Search criteria (places, contracts, salary, filters, roles, keywords) may be published (decision 0020).
    $settings = array_diff_key($profile['settings'] ?? [], array_flip(['locations', 'contracts', 'working_time', 'salary', 'exclusion_filters', 'target_roles', 'companies', 'verdict_rules', 'tracking']));
    $private = [$profile['identity'] ?? [], $profile['skills'] ?? [], $profile['experiences'] ?? [], $profile['cv_versions'] ?? [], $profile['pending'] ?? [], $settings];
    $texts = [];

    array_walk_recursive($private, function (mixed $value) use (&$texts): void {
        // Long texts only: short ones ("PHP", "CDI", "Paris") are publishable criteria (decision 0020).
        if (is_string($value) && mb_strlen($value) >= 40) {
            $texts[] = $value;
        }
    });

    $files = new Process(['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard'], dirname(__DIR__, 2));
    $files->mustRun();
    $found = [];

    foreach (array_filter(explode("\0", $files->getOutput())) as $file) {
        if (preg_match('#\.(png|pdf|gz|ico|woff2?|jpg)$#', $file) === 1 || ! is_file(dirname(__DIR__, 2).'/'.$file)) {
            continue;
        }

        $content = (string) file_get_contents(dirname(__DIR__, 2).'/'.$file);

        foreach ($texts as $text) {
            if (str_contains($content, $text)) {
                $found[] = "{$file} : « ".mb_substr($text, 0, 40).'… »';
            }
        }
    }

    expect($found)->toBe([]);
});
