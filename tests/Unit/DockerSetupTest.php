<?php

/*
 * Guards on the Docker setup and on the absolute rules of CLAUDE.md.
 */

function projectFile(string $path): string
{
    return file_get_contents(dirname(__DIR__, 2).'/'.$path);
}

it('publishes ports on 127.0.0.1 only', function () {
    preg_match_all('/^\s+- "([^"]+:\d+)"\s*$/m', projectFile('docker-compose.yml'), $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach ($matches[1] as $mapping) {
        expect($mapping)->toStartWith('127.0.0.1:');
    }
});

it('restarts every service unless stopped', function () {
    $compose = projectFile('docker-compose.yml');

    preg_match('/^services:\n(.*?)^volumes:/ms', $compose, $section);
    preg_match_all('/^  ([a-z0-9-]+):$/m', $section[1], $services);

    // The app, queue and scheduler services inherit it from the x-laravel anchor.
    $inherited = substr_count($section[1], '<<: *laravel');
    $explicit = substr_count($section[1], 'restart: unless-stopped');

    expect($services[1])->toEqualCanonicalizing(['app', 'queue', 'scheduler', 'web', 'db', 'redis', 'n8n', 'mailpit'])
        ->and($inherited + $explicit)->toBe(count($services[1]))
        ->and($compose)->toMatch('/x-laravel: &laravel\n(?:.*\n)*?  restart: unless-stopped/');
});

it('uses the Europe/Paris timezone everywhere', function () {
    $env = projectFile('.env.example');

    expect($env)->toContain("TZ=Europe/Paris\n", "APP_TIMEZONE=Europe/Paris\n")
        ->and(projectFile('docker-compose.yml'))->toContain('GENERIC_TIMEZONE: ${TZ:-Europe/Paris}');
});

it('documents every secret of the specification in .env.example', function () {
    $env = projectFile('.env.example');

    foreach (['CLAUDE_CODE_OAUTH_TOKEN', 'ANTHROPIC_API_KEY', 'N8N_API_TOKEN', 'N8N_WEBHOOK_SECRET', 'N8N_ENCRYPTION_KEY', 'DB_PASSWORD', 'APP_KEY'] as $key) {
        expect($env)->toMatch("/^{$key}=\$/m");
    }
});

it('keeps private files out of Git', function () {
    $ignored = explode("\n", projectFile('.gitignore'));

    expect($ignored)->toContain('.env', 'storage/app/private/', 'backups/', 'DOCS/private/', '.claude/settings.local.json');
});

it('installs the Playwright browser that matches the npm package', function () {
    $package = json_decode(projectFile('package.json'), true);

    preg_match('/^ARG PLAYWRIGHT_VERSION=(.+)$/m', projectFile('docker/app/Dockerfile'), $matches);

    expect($matches[1])->toBe($package['devDependencies']['playwright']);
});

it('pins the Claude Code CLI version and disables its auto-update (decision 0008)', function () {
    $dockerfile = projectFile('docker/app/Dockerfile');

    expect($dockerfile)->toMatch('/^ARG CLAUDE_CODE_VERSION=\d+\.\d+\.\d+$/m')
        ->toContain('DISABLE_AUTOUPDATER=1')
        ->toContain('https://claude.ai/install.sh | bash -s "${CLAUDE_CODE_VERSION}"');
});
