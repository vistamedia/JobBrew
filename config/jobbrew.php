<?php

/*
 * JobBrew settings that are not tied to a Laravel component.
 */
return [

    'profile' => [
        // Real master profile, loaded once by ProfileSeeder; never versioned (decision 0027).
        'path' => env('PROFILE_PATH', storage_path('app/private/profile.json')),

        // Fictional profile of the demonstration, versioned (decision 0030).
        'demo_path' => database_path('data/demo-profile.json'),
    ],

    'backup' => [
        // Folder that receives the backups; ./backups on the host, ignored by Git (decision 0018).
        'path' => env('BACKUP_PATH', base_path('backups')),

        // Number of backups kept; older ones are deleted after each new backup.
        'keep' => (int) env('BACKUP_KEEP', 14),

        // n8n data volume, mounted in the app and scheduler containers.
        'n8n_data_path' => env('N8N_DATA_PATH', '/n8n-data'),
    ],

    'runs' => [
        // A run still "running" after this delay is closed as failed: n8n stopped before its report (decision 0046).
        'stale_after_minutes' => (int) env('RUN_STALE_AFTER_MINUTES', 60),

        // At the start of the scheduler container, a run starts at once when the last successful run is older (decision 0048).
        'catch_up_after_hours' => (int) env('RUN_CATCH_UP_AFTER_HOURS', 2),
    ],

    'n8n' => [
        // Address of n8n on the internal Docker network; Laravel calls its webhooks (decision 0048).
        'base_url' => env('N8N_BASE_URL', 'http://n8n:5678'),

        // Secret header sent to every n8n webhook, checked by n8n.
        'webhook_secret' => env('N8N_WEBHOOK_SECRET'),
        'webhook_header' => 'X-JobBrew-Secret',

        // Address of the n8n editor from the computer, for the links of the "Passages" screen.
        'editor_url' => env('N8N_EDITOR_URL', 'http://127.0.0.1:'.env('N8N_PORT', 8461)),
    ],

    'france_travail' => [
        // Site read by the robot (decision 0045); changed only by the tests.
        'site_url' => env('FRANCE_TRAVAIL_SITE_URL', 'https://candidat.francetravail.fr'),

        // How the robot introduces itself to the site. ASCII only: the site refuses an accented header (HTTP 409).
        'user_agent' => env('FRANCE_TRAVAIL_USER_AGENT', 'JobBrew/1.0 (robot personnel de recherche d\'emploi; 1 requete toutes les 3 s au plus)'),

        // Requests per run at most (result pages and offer pages together).
        'max_requests' => (int) env('FRANCE_TRAVAIL_MAX_REQUESTS', 200),

        // Offers per result page, fixed by the site.
        'page_size' => 20,
    ],

    'docs' => [
        // Dedicated test database (decision 0012), also read by "docs:schema" (decision 0016).
        'test_database' => 'jobbrew_test',

        // Generated document describing the database schema.
        'schema_document' => base_path('DOCS/src/03-schema-base-de-donnees.md'),
    ],

];
