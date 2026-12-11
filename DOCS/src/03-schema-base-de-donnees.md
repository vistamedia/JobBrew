# Schéma de la base de données

Ce document est produit par `php artisan docs:schema`, lancé par `make docs`, à partir de la base de test après toutes les migrations. Il ne se modifie jamais à la main : la description de chaque table et de chaque champ vient des commentaires écrits dans les migrations, en anglais comme le reste du code (décision 0016).

La table technique `migrations`, qui enregistre les migrations appliquées, n'est pas détaillée.

## Vue d'ensemble

| Table | Rôle |
| --- | --- |
| [`ai_calls`](#table-ai_calls) | Log of every AI call, with its tokens, estimated cost and duration. |
| [`alert_emails`](#table-alert_emails) | Job alert e-mails read in the Gmail label "Offres", kept in full. |
| [`application_events`](#table-application_events) | History of an application: each status change with its date; the CSV export of the démarches reads it (decisions 0069 and 0070). |
| [`applications`](#table-applications) | Application follow-up, one per offer; JobBrew records, Emmanuel sends. |
| [`cv_versions`](#table-cv_versions) | Versions of the CV (developer, SME, ATS) and the roles each one targets. |
| [`experiences`](#table-experiences) | Professional experiences of the master profile, with their achievements. |
| [`failed_jobs`](#table-failed_jobs) | Queue jobs that failed after their last attempt, kept for inspection and retry. |
| [`job_batches`](#table-job_batches) | Queue job batches (Laravel Bus::batch), with their progress. |
| [`letter_versions`](#table-letter_versions) | Cover letter versions of a dossier, each built on a different angle; every version is kept. |
| [`offer_payloads`](#table-offer_payloads) | Offers received from the France Travail API, one row per distinct payload, byte for byte; never deleted. |
| [`offer_sightings`](#table-offer_sightings) | Every time an already known offer is seen again: duplicate from another source, or repost. |
| [`offer_texts`](#table-offer_texts) | Full texts of an offer, one row per text received; a new text never replaces an older one. |
| [`offers`](#table-offers) | Job offers, from every source, kept in full and never deleted. |
| [`outgoing_notifications`](#table-outgoing_notifications) | Notifications sent to Emmanuel through the notify webhook of n8n: new "Oui" offers, run summaries, follow-ups, AI limits, tests; kept with the answer of each channel. |
| [`profile_revisions`](#table-profile_revisions) | History of the master profile: the previous version of every changed or deleted item. |
| [`profile_settings`](#table-profile_settings) | Criteria and texts of the master profile, one JSON value per key (places, contracts, salary, filters, pitch, writing rules, forbidden terms...). |
| [`response_dossiers`](#table-response_dossiers) | Response dossiers: reading of the offer, arguments, weaknesses and recommendation. |
| [`runs`](#table-runs) | Runs of the robot: each one fetches every source since the last successful run. |
| [`search_queries`](#table-search_queries) | France Travail searches, read by n8n at each run. |
| [`search_results`](#table-search_results) | Offers seen in the France Travail result pages read by the robot (decision 0045): one row per offer, with why its full page was read or not. |
| [`sessions`](#table-sessions) | Web sessions of the Filament back office. |
| [`settings`](#table-settings) | Application settings, one JSON value per key: run times, notification channel, quiet hours, AI driver and model, budget, daily cap, recycled offer thresholds. |
| [`skills`](#table-skills) | Skills of the master profile, with their level and proof. |
| [`sources`](#table-sources) | Origins of the offers: France Travail API, e-mail alerts per platform, manual entry. |
| [`users`](#table-users) | Filament accounts. JobBrew has a single account, created or reset with "make user". |

## Diagramme entité-relation

```mermaid
erDiagram
    ai_calls {
        bigint id PK
        varchar purpose
        varchar status
        tinyint attempt
        bigint offer_id FK
        bigint alert_email_id FK
        varchar driver
        varchar model
        varchar prompt_version
        varchar effort
        char input_hash
        int input_tokens
        int output_tokens
        int cache_read_tokens
        int cache_write_tokens
        decimal cost_usd
        decimal cost_eur
        int duration_ms
        longtext response
        text error
        timestamp created_at
        timestamp finished_at
    }
    alert_emails {
        bigint id PK
        varchar message_id UK
        bigint run_id FK
        text sender
        text subject
        timestamp received_at
        json headers
        longtext body_html
        longtext body_text
        timestamp parsed_at
        varchar parser
        int offers_found
        json outcomes
        text error
        timestamp created_at
        timestamp updated_at
    }
    application_events {
        bigint id PK
        bigint application_id FK
        varchar status
        timestamp occurred_at
        text note
        timestamp created_at
    }
    applications {
        bigint id PK
        bigint offer_id UK, FK
        bigint cv_version_id FK
        bigint letter_version_id FK
        longtext cover_letter
        varchar status
        timestamp validated_at
        timestamp sent_at
        date follow_up_at
        text notes
        timestamp created_at
        timestamp updated_at
    }
    cv_versions {
        bigint id PK
        varchar key UK
        varchar name
        varchar title
        text audience
        varchar file_path
        json target_roles
        timestamp created_at
        timestamp updated_at
    }
    experiences {
        bigint id PK
        varchar period
        varchar role
        varchar organisation
        json achievements
        smallint position
        timestamp created_at
        timestamp updated_at
    }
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
    letter_versions {
        bigint id PK
        bigint response_dossier_id FK
        varchar angle
        text body
        text edited_body
        json highlighted_arguments
        json pros
        json cons
        varchar target_reader
        text offer_quote
        text instruction
        bigint based_on_id FK
        bigint ai_call_id FK
        tinyint chosen
        timestamp created_at
        timestamp updated_at
    }
    offer_payloads {
        bigint id PK
        bigint source_id FK
        varchar external_id
        varchar format
        longtext payload
        char payload_hash UK
        bigint run_id FK
        bigint search_result_id FK
        bigint offer_id FK
        timestamp received_at
        timestamp processed_at
        varchar outcome
        text error
        timestamp created_at
        timestamp updated_at
    }
    offer_sightings {
        bigint id PK
        bigint offer_id FK
        bigint source_id FK
        varchar external_id
        text url
        text canonical_url
        varchar kind
        timestamp published_at
        timestamp seen_at
        timestamp created_at
        timestamp updated_at
    }
    offer_texts {
        bigint id PK
        bigint offer_id FK
        varchar source
        longtext content
        timestamp captured_at
        timestamp created_at
        timestamp updated_at
    }
    offers {
        bigint id PK
        bigint source_id FK
        varchar external_id
        text url
        text canonical_url
        char fingerprint
        varchar text_hash
        varchar title
        varchar company
        varchar location
        decimal latitude
        decimal longitude
        varchar contract_type
        varchar remote
        text salary_text
        int salary_min
        int salary_max
        longtext description
        text excerpt
        longtext raw_payload
        bigint alert_email_id FK
        timestamp published_at
        timestamp fetched_at
        timestamp first_seen_at
        timestamp last_seen_at
        int repost_count
        varchar completeness
        varchar verdict
        text verdict_reason
        varchar filtered_by
        tinyint score
        json analysis
        varchar analysis_status
        text analysis_error
        bigint analysis_ai_call_id FK
        timestamp analyzed_at
        varchar dossier_status
        json dossier_task
        text dossier_error
        varchar ai_prompt_version
        timestamp archived_at
        timestamp created_at
        timestamp updated_at
    }
    outgoing_notifications {
        bigint id PK
        varchar kind
        varchar dedupe_key UK
        bigint offer_id FK
        bigint run_id FK
        varchar title
        json message
        json channels
        varchar status
        json results
        smallint attempts
        text error
        timestamp sent_at
        timestamp created_at
        timestamp updated_at
    }
    profile_revisions {
        bigint id PK
        varchar subject_type
        bigint subject_id
        varchar subject_label
        varchar event
        json old_values
        json new_values
        timestamp created_at
    }
    profile_settings {
        bigint id PK
        varchar key UK
        json value
        timestamp created_at
        timestamp updated_at
    }
    response_dossiers {
        bigint id PK
        bigint offer_id FK
        json reading
        json arguments
        json weaknesses
        text recommendation
        bigint recommended_letter_version_id FK
        bigint recommended_cv_version_id FK
        text cv_recommendation
        json warnings
        bigint ai_call_id FK
        timestamp created_at
    }
    runs {
        bigint id PK
        varchar trigger
        varchar n8n_execution_id
        bigint retry_of_id FK
        timestamp started_at
        timestamp finished_at
        timestamp summarized_at
        varchar status
        timestamp since
        json counts
        json errors
        timestamp created_at
        timestamp updated_at
    }
    search_queries {
        bigint id PK
        json keywords
        json title_words
        varchar location
        varchar location_code
        smallint radius_km
        json contracts
        varchar domain
        timestamp resume_since
        tinyint active
        timestamp created_at
        timestamp updated_at
    }
    search_results {
        bigint id PK
        bigint source_id FK
        bigint search_query_id FK
        varchar external_id
        varchar title
        varchar company
        varchar location
        varchar contract
        text excerpt
        varchar published_label
        date published_on
        varchar decision
        varchar reason
        bigint first_run_id FK
        timestamp first_seen_at
        timestamp last_seen_at
        timestamp fetched_at
        text error
        timestamp created_at
        timestamp updated_at
    }
    sessions {
        varchar id PK
        bigint user_id
        varchar ip_address
        text user_agent
        longtext payload
        int last_activity
    }
    settings {
        bigint id PK
        varchar key UK
        json value
        timestamp created_at
        timestamp updated_at
    }
    skills {
        bigint id PK
        varchar name
        varchar level
        text proof
        smallint position
        timestamp created_at
        timestamp updated_at
    }
    sources {
        bigint id PK
        varchar name
        varchar type UK
        tinyint active
        timestamp created_at
        timestamp updated_at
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
    alert_emails |o--o{ ai_calls : "alert_email_id"
    offers |o--o{ ai_calls : "offer_id"
    runs |o--o{ alert_emails : "run_id"
    applications ||--o{ application_events : "application_id"
    cv_versions |o--o{ applications : "cv_version_id"
    letter_versions |o--o{ applications : "letter_version_id"
    offers ||--o{ applications : "offer_id"
    ai_calls |o--o{ letter_versions : "ai_call_id"
    letter_versions |o--o{ letter_versions : "based_on_id"
    response_dossiers ||--o{ letter_versions : "response_dossier_id"
    offers |o--o{ offer_payloads : "offer_id"
    runs |o--o{ offer_payloads : "run_id"
    search_results |o--o{ offer_payloads : "search_result_id"
    sources ||--o{ offer_payloads : "source_id"
    offers ||--o{ offer_sightings : "offer_id"
    sources ||--o{ offer_sightings : "source_id"
    offers ||--o{ offer_texts : "offer_id"
    alert_emails |o--o{ offers : "alert_email_id"
    ai_calls |o--o{ offers : "analysis_ai_call_id"
    sources ||--o{ offers : "source_id"
    offers |o--o{ outgoing_notifications : "offer_id"
    runs |o--o{ outgoing_notifications : "run_id"
    ai_calls |o--o{ response_dossiers : "ai_call_id"
    offers ||--o{ response_dossiers : "offer_id"
    cv_versions |o--o{ response_dossiers : "recommended_cv_version_id"
    letter_versions |o--o{ response_dossiers : "recommended_letter_version_id"
    runs |o--o{ runs : "retry_of_id"
    runs |o--o{ search_results : "first_run_id"
    search_queries |o--o{ search_results : "search_query_id"
    sources ||--o{ search_results : "source_id"
```

## Détail des tables

<a id="table-ai_calls"></a>

### `ai_calls`

Log of every AI call, with its tokens, estimated cost and duration.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `purpose` | `varchar(32)` | non |  | Task (App\Enums\AiPurpose): offer_analysis, alert_extraction; response dossiers at step 7. |
| `status` | `varchar(16)` | non | `succeeded` | Outcome (App\Enums\AiCallStatus): running, succeeded, invalid (answer outside the schema or the rules) or failed (error, refusal, timeout). |
| `attempt` | `tinyint unsigned` | non | `1` | Attempt number for the same task: 2 after an invalid answer. |
| `offer_id` | `bigint unsigned` | oui |  | Offer concerned, if any. |
| `alert_email_id` | `bigint unsigned` | oui |  | Alert e-mail read by the AI fallback, if any. |
| `driver` | `varchar(32)` | non |  | Driver used (App\Enums\AiDriver): claude_code or anthropic_api. |
| `model` | `varchar(64)` | non |  | Model identifier. |
| `prompt_version` | `varchar(32)` | oui |  | Version of the prompt sent (resources/prompts). |
| `effort` | `varchar(16)` | oui |  | Effort level asked of the model (low, medium, high...). |
| `input_hash` | `char(64)` | oui |  | SHA-256 of the whole request (driver excluded): a request already answered is not sent again. |
| `input_tokens` | `int unsigned` | oui |  | Input tokens. |
| `output_tokens` | `int unsigned` | oui |  | Output tokens. |
| `cache_read_tokens` | `int unsigned` | oui |  | Input tokens read from the prompt cache. |
| `cache_write_tokens` | `int unsigned` | oui |  | Input tokens written to the prompt cache. |
| `cost_usd` | `decimal(10,4)` | oui |  | Estimated cost in US dollars, at the public price of the model. |
| `cost_eur` | `decimal(10,4)` | oui |  | Estimated cost in euros. |
| `duration_ms` | `int unsigned` | oui |  | Duration of the call in milliseconds. |
| `response` | `longtext` | oui |  | Answer of the model, as received, never truncated (JSON text). |
| `error` | `text` | oui |  | Error, refusal or validation messages, if any. |
| `created_at` | `timestamp` | non | `CURRENT_TIMESTAMP` | Date of the call. |
| `finished_at` | `timestamp` | oui |  | End of the call; empty while running. |

**Index** : index (`alert_email_id`) ; index (`driver`, `created_at`) ; index (`offer_id`) ; index (`purpose`, `input_hash`) ; clé primaire (`id`).

**Clés étrangères** : `alert_email_id` vers `alert_emails.id` (suppression : no action) ; `offer_id` vers `offers.id` (suppression : no action).

<a id="table-alert_emails"></a>

### `alert_emails`

Job alert e-mails read in the Gmail label "Offres", kept in full.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `message_id` | `varchar(255)` | non |  | Gmail message identifier; makes the ingestion idempotent. |
| `run_id` | `bigint unsigned` | oui |  | Run that received it, when n8n gives one. |
| `sender` | `text` | non |  | Sender, as written in the From header. |
| `subject` | `text` | oui |  | Subject of the e-mail. |
| `received_at` | `timestamp` | oui |  | Date the e-mail was received. |
| `headers` | `json` | oui |  | Every header of the e-mail (JSON). |
| `body_html` | `longtext` | oui |  | HTML body, untouched. |
| `body_text` | `longtext` | oui |  | Plain text body, untouched. |
| `parsed_at` | `timestamp` | oui |  | Date the offers were extracted from the e-mail; empty until then. |
| `parser` | `varchar(32)` | oui |  | Parser that read it: linkedin, freework, or ai (AI fallback for an unknown format, decision 0059); empty while waiting. |
| `offers_found` | `int unsigned` | oui |  | Number of offers extracted; 0 for an e-mail without offers (newsletter). |
| `outcomes` | `json` | oui |  | Number of offers of the e-mail per processing outcome: created, filtered, duplicate, repost, seen_again (JSON). |
| `error` | `text` | oui |  | Last processing error, if any. |
| `created_at` | `timestamp` | oui |  | Date the e-mail was stored. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : unique (`message_id`) ; index (`run_id`) ; clé primaire (`id`).

**Clés étrangères** : `run_id` vers `runs.id` (suppression : no action).

<a id="table-application_events"></a>

### `application_events`

History of an application: each status change with its date; the CSV export of the démarches reads it (decisions 0069 and 0070).

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `application_id` | `bigint unsigned` | non |  | Application concerned. |
| `status` | `varchar(16)` | non |  | Status reached (App\Enums\ApplicationStatus). |
| `occurred_at` | `timestamp` | non |  | Date of the change, as Emmanuel gave it (the sending, the follow-up, the interview...). |
| `note` | `text` | oui |  | Optional note on this change. |
| `created_at` | `timestamp` | oui |  | Date the change was recorded. |

**Index** : index (`application_id`) ; index (`status`, `occurred_at`) ; clé primaire (`id`).

**Clés étrangères** : `application_id` vers `applications.id` (suppression : no action).

<a id="table-applications"></a>

### `applications`

Application follow-up, one per offer; JobBrew records, Emmanuel sends.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `offer_id` | `bigint unsigned` | non |  | Offer applied to. |
| `cv_version_id` | `bigint unsigned` | oui |  | CV version sent. |
| `letter_version_id` | `bigint unsigned` | oui |  | Letter version chosen. |
| `cover_letter` | `longtext` | oui |  | Final cover letter, as sent. |
| `status` | `varchar(16)` | non | `to_validate` | Status (App\Enums\ApplicationStatus): to_validate, validated, sent, followed_up, interview, rejected, abandoned. |
| `validated_at` | `timestamp` | oui |  | Date Emmanuel validated the application. |
| `sent_at` | `timestamp` | oui |  | Date Emmanuel sent it himself. |
| `follow_up_at` | `date` | oui |  | Follow-up date: sent date plus 10 days, editable. |
| `notes` | `text` | oui |  | Free notes. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : index (`cv_version_id`) ; index (`letter_version_id`) ; unique (`offer_id`) ; clé primaire (`id`).

**Clés étrangères** : `cv_version_id` vers `cv_versions.id` (suppression : set null) ; `letter_version_id` vers `letter_versions.id` (suppression : set null) ; `offer_id` vers `offers.id` (suppression : no action).

<a id="table-cv_versions"></a>

### `cv_versions`

Versions of the CV (developer, SME, ATS) and the roles each one targets.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `key` | `varchar(32)` | non |  | Stable identifier used by the profile and the recommendations (e.g. developer, sme, ats). |
| `name` | `varchar(255)` | non |  | Name shown in Filament. |
| `title` | `varchar(255)` | oui |  | Title printed at the top of this CV. |
| `audience` | `text` | oui |  | Who this version is meant for. |
| `file_path` | `varchar(255)` | oui |  | PDF file, relative to storage/app/private (never versioned). |
| `target_roles` | `json` | oui |  | Roles this version targets (JSON list). |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : unique (`key`) ; clé primaire (`id`).

**Clés étrangères** : aucune.

<a id="table-experiences"></a>

### `experiences`

Professional experiences of the master profile, with their achievements.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `period` | `varchar(255)` | non |  | Period, as written (e.g. 2019 – 2022). |
| `role` | `varchar(255)` | non |  | Job held. |
| `organisation` | `varchar(255)` | non |  | Employer or client. |
| `achievements` | `json` | non |  | Achievements and proofs (JSON list of sentences). |
| `position` | `smallint unsigned` | non |  | Display order. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`).

**Clés étrangères** : aucune.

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

<a id="table-letter_versions"></a>

### `letter_versions`

Cover letter versions of a dossier, each built on a different angle; every version is kept.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `response_dossier_id` | `bigint unsigned` | non |  | Dossier the version belongs to. |
| `angle` | `varchar(255)` | non |  | Angle of the letter (e.g. PHP expertise, project management). |
| `body` | `text` | non |  | Letter as generated. |
| `edited_body` | `text` | oui |  | Letter as edited by Emmanuel, if edited. |
| `highlighted_arguments` | `json` | oui |  | Arguments the letter puts forward (JSON). |
| `pros` | `json` | non |  | Advantages of this version (JSON list). |
| `cons` | `json` | non |  | Drawbacks of this version (JSON list). |
| `target_reader` | `varchar(255)` | oui |  | Reader this version works best for. |
| `offer_quote` | `text` | oui |  | Passage of the offer the precise sentence of the letter relies on, checked in the offer text. |
| `instruction` | `text` | oui |  | Instruction given to regenerate this version ("shorter"...). |
| `based_on_id` | `bigint unsigned` | oui |  | Version this one was regenerated from, with the instruction. |
| `ai_call_id` | `bigint unsigned` | oui |  | AI call that wrote this version (a regenerated one; the others share the call of their dossier). |
| `chosen` | `tinyint(1)` | non | `0` | Whether Emmanuel chose this version. |
| `created_at` | `timestamp` | oui |  | Date the version was generated. |
| `updated_at` | `timestamp` | oui |  | Last update date (edition, choice). |

**Index** : index (`ai_call_id`) ; index (`based_on_id`) ; index (`response_dossier_id`) ; clé primaire (`id`).

**Clés étrangères** : `ai_call_id` vers `ai_calls.id` (suppression : set null) ; `based_on_id` vers `letter_versions.id` (suppression : set null) ; `response_dossier_id` vers `response_dossiers.id` (suppression : no action).

<a id="table-offer_payloads"></a>

### `offer_payloads`

Offers received from the France Travail API, one row per distinct payload, byte for byte; never deleted.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `source_id` | `bigint unsigned` | non |  | Source of the payload (France Travail). |
| `external_id` | `varchar(255)` | oui |  | Offer identifier read in the payload ("id" field). |
| `format` | `varchar(8)` | non | `api` | Origin of the payload: api (API "Offres d'emploi", decision 0037) or web (JSON loaded by the offer page of the site, decision 0045). |
| `payload` | `longtext` | non |  | JSON text of the offer exactly as the API returned it, byte for byte. |
| `payload_hash` | `char(64)` | non |  | SHA-256 of the payload: receiving it again stores nothing new. |
| `run_id` | `bigint unsigned` | oui |  | Run that received it, when n8n gives one. |
| `search_result_id` | `bigint unsigned` | oui |  | Result of the robot that led to this payload (web format). |
| `offer_id` | `bigint unsigned` | oui |  | Offer created or updated from this payload; empty until processed. |
| `received_at` | `timestamp` | non |  | Date the payload was received. |
| `processed_at` | `timestamp` | oui |  | Date the payload was normalised, deduplicated and filtered; empty until then. |
| `outcome` | `varchar(16)` | oui |  | What the processing did: created, filtered (created, then excluded by a filter), duplicate, repost, seen_again, or out_of_scope (no keyword in the full text). |
| `error` | `text` | oui |  | Last processing error, if any. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : index (`offer_id`) ; unique (`payload_hash`) ; index (`run_id`) ; index (`search_result_id`) ; index (`source_id`, `external_id`) ; clé primaire (`id`).

**Clés étrangères** : `offer_id` vers `offers.id` (suppression : no action) ; `run_id` vers `runs.id` (suppression : no action) ; `search_result_id` vers `search_results.id` (suppression : no action) ; `source_id` vers `sources.id` (suppression : no action).

<a id="table-offer_sightings"></a>

### `offer_sightings`

Every time an already known offer is seen again: duplicate from another source, or repost.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `offer_id` | `bigint unsigned` | non |  | Offer seen again. |
| `source_id` | `bigint unsigned` | non |  | Source where it was seen. |
| `external_id` | `varchar(255)` | oui |  | Identifier at that source. |
| `url` | `text` | oui |  | Link at that source. |
| `canonical_url` | `text` | oui |  | Link at that source without tracking parameters, used for deduplication. |
| `kind` | `varchar(16)` | non |  | Kind of sighting (App\Enums\SightingKind): duplicate or repost. |
| `published_at` | `timestamp` | oui |  | Publication date announced at that source. |
| `seen_at` | `timestamp` | non |  | Date JobBrew saw it. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : index (`canonical_url`) ; index (`offer_id`) ; index (`source_id`, `external_id`) ; clé primaire (`id`).

**Clés étrangères** : `offer_id` vers `offers.id` (suppression : no action) ; `source_id` vers `sources.id` (suppression : no action).

<a id="table-offer_texts"></a>

### `offer_texts`

Full texts of an offer, one row per text received; a new text never replaces an older one.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `offer_id` | `bigint unsigned` | non |  | Offer the text belongs to. |
| `source` | `varchar(16)` | non |  | Origin of the text (App\Enums\OfferTextSource): api, web (site of France Travail), email or paste. |
| `content` | `longtext` | non |  | Full text, untouched. |
| `captured_at` | `timestamp` | non |  | Date the text was received or pasted. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : index (`offer_id`) ; clé primaire (`id`).

**Clés étrangères** : `offer_id` vers `offers.id` (suppression : no action).

<a id="table-offers"></a>

### `offers`

Job offers, from every source, kept in full and never deleted.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `source_id` | `bigint unsigned` | non |  | Source the offer was first received from. |
| `external_id` | `varchar(255)` | oui |  | Identifier of the offer at its source (France Travail offer number, alert link identifier). |
| `url` | `text` | oui |  | Original link, as received. |
| `canonical_url` | `text` | oui |  | Original link without tracking parameters, used for deduplication. |
| `fingerprint` | `char(64)` | oui |  | Hash of the normalised company, title and city, used for deduplication. |
| `text_hash` | `varchar(64)` | oui |  | Fingerprint of the full text, used to detect near-identical reposts. |
| `title` | `varchar(512)` | non |  | Job title. |
| `company` | `varchar(255)` | oui |  | Company name. |
| `location` | `varchar(255)` | oui |  | Place of work. |
| `latitude` | `decimal(8,5)` | oui |  | Latitude of the place of work (France Travail, or the commune named in the place). |
| `longitude` | `decimal(8,5)` | oui |  | Longitude of the place of work. |
| `contract_type` | `varchar(64)` | oui |  | Contract type (CDI, CDD, freelance...). |
| `remote` | `varchar(64)` | oui |  | Remote work, as stated (full, partial, none or free text). |
| `salary_text` | `text` | oui |  | Salary as written in the offer. |
| `salary_min` | `int unsigned` | oui |  | Minimum yearly gross salary in euros, when readable. |
| `salary_max` | `int unsigned` | oui |  | Maximum yearly gross salary in euros, when readable. |
| `description` | `longtext` | oui |  | Most complete full text of the offer (copied from offer_texts). |
| `excerpt` | `text` | oui |  | Excerpt given by an alert e-mail. |
| `raw_payload` | `longtext` | oui |  | Raw JSON returned by the France Travail API, byte for byte (text, not a JSON column, which would reorder keys). |
| `alert_email_id` | `bigint unsigned` | oui |  | Alert e-mail the offer was extracted from, if any. |
| `published_at` | `timestamp` | oui |  | Publication date announced by the source. |
| `fetched_at` | `timestamp` | oui |  | Date JobBrew received the offer. |
| `first_seen_at` | `timestamp` | oui |  | First time the offer was seen, all sources together. |
| `last_seen_at` | `timestamp` | oui |  | Last time the offer was seen, all sources together. |
| `repost_count` | `int unsigned` | non | `0` | Number of reposts detected. |
| `completeness` | `varchar(16)` | non |  | Whether the full text is known (App\Enums\OfferCompleteness): excerpt or full. |
| `verdict` | `varchar(16)` | oui |  | Verdict (App\Enums\Verdict): yes, maybe, no, incomplete; empty until processed. |
| `verdict_reason` | `text` | oui |  | Reason for the verdict: filter rule or two-sentence AI explanation. |
| `filtered_by` | `varchar(32)` | oui |  | Key of the exclusion filter behind a "no" verdict (profile setting exclusion_filters); empty otherwise. |
| `score` | `tinyint unsigned` | oui |  | Score from 0 to 100, to sort offers of the same verdict. |
| `analysis` | `json` | oui |  | AI analysis: requirements, levels, proofs, gaps, criteria (JSON). |
| `analysis_status` | `varchar(16)` | oui |  | AI analysis state (App\Enums\AnalysisStatus): pending, done or failed; empty when no analysis is due (filtered offer, excerpt). |
| `analysis_error` | `text` | oui |  | Why the last analysis failed, shown on the offer page. |
| `analysis_ai_call_id` | `bigint unsigned` | oui |  | AI call whose answer gave the current analysis. |
| `analyzed_at` | `timestamp` | oui |  | Date of the current analysis. |
| `dossier_status` | `varchar(16)` | oui |  | Response dossier work (App\Enums\DossierStatus): pending while Claude prepares a dossier or a letter version, failed; empty otherwise (decision 0067). |
| `dossier_task` | `json` | oui |  | Dossier work in progress or failed: {"kind": "prepare"} or {"kind": "regenerate", "letter_version_id": 12, "instruction": "..."} (JSON). |
| `dossier_error` | `text` | oui |  | Why the dossier work failed. |
| `ai_prompt_version` | `varchar(32)` | oui |  | Version of the prompt that produced the analysis. |
| `archived_at` | `timestamp` | oui |  | Date the offer was discarded; archived offers are kept. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : index (`alert_email_id`) ; index (`analysis_ai_call_id`) ; index (`analysis_status`) ; index (`canonical_url`) ; index (`fingerprint`) ; index (`source_id`, `external_id`) ; index (`verdict`, `published_at`) ; clé primaire (`id`).

**Clés étrangères** : `alert_email_id` vers `alert_emails.id` (suppression : no action) ; `analysis_ai_call_id` vers `ai_calls.id` (suppression : set null) ; `source_id` vers `sources.id` (suppression : no action).

<a id="table-outgoing_notifications"></a>

### `outgoing_notifications`

Notifications sent to Emmanuel through the notify webhook of n8n: new "Oui" offers, run summaries, follow-ups, AI limits, tests; kept with the answer of each channel.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `kind` | `varchar(16)` | non |  | Kind (App\Enums\NotificationKind): offer_alert, run_summary, follow_ups, ai_limit or test. |
| `dedupe_key` | `varchar(120)` | non |  | Makes the notification unique: one alert per offer, one summary per run, one follow-up list per day, one AI limit notice per day or month. |
| `offer_id` | `bigint unsigned` | oui |  | Offer of an alert. |
| `run_id` | `bigint unsigned` | oui |  | Run of a summary. |
| `title` | `varchar(255)` | non |  | Title: e-mail subject, ntfy title, first line on Telegram. |
| `message` | `json` | non |  | Message built by Laravel (App\Notifications\Message): lines, offers, links (JSON); rendered for each channel when sent. |
| `channels` | `json` | non |  | Channels used for the last sending (email, telegram, ntfy), read in the settings at that time. |
| `status` | `varchar(16)` | non |  | Delivery state (App\Enums\NotificationStatus): pending, held (quiet hours), sent, partial or failed. |
| `results` | `json` | oui |  | Answer of n8n for each channel: {"email": {"ok": true}, "ntfy": {"ok": false, "error": "..."}} (JSON). |
| `attempts` | `smallint unsigned` | non | `0` | Calls to the notify webhook. |
| `error` | `text` | oui |  | Why n8n could not be reached, or why channels failed. |
| `sent_at` | `timestamp` | oui |  | Date n8n delivered it on at least one channel. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : unique (`dedupe_key`) ; index (`kind`, `created_at`) ; index (`offer_id`) ; index (`run_id`) ; index (`status`, `created_at`) ; clé primaire (`id`).

**Clés étrangères** : `offer_id` vers `offers.id` (suppression : no action) ; `run_id` vers `runs.id` (suppression : no action).

<a id="table-profile_revisions"></a>

### `profile_revisions`

History of the master profile: the previous version of every changed or deleted item.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `subject_type` | `varchar(64)` | non |  | Changed model class (skill, experience, profile setting, CV version). |
| `subject_id` | `bigint unsigned` | non |  | Identifier of the changed item. |
| `subject_label` | `varchar(255)` | non |  | Readable name of the item at the time of the change. |
| `event` | `varchar(16)` | non |  | Kind of change (App\Enums\RevisionEvent): updated or deleted. |
| `old_values` | `json` | non |  | Values before the change (JSON). |
| `new_values` | `json` | oui |  | Values after the change (JSON); empty for a deletion. |
| `created_at` | `timestamp` | non | `CURRENT_TIMESTAMP` | Date of the change. |

**Index** : clé primaire (`id`) ; index (`subject_type`, `subject_id`).

**Clés étrangères** : aucune.

<a id="table-profile_settings"></a>

### `profile_settings`

Criteria and texts of the master profile, one JSON value per key (places, contracts, salary, filters, pitch, writing rules, forbidden terms...).

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `key` | `varchar(64)` | non |  | Setting name, in English (e.g. salary, exclusion_filters, forbidden_terms). |
| `value` | `json` | non |  | Setting value (JSON), as imported or edited in Filament. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`) ; unique (`key`).

**Clés étrangères** : aucune.

<a id="table-response_dossiers"></a>

### `response_dossiers`

Response dossiers: reading of the offer, arguments, weaknesses and recommendation.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `offer_id` | `bigint unsigned` | non |  | Offer the dossier answers. |
| `reading` | `json` | non |  | Reading of the offer: written and implied expectations, probable reader (JSON). |
| `arguments` | `json` | non |  | Four to six arguments, each tied to a requirement and a quoted proof, with its strength (JSON). |
| `weaknesses` | `json` | non |  | Gaps, with a possible answer or the advice not to raise them (JSON). |
| `recommendation` | `text` | non |  | Recommended letter version and why. |
| `recommended_letter_version_id` | `bigint unsigned` | oui |  | Letter version recommended, explained by recommendation. |
| `recommended_cv_version_id` | `bigint unsigned` | oui |  | CV version recommended for this offer. |
| `cv_recommendation` | `text` | oui |  | Why this CV version is recommended. |
| `warnings` | `json` | oui |  | Quotes of the offer that could not be found and were dropped (JSON list). |
| `ai_call_id` | `bigint unsigned` | oui |  | AI call that produced the dossier. |
| `created_at` | `timestamp` | non | `CURRENT_TIMESTAMP` | Date the dossier was prepared. |

**Index** : clé primaire (`id`) ; index (`ai_call_id`) ; index (`offer_id`) ; index (`recommended_cv_version_id`) ; index (`recommended_letter_version_id`).

**Clés étrangères** : `ai_call_id` vers `ai_calls.id` (suppression : set null) ; `offer_id` vers `offers.id` (suppression : no action) ; `recommended_cv_version_id` vers `cv_versions.id` (suppression : set null) ; `recommended_letter_version_id` vers `letter_versions.id` (suppression : set null).

<a id="table-runs"></a>

### `runs`

Runs of the robot: each one fetches every source since the last successful run.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `trigger` | `varchar(16)` | non |  | What started the run (App\Enums\RunTrigger): scheduled, catch_up or manual. |
| `n8n_execution_id` | `varchar(32)` | oui |  | Identifier of the n8n execution that performed the run. |
| `retry_of_id` | `bigint unsigned` | oui |  | Failed or partial run that this run retries, from the "Passages" screen. |
| `started_at` | `timestamp` | non |  | Start date. |
| `finished_at` | `timestamp` | oui |  | End date; empty while running. |
| `summarized_at` | `timestamp` | oui |  | Date the run summary was decided: sent if the run brought news in "Oui", "Peut-être" or "À compléter", skipped otherwise (decision 0063). |
| `status` | `varchar(16)` | non |  | Outcome (App\Enums\RunStatus): running, succeeded, partial or failed. |
| `since` | `timestamp` | oui |  | Date of the last successful run, used as the start of the search period. |
| `counts` | `json` | oui |  | Counters per source: received, new, duplicates, filtered (JSON). |
| `errors` | `json` | oui |  | Errors met during the run (JSON). |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`) ; index (`retry_of_id`) ; index (`status`, `started_at`).

**Clés étrangères** : `retry_of_id` vers `runs.id` (suppression : no action).

<a id="table-search_queries"></a>

### `search_queries`

France Travail searches, read by n8n at each run.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `keywords` | `json` | non |  | Keywords searched together (JSON list of strings). |
| `title_words` | `json` | oui |  | Broad title words (JSON list): an offer whose title holds one is read to look for the keywords in its full text. |
| `location` | `varchar(255)` | non |  | Place searched, as shown to the user (city or department). |
| `location_code` | `varchar(16)` | oui |  | Place code of the France Travail search: INSEE code of a commune (75056) or department code followed by D (13D). |
| `radius_km` | `smallint unsigned` | oui |  | Search radius around the place, in kilometres. |
| `contracts` | `json` | non |  | Contract types searched (JSON list, e.g. CDI, CDD). |
| `domain` | `varchar(8)` | non | `M18` | Professional domain of the France Travail search (M18: computing and telecoms); the robot never searches by keywords (decision 0045). |
| `resume_since` | `timestamp` | oui |  | Set when a run stopped this search at the cap of requests: the next run reads the result pages back to this date, known offers included; empty once the search was read to the end. |
| `active` | `tinyint(1)` | non | `1` | Inactive searches are skipped by the runs. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`).

**Clés étrangères** : aucune.

<a id="table-search_results"></a>

### `search_results`

Offers seen in the France Travail result pages read by the robot (decision 0045): one row per offer, with why its full page was read or not.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `source_id` | `bigint unsigned` | non |  | Source of the result page (France Travail). |
| `search_query_id` | `bigint unsigned` | oui |  | Search whose result page listed the offer first. |
| `external_id` | `varchar(32)` | non |  | Offer number at France Travail. |
| `title` | `varchar(255)` | non |  | Title, as listed. |
| `company` | `varchar(255)` | oui |  | Company, as listed; empty when hidden. |
| `location` | `varchar(255)` | oui |  | Place, as listed (e.g. "75 - Paris 1er Arrondissement"). |
| `contract` | `varchar(64)` | oui |  | Contract, as listed. |
| `excerpt` | `text` | oui |  | Start of the description, as listed. |
| `published_label` | `varchar(64)` | oui |  | Publication date, as listed ("Publié hier"). |
| `published_on` | `date` | oui |  | Publication day computed from the label. |
| `decision` | `varchar(24)` | non |  | What the robot did with the offer (App\Robot\ListingDecision): fetched_keyword, fetched_title, fetched_alert, skipped_known, skipped_filter, skipped_no_keyword or skipped_cap. |
| `reason` | `varchar(255)` | non |  | The same, in French, with the keyword, title word, filter or offer concerned. |
| `first_run_id` | `bigint unsigned` | oui |  | Run that saw the offer first. |
| `first_seen_at` | `timestamp` | non |  | Date the offer was first listed. |
| `last_seen_at` | `timestamp` | non |  | Date the offer was last listed. |
| `fetched_at` | `timestamp` | oui |  | Date its full page was requested; empty when skipped. |
| `error` | `text` | oui |  | Error met while reading its full page, if any. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`) ; index (`first_run_id`) ; index (`search_query_id`) ; unique (`source_id`, `external_id`).

**Clés étrangères** : `first_run_id` vers `runs.id` (suppression : no action) ; `search_query_id` vers `search_queries.id` (suppression : no action) ; `source_id` vers `sources.id` (suppression : no action).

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

<a id="table-settings"></a>

### `settings`

Application settings, one JSON value per key: run times, notification channel, quiet hours, AI driver and model, budget, daily cap, recycled offer thresholds.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `key` | `varchar(64)` | non |  | Setting name, in English. |
| `value` | `json` | non |  | Setting value (JSON). |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`) ; unique (`key`).

**Clés étrangères** : aucune.

<a id="table-skills"></a>

### `skills`

Skills of the master profile, with their level and proof.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `name` | `varchar(255)` | non |  | Skill name. |
| `level` | `varchar(16)` | non |  | Level (App\Enums\SkillLevel): beginner, intermediate, advanced or expert. |
| `proof` | `text` | oui |  | Proof of the level, quoted by the analysis and the letters. |
| `position` | `smallint unsigned` | non |  | Display order. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`).

**Clés étrangères** : aucune.

<a id="table-sources"></a>

### `sources`

Origins of the offers: France Travail API, e-mail alerts per platform, manual entry.

| Champ | Type | Vide permis | Défaut | Description |
| --- | --- | --- | --- | --- |
| `id` | `bigint unsigned`, auto-incrément | non |  | Primary key. |
| `name` | `varchar(255)` | non |  | Name shown in Filament. |
| `type` | `varchar(32)` | non |  | Source type (App\Enums\SourceType): france_travail, gmail_linkedin, gmail_wttj, gmail_freework, gmail_other, manual. |
| `active` | `tinyint(1)` | non | `1` | Inactive sources are skipped by the runs. |
| `created_at` | `timestamp` | oui |  | Creation date. |
| `updated_at` | `timestamp` | oui |  | Last update date. |

**Index** : clé primaire (`id`) ; unique (`type`).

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
