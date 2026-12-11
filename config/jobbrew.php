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

    'ai' => [
        // Models offered in "Paramètres", with their public price in US dollars per million tokens
        // (platform.claude.com/docs/en/about-claude/pricing, read on 11/12/2026; decision 0053).
        // cache_write: 5-minute cache write; cache_read: cache hit. Haiku 5.5: prompts up to 100,000 tokens.
        'models' => [
            'claude-opus-5-5' => ['label' => 'Claude Opus 5.5 (recommandé)', 'input' => 4.0, 'output' => 20.0, 'cache_write' => 5.0, 'cache_read' => 0.20],
            'claude-sonnet-5-5' => ['label' => 'Claude Sonnet 5.5', 'input' => 2.0, 'output' => 10.0, 'cache_write' => 2.5, 'cache_read' => 0.10],
            'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5', 'input' => 0.10, 'output' => 0.50, 'cache_write' => 0.125, 'cache_read' => 0.01],
            'claude-fable-5-2' => ['label' => 'Claude Fable 5.2 (le plus puissant, le plus cher)', 'input' => 8.0, 'output' => 40.0, 'cache_write' => 10.0, 'cache_read' => 0.20],
        ],

        // Effort levels offered in "Paramètres": the default of Claude Opus 5.5 is "medium".
        'efforts' => ['low' => 'Faible', 'medium' => 'Moyen (par défaut)', 'high' => 'Élevé'],

        // Euros for one US dollar, to show costs in euros. Banque de France, 04/12/2026: 1 € = 1.0801 $.
        'usd_to_eur' => (float) env('AI_USD_TO_EUR', 0.93),

        // Most output tokens per answer (thinking included).
        'max_tokens' => (int) env('AI_MAX_TOKENS', 16000),

        // Seconds an AI call may last before it is stopped; the queue job allows a little more.
        'timeout' => (int) env('AI_TIMEOUT', 300),

        'claude_code' => [
            // Long-lived token printed by "claude setup-token" (Claude Pro, Max, Ultra...); never stored in the database (decision 0003).
            'oauth_token' => env('CLAUDE_CODE_OAUTH_TOKEN'),

            // Official CLI, installed unmodified in the image (decision 0008).
            'binary' => env('CLAUDE_CODE_BINARY', 'claude'),

            // Empty folder where the CLI runs, so it reads no CLAUDE.md, settings or MCP servers of the project (decision 0054).
            'work_dir' => env('CLAUDE_CODE_WORK_DIR', storage_path('app/claude-code')),
        ],

        'anthropic_api' => [
            // API key billed per use; recommended for anyone but Emmanuel (specification).
            'key' => env('ANTHROPIC_API_KEY'),
        ],
    ],

    'docs' => [
        // Dedicated test database (decision 0012), also read by "docs:schema" (decision 0016).
        'test_database' => 'jobbrew_test',

        // Generated document describing the database schema.
        'schema_document' => base_path('DOCS/src/03-schema-base-de-donnees.md'),
    ],

];
