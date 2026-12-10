<?php

/*
 * JobBrew settings that are not tied to a Laravel component.
 */
return [

    'backup' => [
        // Folder that receives the backups; ./backups on the host, ignored by Git (decision 0018).
        'path' => env('BACKUP_PATH', base_path('backups')),

        // Number of backups kept; older ones are deleted after each new backup.
        'keep' => (int) env('BACKUP_KEEP', 14),

        // n8n data volume, mounted in the app and scheduler containers.
        'n8n_data_path' => env('N8N_DATA_PATH', '/n8n-data'),
    ],

    'docs' => [
        // Dedicated test database (decision 0012), also read by "docs:schema" (decision 0016).
        'test_database' => 'jobbrew_test',

        // Generated document describing the database schema.
        'schema_document' => base_path('DOCS/src/03-schema-base-de-donnees.md'),
    ],

];
