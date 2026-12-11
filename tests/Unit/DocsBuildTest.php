<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/*
 * "make docs" reprints only the PDF whose sources changed, and the continuous
 * integration fails when a PDF is older than its sources (decisions 0015 and
 * 0074). The real script runs on a tiny copy of DOCS/ (DOCS_ROOT).
 */

function buildDocs(string $root, string ...$arguments): Process
{
    $process = new Process(['node', dirname(__DIR__, 2).'/scripts/build-docs.mjs', ...$arguments], null, ['DOCS_ROOT' => $root]);
    $process->setTimeout(180)->run();

    return $process;
}

beforeEach(function () {
    $this->docsRoot = sys_get_temp_dir().'/jobbrew-docs-'.uniqid();
    $files = new Filesystem;

    $files->ensureDirectoryExists("{$this->docsRoot}/DOCS/src/decisions");
    $files->ensureDirectoryExists("{$this->docsRoot}/DOCS/assets");
    $files->copy(dirname(__DIR__, 2).'/DOCS/assets/jobbrew-logo.png', "{$this->docsRoot}/DOCS/assets/jobbrew-logo.png");

    foreach (['01-specification-fonctionnelle', '02-architecture-technique', '03-schema-base-de-donnees', '05-guide-installation', '06-guide-utilisation'] as $name) {
        $files->put("{$this->docsRoot}/DOCS/src/{$name}.md", "# {$name}\n\nTexte.\n");
    }

    $files->put("{$this->docsRoot}/DOCS/src/decisions/0001-essai.md", "# 0001 — Essai\n\n- **Date** : 2026-12-11\n- **Étape** : 8 — Vitrine\n- **Statut** : proposée\n");
    // A remote image, like the CI badge: printed as its text, the PDF is built without network.
    $files->put("{$this->docsRoot}/README.md", "# README\n\n[![CI](https://ci.invalid/badge.svg)](https://ci.invalid/runs)\n");
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->docsRoot);
});

it('builds the 7 PDF, then finds them up to date', function () {
    $build = buildDocs($this->docsRoot);

    expect($build->getExitCode())->toBe(0, $build->getErrorOutput())
        ->and(glob("{$this->docsRoot}/DOCS/*.pdf"))->toHaveCount(7);

    $check = buildDocs($this->docsRoot, '--check');

    expect($check->getExitCode())->toBe(0, $check->getErrorOutput())
        ->and($check->getOutput())->toContain('Les 7 PDF de DOCS/ sont à jour.')
        ->and(buildDocs($this->docsRoot)->getOutput())->not->toContain('généré');
});

it('fails the check when a source changed or a PDF is missing, and writes nothing', function () {
    expect(buildDocs($this->docsRoot)->getExitCode())->toBe(0);

    file_put_contents("{$this->docsRoot}/DOCS/src/05-guide-installation.md", "\nAjout.\n", FILE_APPEND);
    unlink("{$this->docsRoot}/DOCS/06-guide-utilisation.pdf");
    $hashes = file_get_contents("{$this->docsRoot}/DOCS/src/pdf-hashes.json");

    $check = buildDocs($this->docsRoot, '--check');

    expect($check->getExitCode())->toBe(1)
        ->and($check->getErrorOutput())
        ->toContain('DOCS/05-guide-installation.pdf ne correspond plus à ses sources', 'DOCS/06-guide-utilisation.pdf ne correspond plus')
        ->not->toContain('01-specification-fonctionnelle')
        ->and(file_get_contents("{$this->docsRoot}/DOCS/src/pdf-hashes.json"))->toBe($hashes)
        ->and(file_exists("{$this->docsRoot}/DOCS/06-guide-utilisation.pdf"))->toBeFalse();
});
