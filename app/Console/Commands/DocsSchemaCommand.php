<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Writes DOCS/src/03-schema-base-de-donnees.md from the test database (decision 0016).
 *
 * The test database is rebuilt with every migration, then read back from
 * information_schema. Table and column descriptions come from the comments
 * written in the migrations, so the document is never edited by hand.
 */
#[Signature('docs:schema {--check : Fail when the document is out of date or a column has no description}')]
#[Description('Generate the database schema document from the test database')]
class DocsSchemaCommand extends Command
{
    private const string CONNECTION = 'schema_docs';

    /** Laravel's own bookkeeping table, mentioned but not detailed. */
    private const array IGNORED_TABLES = ['migrations'];

    public function handle(): int
    {
        $database = (string) config('jobbrew.docs.test_database');
        $default = config('database.connections.'.config('database.default'));

        // Rebuilding the schema wipes the target database: only ever touch a "*_test" one.
        if (! str_ends_with($database, '_test')) {
            $this->error("« {$database} » n'est pas une base de test (son nom doit finir par _test) : rien n'a été touché.");

            return self::FAILURE;
        }

        config(['database.connections.'.self::CONNECTION => array_merge($default, ['database' => $database])]);

        $this->callSilently('migrate:fresh', ['--database' => self::CONNECTION, '--force' => true]);

        $tables = $this->readTables($database);
        DB::purge(self::CONNECTION);

        $markdown = $this->render($tables);
        $undocumented = $this->undocumented($tables);
        $path = (string) config('jobbrew.docs.schema_document');

        if ($this->option('check')) {
            return $this->check($path, $markdown, $undocumented);
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $markdown);
        $this->info('Schéma écrit dans '.str_replace(base_path().'/', '', $path).' ('.$tables->count().' tables).');

        foreach ($undocumented as $item) {
            $this->warn("Sans description : {$item}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $undocumented
     */
    private function check(string $path, string $markdown, array $undocumented): int
    {
        $failed = false;

        if (! File::exists($path) || File::get($path) !== $markdown) {
            $this->error('Le document du schéma ne correspond plus aux migrations : lancez « make docs ».');
            $failed = true;
        }

        foreach ($undocumented as $item) {
            $this->error("Sans description : {$item} (ajoutez ->comment() dans la migration).");
            $failed = true;
        }

        if (! $failed) {
            $this->info('Le document du schéma est à jour.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return Collection<int, array{name: string, comment: ?string, columns: array, indexes: array, foreign_keys: array}>
     */
    private function readTables(string $database): Collection
    {
        $schema = Schema::connection(self::CONNECTION);

        return collect($schema->getTables($database))
            ->reject(fn (array $table): bool => in_array($table['name'], self::IGNORED_TABLES, true))
            ->sortBy('name')
            ->values()
            ->map(fn (array $table): array => [
                'name' => $table['name'],
                'comment' => $table['comment'] ?: null,
                'columns' => $schema->getColumns($table['name']),
                'indexes' => $schema->getIndexes($table['name']),
                'foreign_keys' => $schema->getForeignKeys($table['name']),
            ]);
    }

    /**
     * @param  Collection<int, array>  $tables
     * @return list<string>
     */
    private function undocumented(Collection $tables): array
    {
        $missing = [];

        foreach ($tables as $table) {
            if ($table['comment'] === null) {
                $missing[] = "table {$table['name']}";
            }

            foreach ($table['columns'] as $column) {
                if ($column['comment'] === null) {
                    $missing[] = "{$table['name']}.{$column['name']}";
                }
            }
        }

        return $missing;
    }

    /**
     * @param  Collection<int, array>  $tables
     */
    private function render(Collection $tables): string
    {
        $lines = [
            '# Schéma de la base de données',
            '',
            'Ce document est produit par `php artisan docs:schema`, lancé par `make docs`, à partir de la base de test après toutes les migrations. Il ne se modifie jamais à la main : la description de chaque table et de chaque champ vient des commentaires écrits dans les migrations, en anglais comme le reste du code (décision 0016).',
            '',
            'La table technique `migrations`, qui enregistre les migrations appliquées, n\'est pas détaillée.',
            '',
            '## Vue d\'ensemble',
            '',
            '| Table | Rôle |',
            '| --- | --- |',
        ];

        foreach ($tables as $table) {
            $lines[] = "| [`{$table['name']}`](#table-{$table['name']}) | ".$this->cell($table['comment']).' |';
        }

        array_push($lines, '', '## Diagramme entité-relation', '', '```mermaid', 'erDiagram');

        foreach ($tables as $table) {
            $lines[] = "    {$table['name']} {";

            foreach ($table['columns'] as $column) {
                $keys = $this->keysOf($table, $column['name']);
                $lines[] = rtrim("        {$column['type_name']} {$column['name']} ".implode(', ', $keys));
            }

            $lines[] = '    }';
        }

        foreach ($tables as $table) {
            foreach ($table['foreign_keys'] as $foreignKey) {
                $nullable = collect($table['columns'])
                    ->whereIn('name', $foreignKey['columns'])
                    ->contains('nullable', true);

                // Parent table on the left: one (or zero, when nullable) parent for many children.
                $lines[] = sprintf(
                    '    %s %s--o{ %s : "%s"',
                    $foreignKey['foreign_table'],
                    $nullable ? '|o' : '||',
                    $table['name'],
                    implode(', ', $foreignKey['columns']),
                );
            }
        }

        array_push($lines, '```', '', '## Détail des tables');

        foreach ($tables as $table) {
            array_push(
                $lines,
                '',
                "<a id=\"table-{$table['name']}\"></a>",
                '',
                "### `{$table['name']}`",
                '',
                $this->cell($table['comment']),
                '',
                '| Champ | Type | Vide permis | Défaut | Description |',
                '| --- | --- | --- | --- | --- |',
            );

            foreach ($table['columns'] as $column) {
                $type = '`'.$column['type'].'`'.($column['auto_increment'] ? ', auto-incrément' : '');
                $default = $column['default'] === null ? '' : '`'.$column['default'].'`';

                $lines[] = sprintf(
                    '| `%s` | %s | %s | %s | %s |',
                    $column['name'],
                    $type,
                    $column['nullable'] ? 'oui' : 'non',
                    $default,
                    $this->cell($column['comment']),
                );
            }

            $lines[] = '';
            $lines[] = '**Index** : '.$this->describeIndexes($table['indexes']).'.';
            $lines[] = '';
            $lines[] = '**Clés étrangères** : '.$this->describeForeignKeys($table['foreign_keys']).'.';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return list<string>
     */
    private function keysOf(array $table, string $column): array
    {
        $keys = [];

        foreach ($table['indexes'] as $index) {
            if ($index['primary'] && in_array($column, $index['columns'], true)) {
                $keys['PK'] = 'PK';
            }

            if (! $index['primary'] && $index['unique'] && $index['columns'] === [$column]) {
                $keys['UK'] = 'UK';
            }
        }

        foreach ($table['foreign_keys'] as $foreignKey) {
            if (in_array($column, $foreignKey['columns'], true)) {
                $keys['FK'] = 'FK';
            }
        }

        return array_values($keys);
    }

    private function describeIndexes(array $indexes): string
    {
        if ($indexes === []) {
            return 'aucun';
        }

        return collect($indexes)
            ->sortBy('name')
            ->map(function (array $index): string {
                $kind = match (true) {
                    $index['primary'] => 'clé primaire',
                    $index['unique'] => 'unique',
                    default => 'index',
                };

                return "{$kind} (".implode(', ', array_map(fn ($column) => "`{$column}`", $index['columns'])).')';
            })
            ->implode(' ; ');
    }

    private function describeForeignKeys(array $foreignKeys): string
    {
        if ($foreignKeys === []) {
            return 'aucune';
        }

        return collect($foreignKeys)
            ->map(fn (array $foreignKey): string => sprintf(
                '`%s` vers `%s.%s` (suppression : %s)',
                implode(', ', $foreignKey['columns']),
                $foreignKey['foreign_table'],
                implode(', ', $foreignKey['foreign_columns']),
                $foreignKey['on_delete'],
            ))
            ->implode(' ; ');
    }

    private function cell(?string $text): string
    {
        return $text === null ? '*(non documenté)*' : str_replace('|', '\|', $text);
    }
}
