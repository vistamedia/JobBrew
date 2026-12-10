# Schéma de la base de données

Ce document est produit par `php artisan docs:schema`, lancé par `make docs`, à partir de la base de test après toutes les migrations. Il ne se modifie jamais à la main : la description de chaque table et de chaque champ vient des commentaires écrits dans les migrations, en anglais comme le reste du code (décision 0016).

La table technique `migrations`, qui enregistre les migrations appliquées, n'est pas détaillée.

## Vue d'ensemble

| Table | Rôle |
| --- | --- |
| [`failed_jobs`](#table-failed_jobs) | Queue jobs that failed after their last attempt, kept for inspection and retry. |
| [`job_batches`](#table-job_batches) | Queue job batches (Laravel Bus::batch), with their progress. |
| [`sessions`](#table-sessions) | Web sessions of the Filament back office. |
| [`users`](#table-users) | Filament accounts. JobBrew has a single account, created or reset with "make user". |

## Diagramme entité-relation

```mermaid
erDiagram
    failed_jobs {
        bigint id PK
        varchar uuid UK
        text connection
        text queue
        longtext payload
        longtext exception
        timestamp failed_at
    }
    job_batches {
        varchar id PK
        varchar name
        int total_jobs
        int pending_jobs
        int failed_jobs
        longtext failed_job_ids
        mediumtext options
        int cancelled_at
        int created_at
        int finished_at
    }
    sessions {
        varchar id PK
        bigint user_id
        varchar ip_address
        text user_agent
        longtext payload
        int last_activity
    }
    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at
        varchar password
        varchar remember_token
        timestamp created_at
        timestamp updated_at
    }
```

## Détail des tables

<a id="table-failed_jobs"></a>

### `failed_jobs`

Queue jobs that failed after their last attempt, kept for inspection and retry.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `uuid` | `varchar(255)` | non |  | Job identifier, used by "queue:retry". |
| `connection` | `text` | non |  | Queue connection name. |
| `queue` | `text` | non |  | Queue name. |
| `payload` | `longtext` | non |  | Serialized job, as pushed on the queue. |
| `exception` | `longtext` | non |  | Exception message and stack trace. |
| `failed_at` | `timestamp` | non | `CURRENT_TIMESTAMP` | Failure date. |

**Index** : unique (`uuid`) ; clé primaire (`id`).

**Clés étrangères** : aucune.

<a id="table-job_batches"></a>

### `job_batches`

Queue job batches (Laravel Bus::batch), with their progress.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `varchar(255)` | non |  | Batch identifier (UUID). |
| `name` | `varchar(255)` | non |  | Batch name. |
| `total_jobs` | `int` | non |  | Number of jobs in the batch. |
| `pending_jobs` | `int` | non |  | Jobs not processed yet. |
| `failed_jobs` | `int` | non |  | Jobs that failed. |
| `failed_job_ids` | `longtext` | non |  | Identifiers of the failed jobs (JSON). |
| `options` | `mediumtext` | oui |  | Serialized batch options and callbacks. |
| `cancelled_at` | `int` | oui |  | Unix timestamp of the cancellation, if cancelled. |
| `created_at` | `int` | non |  | Unix timestamp of the creation. |
| `finished_at` | `int` | oui |  | Unix timestamp of the end of the batch. |

**Index** : clé primaire (`id`).

**Clés étrangères** : aucune.

<a id="table-sessions"></a>

### `sessions`

Web sessions of the Filament back office.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `varchar(255)` | non |  | Session identifier stored in the cookie. |
| `user_id` | `bigint unsigned` | oui |  | Signed-in account, if any. |
| `ip_address` | `varchar(45)` | oui |  | Client IP address. |
| `user_agent` | `text` | oui |  | Client browser user agent. |
| `payload` | `longtext` | non |  | Serialized session data. |
| `last_activity` | `int` | non |  | Unix timestamp of the last request. |

**Index** : clé primaire (`id`) ; index (`last_activity`) ; index (`user_id`).

**Clés étrangères** : aucune.

<a id="table-users"></a>

### `users`

Filament accounts. JobBrew has a single account, created or reset with "make user".

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `name` | `varchar(255)` | non |  | Display name shown in Filament. |
| `email` | `varchar(255)` | non |  | Login e-mail address. |
| `email_verified_at` | `timestamp` | oui |  | Unused: the account is created from the command line. |
| `password` | `varchar(255)` | non |  | Password hash (bcrypt). |
| `remember_token` | `varchar(100)` | oui |  | "Remember me" token. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`) ; unique (`email`).

**Clés étrangères** : aucune.
