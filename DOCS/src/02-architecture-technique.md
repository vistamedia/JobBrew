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
        scheduler["scheduler<br/>sauvegardes, rattrapage"] --> db
        n8n["n8n<br/>horaires, collecte, notifications"]
        mailpit["mailpit<br/>e-mails de développement"]
        n8n -- "http://web/api/..." --> web
        app -- "http://n8n:5678/webhook/..." --> n8n
        app --> mailpit
    end
    Emmanuel(("Emmanuel")) -- "127.0.0.1:8460" --> web
    Emmanuel -- "127.0.0.1:8461" --> n8n
    n8n --> FT["Site de France Travail<br/>(robot, robots.txt respecté)"]
    n8n --> Gmail["Gmail, libellé « Offres »"]
    n8n --> Notif["E-mail, Telegram ou ntfy"]
    queue --> IA["Claude : CLI ou API"]
```

## Conteneurs

| Service | Image | Rôle | Accès depuis l'ordinateur |
| --- | --- | --- | --- |
| `app` | `jobbrew-app:local` (construite) | PHP-FPM 8.5, Laravel 13, Filament 5 ; prépare l'application au démarrage | aucun |
| `queue` | `jobbrew-app:local` | `php artisan queue:work` : analyses IA, dossiers de réponse, notifications. Contient la CLI officielle Claude Code | aucun |
| `scheduler` | `jobbrew-app:local` | `php artisan schedule:work` : sauvegardes, relances ; au démarrage, rattrapage des passages | aucun |
| `web` | `nginx:1.30.9-alpine` | Sert les fichiers publics et transmet le reste à `app` | `127.0.0.1:8460` |
| `db` | `mysql:8.4.13` | Base de l'application (`jobbrew`) et base de test (`jobbrew_test`) | aucun |
| `redis` | `redis:8.12.2-alpine` | Files d'attente et cache, avec journal sur disque | aucun |
| `n8n` | `docker.n8n.io/n8nio/n8n:3.5.6` | Horaires, collecte, notifications ; base SQLite ; workflows et identifiants importés au démarrage | `127.0.0.1:8461` |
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
| CLI Claude Code | 2.1.341 | Pilote `claude_code` ; installeur officiel, mise à jour automatique désactivée (décision 0008) |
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
| `N8N_API_TOKEN` | Jeton que n8n présente à l'API de Laravel (généré) |
| `N8N_WEBHOOK_SECRET` | En-tête secret que Laravel envoie aux webhooks n8n (généré) |
| `FRANCE_TRAVAIL_USER_AGENT`, `FRANCE_TRAVAIL_MAX_REQUESTS` | Facultatifs : nom sous lequel le robot se présente (ASCII seulement), plafond de requêtes par passage (200) |
| `RUN_STALE_AFTER_MINUTES`, `RUN_CATCH_UP_AFTER_HOURS` | Facultatifs : passage « en cours » fermé en échec après 60 minutes ; rattrapage si le dernier passage réussi a plus de 2 heures |
| `CLAUDE_CODE_OAUTH_TOKEN` | Jeton de l'abonnement Claude, produit par `claude setup-token`, pour le pilote `claude_code` |
| `ANTHROPIC_API_KEY` | Clé d'API, pour le pilote `anthropic_api` |
| `AI_USD_TO_EUR`, `AI_TIMEOUT`, `AI_MAX_TOKENS` | Facultatifs : taux de conversion des coûts (0,93), délai d'un appel (300 s), jetons de sortie au plus (16 000) |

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
        offer_payloads[offer_payloads] --> offers
        alert_emails[alert_emails] --> offers
        offers --> offer_texts[offer_texts]
        offers --> offer_sightings[offer_sightings]
        search_queries[search_queries] --> search_results[search_results]
        runs[runs] --> search_results
        runs --> offer_payloads
        runs --> alert_emails
    end
    subgraph Redaction["Rédaction et suivi"]
        offers --> response_dossiers[response_dossiers]
        response_dossiers --> letter_versions[letter_versions]
        offers --> applications[applications]
        ai_calls[ai_calls] --> response_dossiers
        offers --> ai_calls
    end
    cv_versions --> applications
    settings[settings]
```

- Statuts, verdicts et types sont des enums PHP : valeurs anglaises en base, libellés français dans Filament (décision 0031).
- Les six sources (France Travail, alertes LinkedIn, Welcome to the Jungle, Free-Work et autres plateformes, saisie manuelle) sont insérées par les migrations (décisions 0032 et 0059).
- La réponse brute de France Travail est gardée en texte, octet pour octet : une colonne JSON de MySQL réordonnerait ses clés (décision 0033). Chaque offre reçue a sa ligne dans `offer_payloads` (décision 0037).
- Les seuils de republication et d'offre recyclée, les horaires et les jours de passage sont dans `settings` (décisions 0040 et 0046).
- Chaque offre vue par le robot dans une page de résultats a sa ligne dans `search_results`, avec la raison pour laquelle sa fiche a été lue ou non (décision 0045).
- Chaque appel à l'IA a sa ligne dans `ai_calls`, avec sa réponse entière ; l'analyse d'une offre est dans `offers.analysis`, avec l'appel qui l'a donnée (décisions 0056 et 0057).
- Rien n'est supprimé côté offres : écarter une offre l'archive.

## Profil maître

- **Import.** `make seed-profile` charge `storage/app/private/profile.json`, un fichier jamais versionné, par le service `ProfileImporter`. L'import se fait une fois ; ensuite, le profil se modifie dans Filament (décision 0027). Chaque clé du fichier est conservée : les réglages deviennent des lignes de `profile_settings` (décision 0028).
- **Historique.** Chaque modification ou suppression d'une compétence, d'une expérience, d'un réglage ou d'une version du CV garde la version précédente dans `profile_revisions`. L'écran « Historique » compare avant et après, et restaure (décision 0029).
- **Démonstration.** `make seed-demo` charge, dans une base vide uniquement, un profil fictif, huit offres d'entreprises fictives, trois e-mails d'alerte fictifs, trois CV PDF fictifs, deux recherches France Travail et quatre passages fictifs, par le même service d'import (décision 0030). Les captures de la documentation sont prises sur ces données.

## Échanges entre n8n et Laravel

n8n et Laravel se parlent par une petite API JSON authentifiée, dans les deux sens. Chaque appel peut être rejoué sans créer de doublon. n8n atteint l'extérieur (site de France Travail, Gmail) ; Laravel décide de tout (passer ou non, quelles pages lire, que garder).

| Point d'accès | Appelé par | Rôle |
| --- | --- | --- |
| `GET /api/schedule/should-run` | n8n, toutes les 30 min, et son webhook `run-now` | Passer ou non ; si oui, crée le passage et donne `run_id` et `since` (décision 0046) |
| `GET /api/search-queries` | n8n | Recherches France Travail actives et première page de résultats de chacune |
| `POST /api/france-travail/responses` | n8n | Une page lue par le robot ; réponse : les pages suivantes à lire (décision 0045) |
| `POST /api/alerts/ingest` | n8n | Un e-mail d'alerte du libellé Gmail « Offres » |
| `POST /api/runs/{id}/finish` | n8n | Bilan du passage : erreurs, compteurs de n8n (décision 0047) |
| `POST /api/runs/abort` | Workflow d'erreur de n8n | Ferme en échec le passage d'une exécution arrêtée sur une erreur |
| `POST /api/offers/ingest` | n8n | Une réponse de l'API « Offres d'emploi » ; inutilisé tant que France Travail ne la propose plus (décision 0037) |
| Webhook n8n `run-now` | Laravel | Lance un passage immédiat : bouton « Lancer un passage », « Relancer », rattrapage (décision 0048) |
| Webhook n8n `notify` | Laravel | Envoie une alerte, un résumé ou des relances (étape 6) |

- n8n vers Laravel : jeton `Bearer` (`N8N_API_TOKEN`), comparé en temps constant ; sans jeton configuré, l'API refuse tout (401). Laravel vers n8n : en-tête `X-JobBrew-Secret` (`N8N_WEBHOOK_SECRET`), vérifié par n8n.
- Ce qui arrive sur `/api/*` n'est ni rogné ni transformé : les middlewares `TrimStrings` et `ConvertEmptyStringsToNull` y sont coupés.
- Une erreur de validation ou de traitement s'ajoute au journal d'erreurs du passage nommé par `run_id`, s'il existe.

### Workflows n8n

Deux workflows sont exportés en JSON dans `n8n/workflows/`, sans identifiants (décision 0050) :

- **JobBrew — Passage** (`passage.json`), publié : deux déclencheurs et trois branches exécutées l'une après l'autre ;
- **JobBrew — Erreur de passage** (`erreur-de-passage.json`) : si le premier s'arrête sur une erreur, il appelle `runs/abort`.

```mermaid
flowchart LR
    cron["Toutes les 30 minutes"] --> sr1["should-run<br/>trigger=scheduled"]
    hook["Webhook run-now<br/>(secret vérifié)"] --> sr2["should-run<br/>trigger=manual ou catch_up"] --> rep["Réponse à Laravel"]
    sr1 --> go{"Passer ?"}
    rep --> go
    go -- "1. robot" --> sq["search-queries"] --> loop{"Des pages<br/>à lire ?"} --> split["Pages à lire"] --> read["Lire la page<br/>(3 s d'intervalle)"] --> post["france-travail/responses"] --> loop
    go -- "2. Gmail" --> labels["Libellés"] --> mails["E-mails de « Offres »<br/>sans « Offres/traité »"] --> ingest["alerts/ingest"] --> ok{"Accepté ?"} --> mark["Poser « Offres/traité »"]
    go -- "3. bilan" --> bilan["Erreurs et compteurs de n8n"] --> finish["runs/{id}/finish"]
```

Au démarrage du conteneur n8n, `docker/n8n/init.sh` :

1. la première fois seulement, démarre n8n une fois, sur un port à part et jusqu'à la fin de son démarrage, pour qu'il crée sa clé de chiffrement (les commandes d'import la demandent) ; si l'import échoue, ce premier démarrage est refait au démarrage suivant ;
2. crée les identifiants internes depuis `.env` : « API JobBrew (Laravel) » (jeton Bearer) et « Secret des webhooks JobBrew » (en-tête), de nouveau quand un secret change ;
3. crée une fois l'identifiant « Gmail (JobBrew) », vide, limité à la portée `gmail.modify` (décision 0051) ;
4. importe les workflows au premier démarrage et quand leurs fichiers changent, puis publie « JobBrew — Passage ».

Les secrets ne passent que par un fichier temporaire du conteneur, supprimé aussitôt. Une modification faite dans l'éditeur de n8n est remplacée quand le fichier du dépôt change : il faut la reporter dans le dépôt.

### Passages

```mermaid
sequenceDiagram
    participant N as n8n
    participant A as API (app)
    participant FT as Site France Travail
    participant G as Gmail
    N->>A: GET should-run
    A-->>N: run, run_id, since
    N->>A: GET search-queries?run_id
    A-->>N: première page de chaque recherche
    loop tant que Laravel demande des pages
        N->>FT: page de résultats ou fiche (3 s d'intervalle)
        N->>A: POST france-travail/responses
        A-->>N: pages suivantes
    end
    N->>G: e-mails de « Offres » sans « Offres/traité »
    N->>A: POST alerts/ingest (un e-mail par requête)
    N->>G: libellé « Offres/traité » après une réponse 2xx
    N->>A: POST runs/{id}/finish
```

- **Décision de passer** (`RunStarter`, décision 0046). Planifié : oui si le dernier horaire atteint (horaires et jours de `settings`) est postérieur au début du dernier passage réussi et n'a pas encore été tenté. Manuel ou rattrapage : tout de suite. Jamais deux passages à la fois ; un passage « en cours » depuis plus de 60 minutes est fermé en échec. `since` est le début du dernier passage réussi.
- **Bilan** (`RunFinisher`, `RunCounts`, décision 0047). Laravel calcule les compteurs à partir de ce que le passage a reçu (`offer_payloads.outcome`, `alert_emails.outcomes`), de nouveau à chaque élément traité par la file. Statut : échec si n8n le dit, ou s'il y a des erreurs et rien de reçu ; partiel s'il y a des erreurs ; réussi sinon. Seul un passage réussi avance `since`.
- **Lancement et rattrapage** (`N8nClient`, décision 0048). « Lancer un passage » et « Relancer » appellent `run-now` ; n8n répond dès que Laravel a créé le passage. Au démarrage du conteneur `scheduler`, `php artisan runs:catch-up --wait=600` demande un passage si le dernier passage réussi a plus de 2 heures, en réessayant tant que n8n démarre.

### Robot France Travail

L'API « Offres d'emploi » n'étant plus proposée, n8n lit le site public `candidat.francetravail.fr`, sur les indications de Laravel (`App\Robot\FranceTravailRobot`, décision 0045) :

- **Pages de résultats** : `/offres/recherche?lieux=…&rayon=…&domaine=M18&typeContrat=CDI,CDD&tri=1&emission=…&range=0-19`, sans jamais de mots-clés, que robots.txt ferme aux robots. `emission` (1, 3, 7, 14 ou 31 jours) couvre le temps écoulé depuis le dernier passage réussi. La page suivante est demandée tant que la page contient une offre jamais vue. Une recherche arrêtée avant sa fin (plafond, page refusée ou illisible) retient la date d'où elle repart (`search_queries.resume_since`) : au passage suivant, elle relit les pages, offres connues comprises, jusqu'à cette date. Tant qu'aucun passage n'a réussi, la période part du dernier passage où le robot a lu des pages.
- **Tri** (`SearchResultsPage`, `search_results`) : une offre jamais vue est lue si elle correspond à une offre d'alerte qui attend son texte (décision 0049), ou si son intitulé ou son extrait contient un mot-clé, ou si son intitulé contient un mot large ; elle est ignorée si elle est déjà connue ou si un filtre rédhibitoire l'écarte d'après son intitulé, son contrat et son lieu.
- **Fiches** : `/api-descriptifoffre/offre/{numéro}`, le JSON que la page d'une offre charge pour tout visiteur. Il est gardé octet pour octet dans `offer_payloads` (format `web`), puis traité en file comme une offre de l'API (`FranceTravailWebOffer`) ; le texte complet réunit la description et les rubriques de la page (entreprise, expérience, compétences, salaire…). Une offre lue pour un mot large sans mot-clé dans son texte est gardée « hors recherche », sans créer d'offre.
- **Politesse** : en-tête `User-Agent` « JobBrew/1.0 (robot personnel de recherche d'emploi…) », en ASCII (un accent fait répondre 409 au site) ; une requête toutes les 3 secondes ; 200 requêtes au plus par passage ; chaque adresse produite est vérifiée contre les règles de robots.txt (`RobotsTxt`).
- **Erreurs** : une page refusée, illisible ou à la structure changée s'ajoute aux erreurs du passage, qui devient partiel.

### E-mails d'alerte

Un e-mail par requête, tel que le nœud Gmail de n8n le lit (décision 0041) :

```text
{"run_id": 12, "message_id": "18f3c0de5a7b2e91", "sender": "LinkedIn Job Alerts <jobalerts-noreply@linkedin.com>",
 "subject": "...", "received_at": "2026-12-10T08:59:37+01:00", "headers": {...}, "html": "...", "text": "..."}
```

`message_id` est l'identifiant Gmail, unique : à la première réception, réponse 202 ; ensuite, 200 avec `"already_received": true`, sans rien stocker de nouveau. n8n ne pose « Offres/traité » qu'après une réponse 2xx.

### Offres de l'API France Travail

Si France Travail rouvre l'API, n8n transmettra la réponse en texte (nœud HTTP, réponse « Text »), sans la décoder (décision 0037) :

```text
{"run_id": 12, "response": "{\"resultats\": [{\"id\": \"201ABCD\", ...}], \"filtresPossibles\": [...]}"}
```

Laravel découpe la liste `resultats` sans la décoder : chaque offre est un morceau exact de la réponse, rangé dans `offer_payloads` (format `api`). Réponse immédiate : `HTTP 202  {"received": 3, "stored": 1, "already_received": 2}`.

### Traitement

```mermaid
sequenceDiagram
    participant N as n8n
    participant A as API (app)
    participant Q as File Redis (queue)
    participant D as MySQL
    N->>A: fiche France Travail, e-mail d'alerte
    A->>D: données brutes (offer_payloads, alert_emails)
    A-->>N: réponse tout de suite
    A->>Q: ProcessOfferPayload, ProcessAlertEmail
    Q->>D: lecture, normalisation, dédoublonnage, filtres, compteurs du passage
```

1. **Lecture.** Une fiche France Travail est lue par `FranceTravailWebOffer` (site) ou `FranceTravailOffer` (API). Un e-mail passe par l'analyseur de sa plateforme, choisi au domaine de l'expéditeur (`LinkedinAlertParser`, `FreeworkAlertParser`, décision 0042). Sans analyseur, l'e-mail passe par le repli IA (`ExtractAlertEmail`, décision 0059).
2. **Normalisation** (`App\Ingestion\Normalization`) : URL canonique sans paramètres de suivi, salaire annuel brut minimum et maximum, commune et coordonnées, empreinte.
3. **Dédoublonnage** (`OfferIngestor`, décision 0040) : identifiant à la source, URL canonique, empreinte, puis texte presque identique (coefficient de Dice sur les paires de mots, seuil dans `settings`). Une offre connue reçoit une apparition (doublon ou republication) et ce qui lui manquait ; un nouveau texte s'ajoute à `offer_texts` sans remplacer l'ancien.
4. **Filtres** (`App\Ingestion\Filters`, décision 0038) : six filtres, dans l'ordre du cahier, avec les mots-clés du profil maître. Le filtre de lieu situe les communes grâce à `database/data/geo/communes.csv.gz`, données publiques de l'État lues sans réseau (décision 0039).
5. **Verdict provisoire** : « Non » avec la règle en cause, « À compléter » pour un extrait ; une offre complète qui franchit les filtres passe « À analyser » et la tâche `AnalyzeOffer` part dans la file `ai` (décision 0058).
6. **Compteurs** : l'issue (créée, filtrée, doublon, republiée, hors recherche) est notée sur la réponse ou l'e-mail, et les compteurs du passage sont recalculés.

Les tâches font trois essais. Les rejouer ne change rien : l'offre est retrouvée par son identifiant.

## Pilotes d'IA

Deux pilotes, au choix dans « Paramètres », derrière l'interface `AiClient` (décisions 0003 et 0053 à 0058). `OfferAnalyzer` et le repli IA des e-mails ne voient que cette interface ; les tests utilisent un faux client, sans réseau.

```mermaid
flowchart LR
    ing["OfferIngestor<br/>filtres franchis"] --> job["AnalyzeOffer<br/>(file ai)"]
    mail["ProcessAlertEmail<br/>sans analyseur"] --> job2["ExtractAlertEmail<br/>(file ai)"]
    job --> an["OfferAnalyzer<br/>profil, prompt, validation"]
    job2 --> ex["AlertEmailExtractor<br/>contrôle dans l'e-mail"]
    an --> gw["AiGateway<br/>cache, limites, journal"]
    ex --> gw
    gw --> cc["ClaudeCodeClient<br/>claude -p"]
    gw --> api["AnthropicApiClient<br/>SDK PHP officiel"]
    gw --> log[("ai_calls")]
    cc --> claude["Claude"]
    api --> claude
```

- **`claude_code`** (décision 0054) : la CLI officielle, non modifiée, avec le jeton de `claude setup-token`.

  ```text
  claude -p --output-format json --json-schema <schéma> --model <modèle> --effort <effort>
         --system-prompt-file <fichier> --tools "" --strict-mcp-config --disable-slash-commands
         --setting-sources "" --no-session-persistence --max-turns 5        (offre sur l'entrée standard)
  ```

  La CLI tourne dans un dossier vide (`storage/app/claude-code`) : elle ne lit ni le `CLAUDE.md`, ni les réglages, ni les serveurs MCP du projet, et n'a aucun outil. `ANTHROPIC_API_KEY` et `ANTHROPIC_AUTH_TOKEN` sont retirés de son environnement, sinon elle les utiliserait avant le jeton ; le trafic non essentiel (télémétrie, rapports d'erreur, mises à jour) est coupé. La réponse est le champ `structured_output` de la sortie JSON.
- **`anthropic_api`** (décision 0055) : le SDK PHP officiel (`anthropic-ai/sdk`), sortie structurée par schéma, mise en cache du prompt, repli côté serveur sur refus (`fallbacks: "default"`).
- **Passerelle** (`AiGateway`, décision 0057) : une requête déjà répondue (même empreinte : tâche, modèle, effort, version du prompt, consignes et profil, texte, schéma) n'est pas renvoyée. Avant l'envoi : pilote configuré, pas de pause demandée par Claude, limite non atteinte (40 appels par jour avec l'abonnement, 20 € par mois avec l'API, réglables). L'appel est écrit dans `ai_calls` avant de partir, sous un verrou, puis complété : statut, réponse telle que reçue, jetons, coût estimé en dollars et en euros, durée. Quand Claude demande d'attendre (limite de l'abonnement, 429, 529), aucun appel pendant 30 minutes.
- **Prompts** versionnés dans `resources/prompts/` (`offer-analysis`, `alert-extraction`, `connection-check`), chacun avec son schéma JSON, le même pour les deux pilotes. Le profil maître est injecté au moment de l'appel, jamais écrit dans ces fichiers.
- **Profil envoyé** (`ProfileDigest`, décision 0056) : une ligne numérotée par fait (`[S3]` compétence, `[E2.1]` réalisation, `[C5]` critère…), sans nom, téléphone, adresse, e-mail ni termes interdits.
- **Validation** (`AnalysisValidator`) : schéma (`opis/json-schema`), lignes citées existantes, niveau du profil lu en base, écart au moins égal à la différence des niveaux, verdict conforme aux règles, score de 0 à 100. Une réponse invalide est marquée « invalide » dans le journal et redemandée une fois avec la liste des erreurs.
- **Files** (décision 0058) : `queue:work redis --queue=default,ai` traite l'ingestion avant les analyses ; une tâche d'IA dispose de 660 secondes. Rien ne peut partir : l'offre reste « À analyser » ; deux réponses invalides ou trois erreurs : « Analyse en échec ». `php artisan ai:process-pending`, tous les quarts d'heure, remet en file ce qui attend dès qu'aucune limite ne bloque.
- **Essai** : `php artisan ai:check` envoie une courte requête sans donnée personnelle par le pilote choisi et affiche la réponse, les jetons et le coût.

## Sécurité

- Ports liés à `127.0.0.1` uniquement ; MySQL et Redis inaccessibles depuis l'ordinateur.
- Un seul compte Filament, créé par `make user` avec un mot de passe d'au moins 12 caractères (majuscules, minuscules, chiffres) ; ni inscription ni réinitialisation par e-mail (décision 0014).
- Secrets dans `.env`, générés au premier lancement. Identifiants internes et identifiant Google stockés chiffrés dans n8n ; les workflows du dépôt n'en contiennent aucun (un test le vérifie).
- Accès Gmail limité à la portée `gmail.modify`, la plus petite qui permette de poser un libellé : le workflow lit les e-mails de « Offres » et pose « Offres/traité », rien d'autre.
- Le robot France Travail ne lit que des pages ouvertes aux robots par robots.txt, se nomme, et ne se connecte jamais à l'espace personnel.
- n8n n'envoie aucune donnée d'usage à son éditeur (télémétrie désactivée) ; la CLI Claude Code non plus (`CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC`).
- À Claude ne partent que le texte des offres, le profil maître sans nom ni coordonnées, et le contenu des e-mails d'alerte d'une plateforme sans analyseur. Les tests ne joignent jamais Claude : jeton et clé vidés par `phpunit.xml`, faux pilotes dans `tests/TestCase.php`.
- Hors du dépôt Git : `.env`, `storage/app/private/` (profil maître et CV), `backups/`, `DOCS/private/`, `tests/fixtures/emails/private/` (e-mails d'alerte réels).

## Sauvegardes

`php artisan app:backup` (décision 0018) crée dans `backups/` un dossier daté contenant :

- `mysql.sql.gz` : export complet de la base de l'application ;
- `n8n-database.sqlite` : copie cohérente de la base de n8n ;
- `n8n-files.tar.gz` : le reste du volume n8n.

Le conteneur `scheduler` la lance chaque nuit à 3 h, et rattrape à la demi-heure suivante si la dernière sauvegarde a plus de 25 heures (ordinateur éteint la nuit). `make backup` la lance à la demande. Les 14 sauvegardes les plus récentes sont gardées.

## Tests et documentation

- Tests Pest (décision 0004) sur une base MySQL dédiée, `jobbrew_test` (décision 0012) : logique, commandes, accès au panneau, règles de l'installation Docker, complétude du journal des décisions, API d'ingestion et des passages, chaque filtre, analyseurs d'alertes, robot France Travail (sur des copies fictives des pages du site), workflows n8n (aucun identifiant, routes existantes), analyse par IA (validation, cache, plafond, budget, repli des e-mails), et les deux pilotes : la CLI simulée (`Process::fake`) et l'API par un faux client HTTP, avec la même analyse par les deux. Les webhooks de n8n sont simulés (`Http::fake`). Quand le profil maître réel est présent, un test vérifie qu'aucun de ses textes privés n'est dans un fichier versionné.
- Les analyseurs se testent sur des copies anonymisées d'e-mails réels (`tests/fixtures/emails/`, décision 0036) ; les originaux restent dans un dossier ignoré par Git.
- Tests navigateur avec le plugin de Pest, qui pilote le Chromium de Playwright : chaque écran et chaque parcours, sans erreur JavaScript.
- `make docs` régénère le document 03 depuis la base de test (décision 0016), prend les captures d'écran (décision 0017) et produit les 7 PDF (décision 0015).
