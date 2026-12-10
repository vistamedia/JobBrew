<?php

/*
 * The decision log is the key document of autonomous work (DOCS/src/decisions/).
 * These tests keep every entry complete and listed in the index.
 */

function decisionFiles(): array
{
    return glob(dirname(__DIR__, 2).'/DOCS/src/decisions/[0-9][0-9][0-9][0-9]-*.md');
}

it('has decisions', function () {
    expect(decisionFiles())->not->toBeEmpty();
});

it('gives each decision every required part', function (string $file) {
    $content = file_get_contents($file);
    $number = substr(basename($file), 0, 4);

    expect($content)
        ->toStartWith("# {$number} — ")
        ->toContain('- **Date** : ', '- **Étape** : ', '- **Statut** : ')
        ->toContain("\n## Contexte\n", "\n## Options étudiées\n", "\n## Décision\n", "\n## Conséquences\n")
        ->toMatch('/^- \*\*Statut\*\* : (proposée|validée|remplacée par la décision \d{4})/m');

    // At least one alternative besides the retained option.
    expect(preg_match_all('/^### [A-Z]\. /m', $content))->toBeGreaterThanOrEqual(2)
        ->and($content)->toContain('(retenue');
})->with(fn (): array => decisionFiles());

it('numbers decisions without gaps', function () {
    $numbers = array_map(fn (string $file): int => (int) substr(basename($file), 0, 4), decisionFiles());

    expect($numbers)->toBe(range(1, count($numbers)));
});

it('lists every decision in the index', function () {
    $index = file_get_contents(dirname(__DIR__, 2).'/DOCS/src/decisions/README.md');

    foreach (decisionFiles() as $file) {
        expect($index)->toContain('('.basename($file).')');
    }
});
