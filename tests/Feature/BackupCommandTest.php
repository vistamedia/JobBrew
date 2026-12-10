<?php

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
 * Every external program (mysqldump, gzip, sqlite3, tar) is faked: no real process runs.
 * The real backup is checked by hand with "make backup" (see the installation guide).
 */

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/jobbrew-backups-'.uniqid();
    $this->n8n = sys_get_temp_dir().'/jobbrew-n8n-'.uniqid();

    File::ensureDirectoryExists($this->n8n);
    File::put($this->n8n.'/database.sqlite', 'n8n');

    config([
        'jobbrew.backup.path' => $this->root,
        'jobbrew.backup.n8n_data_path' => $this->n8n,
        'jobbrew.backup.keep' => 14,
    ]);

    Process::preventStrayProcesses();

    $this->travelTo(Carbon::parse('2026-12-10 03:00:00'));
});

afterEach(function () {
    File::deleteDirectory($this->root);
    File::deleteDirectory($this->n8n);
});

function makeBackupFolder(string $root, Carbon $date): string
{
    $folder = $root.'/'.$date->format('Y-m-d_His');
    File::ensureDirectoryExists($folder);

    return $folder;
}

it('dumps MySQL and copies the n8n volume into a dated folder', function () {
    Process::fake();

    $this->artisan('app:backup')
        ->expectsOutputToContain('Sauvegarde créée : backups/2026-12-10_030000')
        ->assertSuccessful();

    $folder = $this->root.'/2026-12-10_030000';

    expect(File::isDirectory($folder))->toBeTrue();

    Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'mysqldump'
        && in_array('--result-file='.$folder.'/mysql.sql', $process->command, true)
        && end($process->command) === 'jobbrew_test'
        && ($process->environment['MYSQL_PWD'] ?? null) !== null
        && collect($process->command)->every(fn (string $argument): bool => ! str_starts_with($argument, '--password')));

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['gzip', '--best', $folder.'/mysql.sql']);

    Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'sqlite3'
        && $process->command[1] === $this->n8n.'/database.sqlite'
        && $process->command[2] === ".backup '{$folder}/n8n-database.sqlite'");

    Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'tar'
        && in_array('--file='.$folder.'/n8n-files.tar.gz', $process->command, true)
        && in_array('--directory='.$this->n8n, $process->command, true));
});

it('keeps the 14 newest backups and leaves other files alone', function () {
    Process::fake();

    foreach (range(1, 15) as $day) {
        makeBackupFolder($this->root, Carbon::create(2026, 11, $day, 3));
    }
    File::ensureDirectoryExists($this->root.'/notes');

    $this->artisan('app:backup')->assertSuccessful();

    $folders = collect(File::directories($this->root))->map(fn (string $folder): string => basename($folder));

    expect($folders)->toHaveCount(15)
        ->toContain('2026-12-10_030000', '2026-11-03_030000', 'notes')
        ->not->toContain('2026-11-01_030000')
        ->not->toContain('2026-11-02_030000');
});

it('skips the catch-up when the newest backup is recent', function () {
    Process::fake();
    makeBackupFolder($this->root, now()->subHours(2));

    $this->artisan('app:backup --if-older-than=25')->assertSuccessful();

    Process::assertNothingRan();
    expect(File::directories($this->root))->toHaveCount(1);
});

it('catches up when the newest backup is too old', function () {
    Process::fake();
    makeBackupFolder($this->root, now()->subHours(30));

    $this->artisan('app:backup --if-older-than=25')->assertSuccessful();

    expect(File::isDirectory($this->root.'/2026-12-10_030000'))->toBeTrue();
});

it('removes the partial backup when mysqldump fails', function () {
    Process::fake([
        '*mysqldump*' => Process::result(errorOutput: 'Access denied', exitCode: 2),
        '*' => Process::result(),
    ]);

    $this->artisan('app:backup')
        ->expectsOutputToContain('Sauvegarde échouée : mysqldump : Access denied')
        ->assertFailed();

    expect(File::directories($this->root))->toBeEmpty();
});

it('fails when the n8n volume is missing', function () {
    Process::fake();
    config(['jobbrew.backup.n8n_data_path' => '/nowhere']);

    $this->artisan('app:backup')
        ->expectsOutputToContain('volume n8n introuvable')
        ->assertFailed();

    expect(File::directories($this->root))->toBeEmpty();
});
