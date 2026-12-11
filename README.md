# <img src="DOCS/assets/jobbrew-logo.png" alt="JobBrew" width="320">

Assistant de recherche d'emploi : JobBrew surveille les offres ciblées plusieurs fois par jour, les conserve en entier, les trie, puis prépare pour chaque offre retenue un dossier de réponse avec plusieurs versions de lettre. **Il n'envoie jamais rien** : Emmanuel lit, corrige, valide et envoie lui-même.

> **English summary.** JobBrew is a local job-search assistant built with Laravel, Filament, n8n and Docker. Several times a day, n8n reads the public France Travail job board (with a polite, self-identified robot that follows robots.txt, since France Travail withdrew its job-offers API) and the job-alert e-mails of a Gmail label. Laravel decides which pages to read, stores every offer in full, deduplicates and filters them, asks Claude for an analysis, notifies its owner of every matching offer (e-mail, Telegram or ntfy, sent by n8n), and prepares cover-letter drafts. A human validates and sends every application: the app never sends anything, and never reads LinkedIn, Welcome to the Jungle or Free-Work pages.

**État : étape 7 sur 8 livrée** (socle Docker, connexion, profil maître avec son historique, ingestion des offres avec conservation intégrale, dédoublonnage, republications et filtres rédhibitoires, lecture des alertes, passages planifiés, manuels et de rattrapage par n8n, robot du site de France Travail, journal des passages, analyse de chaque offre par Claude avec son tableau des écarts, verdict et score, par l'abonnement Claude ou l'API, avec plafond et budget ; notifications par e-mail, Telegram ou ntfy : alerte pour chaque offre « Oui », résumé de passage, relances, limites de l'IA, plage silencieuse ; dossier de réponse : lecture de l'offre, arguments prouvés, points faibles, deux ou trois versions de lettre à choisir, modifier ou régénérer avec une consigne, contrôle des termes interdits, CV recommandé ; suivi des candidatures en liste et en tableau Kanban, relances, export CSV des démarches). Voir la [spécification fonctionnelle](DOCS/01-specification-fonctionnelle.pdf).

![Liste des offres, sur les données de démonstration](DOCS/src/images/offres-liste.png)

## Le problème

Chercher un emploi, c'est surveiller plusieurs sites chaque jour, relire les mêmes offres republiées, trier celles qui ne correspondent pas, puis écrire une lettre différente pour chacune. JobBrew automatise la veille et le tri, et aide à réfléchir avant d'écrire, sans jamais agir à la place de la personne qui cherche.

## Principes

- **Validation humaine obligatoire** : aucune candidature, aucun message, aucun formulaire n'est envoyé par l'application.
- **Sources autorisées uniquement** : site de France Travail, lu par un robot qui se nomme, respecte robots.txt et espace ses requêtes (l'API officielle n'est plus proposée), alertes e-mail, saisie manuelle. Aucune lecture automatique des pages de LinkedIn, Welcome to the Jungle ou Free-Work.
- **Conservation intégrale** : chaque offre et chaque e-mail sont gardés en entier, jamais supprimés.
- **Tout en local** : l'application tourne dans Docker sur l'ordinateur de son utilisateur.

## Gmail et confidentialité

JobBrew est un outil personnel : il tourne sur l'ordinateur de son auteur, n'est pas hébergé en ligne et n'a pas d'autres utilisateurs. Il se connecte au compte Gmail de son auteur par OAuth, avec la seule portée `gmail.modify`, pour lire les e-mails d'alertes d'offres rangés sous le libellé « Offres » et leur ajouter le libellé « Offres/traité » une fois enregistrés. Il n'envoie, ne supprime et ne déplace aucun e-mail. Ses notifications partent par le serveur SMTP, Telegram ou ntfy que choisit son utilisateur, jamais par Gmail. À Claude ne partent que le texte des offres et leur analyse, le profil professionnel sans nom ni coordonnées (la signature des lettres est ajoutée en local), et le contenu des alertes d'un site que JobBrew ne sait pas lire lui-même. Détails : [règles de confidentialité](PRIVACY.md).

## Architecture

```mermaid
flowchart LR
    n8n["n8n<br/>horaires, collecte, notifications"] -- API JSON --> laravel["Laravel + Filament<br/>données, règles, IA"]
    laravel -- webhooks --> n8n
    n8n --> sources["Site de France Travail<br/>Gmail"]
    n8n --> notif["E-mail, Telegram, ntfy"]
    laravel --> ia["Claude"]
    humain(("Emmanuel")) -- valide et envoie lui-même --> laravel
```

n8n gère les échanges avec l'extérieur ; Laravel garde les données, applique les règles et appelle l'IA ; Filament est le poste de travail. Détails : [architecture technique](DOCS/02-architecture-technique.pdf).

## Installation

Prérequis : Docker Desktop. Puis :

```sh
git clone https://github.com/vistamedia/JobBrew.git && cd JobBrew
make up      # crée .env, construit l'image, démarre tout
make user    # crée le compte de connexion
```

Pour essayer avec des données fictives : `make seed-demo`. Pour charger un vrai profil : le déposer dans `storage/app/private/profile.json`, puis `make seed-profile`.

JobBrew répond sur http://127.0.0.1:8460, n8n sur http://127.0.0.1:8461. Pas à pas : [guide d'installation](DOCS/05-guide-installation.pdf).

**Analyse par IA.** Deux pilotes, au choix dans « Paramètres » : la CLI officielle Claude Code avec le jeton de votre propre abonnement (`claude setup-token`, dans `CLAUDE_CODE_OAUTH_TOKEN`), ou une clé d'API facturée à l'usage (`ANTHROPIC_API_KEY`). Si vous installez JobBrew pour vous-même, la clé d'API est le choix conseillé. `make artisan c="ai:check"` vérifie la connexion.

**Notifications.** Par e-mail (dans Mailpit, sur http://127.0.0.1:8462, tant que le serveur SMTP n'est pas réglé dans n8n), et sur le téléphone par Telegram ou ntfy ; « Paramètres » > « Envoyer un essai » vérifie les réglages.

![Tableau des écarts d'une offre, sur les données de démonstration](DOCS/src/images/offre-ecarts.png)

**Dossier de réponse et suivi.** Pour une offre « Oui » ou « Peut-être », « Préparer le dossier » demande à Claude la lecture de l'offre, les arguments et leurs preuves, les points faibles et deux ou trois versions de lettre, côte à côte ; on en choisit une, on la modifie ou on la fait réécrire avec une consigne. Les termes interdits du profil bloquent la copie. « Candidatures » suit chaque candidature jusqu'à la réponse et exporte les démarches pour France Travail.

![Versions de lettre d'un dossier de réponse, sur les données de démonstration](DOCS/src/images/dossier-versions.png)

## Documentation

| Document | Contenu |
| --- | --- |
| [01 — Spécification fonctionnelle](DOCS/01-specification-fonctionnelle.pdf) | Besoins, règles métier, écrans, parcours |
| [02 — Architecture technique](DOCS/02-architecture-technique.pdf) | Conteneurs, échanges, pilotes d'IA, sécurité, sauvegardes |
| [03 — Schéma de la base de données](DOCS/03-schema-base-de-donnees.pdf) | Généré depuis les migrations |
| [04 — README](DOCS/04-readme.pdf) | Ce document |
| [05 — Guide d'installation](DOCS/05-guide-installation.pdf) | D'une machine vide à la première connexion |
| [06 — Guide d'utilisation](DOCS/06-guide-utilisation.pdf) | Le travail quotidien |
| [07 — Journal des décisions](DOCS/07-journal-des-decisions.pdf) | Chaque décision, avec ses alternatives |

Les sources sont en Markdown dans `DOCS/src/` ; `make docs` régénère les PDF.

## Tests

```sh
make test
```

Pest pour la logique, et le plugin navigateur de Pest, qui pilote Playwright, pour chaque écran. Aucun appel réseau réel : les pages de France Travail sont des copies fictives, les webhooks de n8n et les envois de notifications sont simulés, Claude est remplacé par un faux client (la CLI et l'API sont simulées pour tester les deux pilotes).

## Technologies

PHP 8.5, Laravel 13, Filament 5, MySQL 8.4, Redis, n8n, Docker, Claude (CLI Claude Code et SDK PHP d'Anthropic), Pest, Playwright.

## Contact

emmanuel.danan@gmail.com
