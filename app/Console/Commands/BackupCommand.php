<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Backs up MySQL and the n8n data volume into backups/, then keeps the newest ones (decision 0018).
 *
 * Each backup is a folder named after its date:
 *  - mysql.sql.gz          full dump of the application database;
 *  - n8n-database.sqlite   consistent copy of the n8n SQLite database;
 *  - n8n-files.tar.gz      the rest of the n8n volume (settings, binary data).
 */
#[Signature('app:backup {--if-older-than= : Only back up when the newest backup is older than this many hours}')]
#[Description('Back up the MySQL database and the n8n data volume into backups/')]
class BackupCommand extends Command
{
    private const string FOLDER_FORMAT = 'Y-m-d_His';

    public function handle(): int
    {
        $root = (string) config('jobbrew.backup.path');
        File::ensureDirectoryExists($root);

        $newest = $this->backups($root)->last();
        $maxAge = $this->option('if-older-than');

        if ($maxAge !== null && $newest !== null && $this->dateOf($newest)->gt(now()->subHours((int) $maxAge))) {
            $this->line('Dernière sauvegarde récente ('.basename($newest).') : rien à faire.');

            return self::SUCCESS;
        }

        $folder = $root.'/'.now()->format(self::FOLDER_FORMAT);
        File::ensureDirectoryExists($folder);

        try {
            $this->dumpMysql($folder.'/mysql.sql');
            $this->copyN8nData($folder);
        } catch (RuntimeException $exception) {
            File::deleteDirectory($folder);
            $this->error('Sauvegarde échouée : '.$exception->getMessage());

            return self::FAILURE;
        }

        $removed = $this->rotate($root);

        $this->info('Sauvegarde créée : backups/'.basename($folder));

        if ($removed > 0) {
            $this->line("Anciennes sauvegardes supprimées : {$removed}.");
        }

        return self::SUCCESS;
    }

    /**
     * Dumps the application database to $target, then compresses it to $target.gz.
     */
    private function dumpMysql(string $target): void
    {
        $connection = config('database.connections.'.config('database.default'));

        // MYSQL_PWD keeps the password out of the process list.
        $result = Process::timeout(600)
            ->env(['MYSQL_PWD' => (string) $connection['password']])
            ->run([
                'mysqldump',
                '--host='.$connection['host'],
                '--port='.$connection['port'],
                '--user='.$connection['username'],
                '--skip-ssl-verify-server-cert',
                '--single-transaction',
                '--no-tablespaces',
                '--routines',
                '--triggers',
                '--result-file='.$target,
                $connection['database'],
            ]);

        if ($result->failed()) {
            throw new RuntimeException('mysqldump : '.trim($result->errorOutput()));
        }

        Process::timeout(300)->run(['gzip', '--best', $target])->throw();
    }

    private function copyN8nData(string $folder): void
    {
        $source = (string) config('jobbrew.backup.n8n_data_path');

        if (! is_dir($source)) {
            throw new RuntimeException("volume n8n introuvable ({$source})");
        }

        // n8n writes to its SQLite database while running: ".backup" takes a consistent copy.
        if (is_file($source.'/database.sqlite')) {
            Process::timeout(300)->run([
                'sqlite3',
                $source.'/database.sqlite',
                ".backup '{$folder}/n8n-database.sqlite'",
            ])->throw();
        }

        Process::timeout(300)->run([
            'tar',
            '--create',
            '--gzip',
            '--file='.$folder.'/n8n-files.tar.gz',
            '--directory='.$source,
            '--exclude=./database.sqlite*',
            '.',
        ])->throw();
    }

    /**
     * Deletes the oldest backups beyond the configured number and returns how many were deleted.
     */
    private function rotate(string $root): int
    {
        $backups = $this->backups($root);
        $excess = $backups->count() - max(1, (int) config('jobbrew.backup.keep'));

        $backups->take(max(0, $excess))->each(fn (string $folder) => File::deleteDirectory($folder));

        return max(0, $excess);
    }

    /**
     * Backup folders, oldest first. Other files and folders are left alone.
     *
     * @return Collection<int, string>
     */
    private function backups(string $root): Collection
    {
        return collect(File::directories($root))
            ->filter(fn (string $folder): bool => preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}$/', basename($folder)) === 1)
            ->sort()
            ->values();
    }

    private function dateOf(string $folder): Carbon
    {
        return Carbon::createFromFormat(self::FOLDER_FORMAT, basename($folder));
    }
}
