# Architecture technique

JobBrew tourne entièrement dans Docker, sur l'ordinateur d'Emmanuel. Une seule commande, `make up` (ou `docker compose up -d`), lance tout le système, n8n compris. n8n s'occupe des échanges avec l'extérieur : planification, collecte, notifications. Laravel porte la logique, les données et les appels à l'IA. Emmanuel valide dans Filament et envoie lui-même ses candidatures.

Les parties marquées « étape N » sont décrites d'après le cahier des charges et seront livrées à l'étape indiquée.

## Vue d'ensemble

```mermaid
flowchart LR
    subgraph Ordinateur["Ordinateur d'Emmanuel (Docker)"]
        web["web<br/>nginx"] --> app["app<br/>PHP-FPM, Laravel, Filament"]
        app --> db[("db<br/>MySQL")]
        app --> redis[("redis<br/>files et cache")]
        queue["queue<br/>analyses IA, notifications"] --> redis
        queue --> db
        scheduler["scheduler<br/>relances, sauvegardes"] --> db
        n8n["n8n<br/>horaires, collecte, notifications"]
        mailpit["mailpit<br/>e-mails de développement"]
        n8n -- "http://web/api/..." --> web
        app -- "http://n8n:5678/webhook/..." --> n8n
        app --> mailpit
    end
    Emmanuel(("Emmanuel")) -- "127.0.0.1:8460" --> web
    Emmanuel -- "127.0.0.1:8461" --> n8n
    n8n --> FT["API France Travail"]
    n8n --> Gmail["Gmail, libellé « Offres »"]
    n8n --> Notif["E-mail, Telegram ou ntfy"]
    queue --> IA["Claude : CLI ou API"]
```

## Conteneurs

| Service | Image | Rôle | Accès depuis l'ordinateur |
| --- | --- | --- | --- |
| `app` | `jobbrew-app:local` (construite) | PHP-FPM 8.5, Laravel 13, Filament 5 ; prépare l'application au démarrage | aucun |
| `queue` | `jobbrew-app:local` | `php artisan queue:work` : analyses IA, dossiers de réponse, notifications. Contient la CLI officielle Claude Code | aucun |
| `scheduler` | `jobbrew-app:local` | `php artisan schedule:work` : sauvegardes, relances, rattrapage | aucun |
| `web` | `nginx:1.30.9-alpine` | Sert les fichiers publics et transmet le reste à `app` | `127.0.0.1:8460` |
| `db` | `mysql:8.4.13` | Base de l'application (`jobbrew`) et base de test (`jobbrew_test`) | aucun |
| `redis` | `redis:8.12.2-alpine` | Files d'attente et cache, avec journal sur disque | aucun |
| `n8n` | `docker.n8n.io/n8nio/n8n:3.5.6` | Horaires, collecte, notifications ; base SQLite | `127.0.0.1:8461` |
| `mailpit` | `axllent/mailpit:v1.34.1` | Capture les e-mails sortants (profil `dev`) | `127.0.0.1:8462` |

**Règles de déploiement**

- Chaque service redémarre seul (`restart: unless-stopped`). Docker Desktop démarre à l'ouverture de session : dès que l'ordinateur est allumé et la session ouverte, le robot tourne.
- Aucun port n'est ouvert hors de `127.0.0.1`. MySQL et Redis ne sont pas publiés du tout. Les ports se règlent dans `.env` (`WEB_PORT`, `N8N_PORT`, `MAILPIT_PORT`).
- Les conteneurs se parlent sur le réseau interne de Docker : n8n appelle `http://web/api/...`, Laravel appelle `http://n8n:5678/webhook/...`.
- Fuseau `Europe/Paris` partout : `TZ` des conteneurs, `APP_TIMEZONE` de Laravel, `GENERIC_TIMEZONE` de n8n, `date.timezone` de PHP.
- Les versions des images sont fixées (décision 0009) : une montée de version est un choix.

## Image de l'application

Une seule image, construite depuis `docker/app/Dockerfile`, sert `app`, `queue` et `scheduler` (décision 0006). Elle contient :

| Élément | Version | Usage |
| --- | --- | --- |
| PHP-FPM (Debian 13) | 8.5.13 | Laravel ; extensions `bcmath`, `intl`, `pcntl`, `pdo_mysql`, `redis`, `sockets`, `zip` |
| Composer | 2.11.3 | Dépendances PHP |
| Node.js | 24.24.0 | Playwright, fabrication des PDF |
| Chromium de Playwright | Playwright 1.65.2 | Tests navigateur et impression des PDF |
| CLI Claude Code | 2.1.341 | Pilote `claude_code` (étape 5) ; installeur officiel, mise à jour automatique désactivée (décision 0008) |
| Client MySQL, sqlite3 | Debian | Sauvegardes |

Tous les processus tournent sous l'utilisateur `app` (UID 1000), jamais en root. Le code est monté en volume : une modification est visible sans reconstruire l'image.

## Démarrage

`make up` crée `.env` au premier lancement, avec des secrets aléatoires, puis démarre les services dans l'ordre et attend qu'ils soient prêts (décision 0011).

```mermaid
sequenceDiagram
    participant M as make up
    participant D as db, redis
    participant A as app
    participant Q as queue, scheduler, web
    M->>M: crée .env si absent (secrets aléatoires)
    M->>D: démarre
    D-->>M: prêts (contrôles de santé)
    M->>A: démarre
    A->>A: composer install, npm ci si besoin
    A->>A: migrations, fichiers Filament
    A-->>M: prêt
    M->>Q: démarre
```

## Configuration

Un seul fichier `.env`, jamais versionné, est lu par Docker Compose et par Laravel (décision 0010). `.env.example` en donne la liste complète et commentée.

| Variable | Rôle |
| --- | --- |
| `COMPOSE_PROFILES` | `dev` démarre aussi Mailpit |
| `WEB_PORT`, `N8N_PORT`, `MAILPIT_PORT` | Ports sur `127.0.0.1` |
| `APP_KEY` | Clé de chiffrement de Laravel (générée) |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | Mots de passe MySQL (générés) |
| `N8N_ENCRYPTION_KEY` | Chiffre les identifiants stockés par n8n (générée) |
| `N8N_API_TOKEN` | Jeton que n8n présente à l'API de Laravel (généré, étape 3) |
| `N8N_WEBHOOK_SECRET` | En-tête secret que Laravel envoie aux webhooks n8n (généré, étape 4) |
| `CLAUDE_CODE_OAUTH_TOKEN` | Jeton de l'abonnement Claude, produit par `claude setup-token` (étape 5) |
| `ANTHROPIC_API_KEY` | Clé d'API, pour le pilote `anthropic_api` (étape 5) |

## Modèle de données

Le profil maître vit en base, au même titre que les offres : les règles de tri et de rédaction lisent ces tables, jamais des valeurs écrites dans le code. Le détail de chaque table et de chaque champ est dans le document 03, généré depuis les migrations.

```mermaid
flowchart LR
    subgraph Profil["Profil maître"]
        skills[skills]
        experiences[experiences]
        profile_settings[profile_settings]
        cv_versions[cv_versions]
        profile_revisions[profile_revisions]
    end
    subgraph Veille
        sources[sources] --> offers[offers]
        alert_emails[alert_emails] --> offers
        offers --> offer_texts[offer_texts]
        offers --> offer_sightings[offer_sightings]
        search_queries[search_queries]
        runs[runs]
    end
    subgraph Redaction["Rédaction et suivi"]
        offers --> response_dossiers[response_dossiers]
        response_dossiers --> letter_versions[letter_versions]
        offers --> applications[applications]
        ai_calls[ai_calls] --> response_dossiers
    end
    cv_versions --> applications
    settings[settings]
```

- Statuts, verdicts et types sont des enums PHP : valeurs anglaises en base, libellés français dans Filament (décision 0031).
- Les cinq sources (France Travail, alertes LinkedIn, Welcome to the Jungle et Free-Work, saisie manuelle) sont insérées par la migration (décision 0032).
- La réponse brute de France Travail est gardée en texte, octet pour octet : une colonne JSON de MySQL réordonnerait ses clés (décision 0033).
- Rien n'est supprimé côté offres : écarter une offre l'archive.

## Profil maître

- **Import.** `make seed-profile` charge `storage/app/private/profile.json`, un fichier jamais versionné, par le service `ProfileImporter`. L'import se fait une fois ; ensuite, le profil se modifie dans Filament (décision 0027). Chaque clé du fichier est conservée : les réglages deviennent des lignes de `profile_settings` (décision 0028).
- **Historique.** Chaque modification ou suppression d'une compétence, d'une expérience, d'un réglage ou d'une version du CV garde la version précédente dans `profile_revisions`. L'écran « Historique » compare avant et après, et restaure (décision 0029).
- **Démonstration.** `make seed-demo` charge, dans une base vide uniquement, un profil fictif, huit offres d'entreprises fictives et trois CV PDF fictifs, par le même service d'import (décision 0030). Les captures de la documentation sont prises sur ces données.

## Échanges entre n8n et Laravel (étapes 3 et 4)

n8n et Laravel se parlent par une petite API JSON authentifiée, dans les deux sens. Chaque appel peut être rejoué sans créer de doublon.

| Point d'accès | Appelé par | Rôle |
| --- | --- | --- |
| `GET /api/schedule/should-run` | n8n, toutes les 30 min | Indique s'il faut passer, avec la date du dernier passage réussi |
| `GET /api/search-queries` | n8n | Recherches France Travail actives |
| `POST /api/offers/ingest` | n8n | Lot d'offres France Travail brutes ; idempotent par identifiant |
| `POST /api/alerts/ingest` | n8n | E-mails d'alerte bruts ; idempotent par identifiant de message |
| `POST /api/runs/{id}/finish` | n8n | Bilan du passage |
| Webhook n8n `run-now` | Laravel | Lance un passage immédiat |
| Webhook n8n `notify` | Laravel | Envoie une alerte, un résumé ou des relances |

- n8n vers Laravel : jeton `Bearer` (`N8N_API_TOKEN`). Laravel vers n8n : en-tête secret (`N8N_WEBHOOK_SECRET`).
- Laravel enregistre les données brutes, répond tout de suite, puis traite en file d'attente.
- Les workflows n8n sont exportés en JSON dans `n8n/workflows/`, sans identifiants.

## Pilotes d'IA (étape 5)

Deux pilotes, au choix dans les paramètres, derrière une interface `AiClient` :

- `claude_code` appelle la CLI officielle Claude Code, non modifiée, en mode non interactif (`claude -p`, sortie JSON, outils désactivés). Emmanuel génère lui-même son jeton avec `claude setup-token` ; l'application ne voit jamais son mot de passe et n'affiche aucun bouton « Se connecter avec Claude » (décision 0003).
- `anthropic_api` utilise une clé d'API facturée à l'usage.

Les tests utilisent un faux client, sans réseau. Chaque appel est journalisé avec ses jetons et son coût estimé.

## Sécurité

- Ports liés à `127.0.0.1` uniquement ; MySQL et Redis inaccessibles depuis l'ordinateur.
- Un seul compte Filament, créé par `make user` avec un mot de passe d'au moins 12 caractères (majuscules, minuscules, chiffres) ; ni inscription ni réinitialisation par e-mail (décision 0014).
- Secrets dans `.env`, générés au premier lancement. Identifiants France Travail et Google stockés chiffrés dans n8n.
- n8n n'envoie aucune donnée d'usage à son éditeur (télémétrie désactivée).
- Hors du dépôt Git : `.env`, `storage/app/private/` (profil maître et CV), `backups/`, `DOCS/private/`.

## Sauvegardes

`php artisan app:backup` (décision 0018) crée dans `backups/` un dossier daté contenant :

- `mysql.sql.gz` : export complet de la base de l'application ;
- `n8n-database.sqlite` : copie cohérente de la base de n8n ;
- `n8n-files.tar.gz` : le reste du volume n8n.

Le conteneur `scheduler` la lance chaque nuit à 3 h, et rattrape à la demi-heure suivante si la dernière sauvegarde a plus de 25 heures (ordinateur éteint la nuit). `make backup` la lance à la demande. Les 14 sauvegardes les plus récentes sont gardées.

## Tests et documentation

- Tests Pest (décision 0004) sur une base MySQL dédiée, `jobbrew_test` (décision 0012) : logique, commandes, accès au panneau, règles de l'installation Docker, complétude du journal des décisions.
- Tests navigateur avec le plugin de Pest, qui pilote le Chromium de Playwright : chaque écran et chaque parcours, sans erreur JavaScript.
- `make docs` régénère le document 03 depuis la base de test (décision 0016), prend les captures d'écran (décision 0017) et produit les 7 PDF (décision 0015).
