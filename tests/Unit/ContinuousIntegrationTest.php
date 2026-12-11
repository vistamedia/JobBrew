<?php

/*
 * The GitHub Actions workflow runs the checks of the specification on every
 * push, in the project's Docker image, without any secret and without starting
 * what would reach the outside world (decision 0073).
 */

function ciWorkflow(): string
{
    return file_get_contents(dirname(__DIR__, 2).'/.github/workflows/ci.yml');
}

it('runs on every push', function () {
    expect(ciWorkflow())->toMatch('/^on:\n  push:\n/m');
});

it('runs every check of the specification', function (string $command) {
    expect(ciWorkflow())->toContain("run: docker compose exec -T app {$command}\n");
})->with([
    'Laravel Pint' => './vendor/bin/pint --test',
    'documented schema' => 'php artisan docs:schema --check',
    'PDF up to date' => 'node scripts/build-docs.mjs --check',
    'Pest tests' => './vendor/bin/pest --testsuite=Unit,Feature,Integration',
    'browser tests' => './vendor/bin/pest --testsuite=Browser',
]);

it('builds the image of docker-compose.yml', function () {
    $compose = file_get_contents(dirname(__DIR__, 2).'/docker-compose.yml');

    expect($compose)->toContain("    context: docker/app\n", "  image: jobbrew-app:local\n")
        ->and(ciWorkflow())->toContain("          context: docker/app\n", "          tags: jobbrew-app:local\n");
});

it('starts neither n8n, the queue nor the scheduler', function () {
    preg_match_all('/docker compose up (.+)$/m', ciWorkflow(), $matches);

    expect($matches[1])->toBe(['-d --no-build --wait --wait-timeout 900 app'])
        ->and(ciWorkflow())->not->toMatch('/docker compose (?:start|run|restart)\b/')
        ->not->toContain('make up', 'make test', 'make docs');
});

it('uses no secret', function () {
    expect(ciWorkflow())
        ->not->toContain('secrets.', 'CLAUDE_CODE_OAUTH_TOKEN', 'ANTHROPIC_API_KEY', 'N8N_WEBHOOK_SECRET=')
        ->toContain("permissions:\n  contents: read\n");
});

it('keeps the screenshots of failed browser tests', function () {
    expect(ciWorkflow())->toMatch('/if: failure\(\)\n        uses: actions\/upload-artifact@v\d+\n        with:\n          name: [a-z-]+\n          path: tests\/Browser\/Screenshots\//');
});
