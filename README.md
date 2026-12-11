# <img src="DOCS/assets/jobbrew-logo.png" alt="JobBrew" width="320">

[![Intégration continue](https://github.com/vistamedia/JobBrew/actions/workflows/ci.yml/badge.svg)](https://github.com/vistamedia/JobBrew/actions/workflows/ci.yml)

Assistant de recherche d'emploi : JobBrew surveille les offres ciblées plusieurs fois par jour, les conserve en entier, les trie, puis prépare pour chaque offre retenue un dossier de réponse avec plusieurs versions de lettre. **Il n'envoie jamais rien** : Emmanuel lit, corrige, valide et envoie lui-même.

> **English summary.** JobBrew is a local job-search assistant built with Laravel, Filament, n8n and Docker. Five times a day, n8n reads the public France Travail job board (with a polite, self-identified robot that follows robots.txt, since France Travail withdrew its job-offers API) and the job-alert e-mails of a Gmail label. Laravel decides which pages to read, stores every offer in full, deduplicates it, spots reposted offers, applies hard filters, and asks Claude for an analysis: a requirement-by-requirement gap table checked against the owner's master profile, a verdict and a score. Its owner is notified of every matching offer (e-mail, Telegram or ntfy, sent by n8n). On request, Claude prepares a response file: what the recruiter is looking for, arguments backed by the profile, weak points, and two or three cover letters to choose, edit or rewrite with an instruction. The applications are then tracked up to the answer, with an export for France Travail, the French public employment service. A human validates and sends every application: the app never sends anything, and never reads LinkedIn, Welcome to the Jungle or Free-Work pages. The screenshots below use fictional data; every screen is covered by browser tests (Pest and Playwright), run by GitHub Actions on every push. Free software, licensed under the GNU GPL v3.

**État : V1 livrée** (huit étapes). Voir la [spécification fonctionnelle](DOCS/01-specification-fonctionnelle.pdf).

![Liste des offres, sur les données de démonstration](DOCS/src/images/offres-liste.png)

## Le problème

Chercher un emploi, c'est surveiller plusieurs sites chaque jour, relire les mêmes offres republiées, trier celles qui ne correspondent pas, puis écrire une lettre différente pour chacune. JobBrew automatise la veille et le tri, et aide à réfléchir avant d'écrire, sans jamais agir à la place de la personne qui cherche.

## Ce que fait JobBrew

1. **Veille.** Cinq passages par jour, du lundi au samedi : le site de France Travail, lu par un robot, et les alertes e-mail de LinkedIn, Free-Work ou Welcome to the Jungle, rangées sous un libellé Gmail. Une offre trouvée ailleurs se saisit à la main. Un ordinateur éteint deux jours ne fait perdre aucune offre : le passage suivant reprend depuis le dernier passage réussi.
2. **Tri.** Chaque offre est gardée en entier, jamais supprimée. Les doublons et les republications sont reconnus, des filtres rédhibitoires écartent sans IA ce qui ne convient pas (stack, contrat, lieu, salaire). Claude analyse le reste à partir du profil maître : un tableau exigence par exigence, avec le niveau demandé, le niveau du profil, la preuve et l'écart, puis un verdict (« Oui », « Peut-être », « Non ») et un score.
3. **Alerte.** Chaque nouvelle offre « Oui » est signalée dans les minutes qui suivent, par e-mail, Telegram ou ntfy, avec un résumé après chaque passage et les relances du matin.
4. **Rédaction.** À la demande, un dossier de réponse : ce que le recruteur cherche, les arguments prouvés par le profil, les points faibles, deux ou trois versions de lettre côte à côte, à choisir, modifier ou faire réécrire avec une consigne. Les termes interdits du profil bloquent la copie.
5. **Suivi.** Chaque candidature, de « À valider » à la réponse, en liste ou en tableau Kanban, avec son historique daté et l'export CSV des démarches pour France Travail.

![Tableau des écarts d'une offre, sur les données de démonstration](DOCS/src/images/offre-ecarts.png)

## Validation humaine

- **Aucun envoi** : aucune candidature, aucun message, aucun formulaire n'est envoyé par l'application. « Marquer envoyée » enregistre seulement la date d'un envoi fait par Emmanuel et calcule la relance.
- **Le profil maître fait foi** : Claude reçoit le profil sans nom ni coordonnées, et JobBrew vérifie chacune de ses réponses avant de l'afficher (preuves qui existent dans le profil, niveaux lus en base, écarts repris, longueur des lettres).
- **Sources autorisées uniquement** : le site de France Travail, lu par un robot qui se nomme, respecte robots.txt et espace ses requêtes (l'API officielle n'est plus proposée), les alertes e-mail et la saisie manuelle. Aucune lecture automatique des pages de LinkedIn, Welcome to the Jungle ou Free-Work.
- **Tout en local** : l'application tourne dans Docker sur l'ordinateur de son utilisateur.

![Versions de lettre d'un dossier de réponse, sur les données de démonstration](DOCS/src/images/readme-dossier.png)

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

n8n gère les échanges avec l'extérieur ; Laravel garde les données, applique les règles et appelle l'IA ; Filament est le poste de travail.

| n8n | Laravel |
| --- | --- |
| Se réveille toutes les 30 minutes et demande s'il faut passer | Décide des passages : horaires, rattrapage après un arrêt, jamais deux à la fois |
| Lit les pages du site de France Travail que Laravel lui désigne, une toutes les 3 secondes | Choisit les pages et les fiches à lire, conserve chaque réponse octet pour octet |
| Lit les e-mails du libellé « Offres » et pose « Offres/traité » | Lit les alertes (un analyseur par plateforme, Claude en repli), dédoublonne, filtre |
| Envoie les notifications sur les canaux choisis | Décide quand prévenir et rédige les messages |
| | Appelle Claude, vérifie ses réponses, tient le plafond d'appels et le budget |
| | Filament : offres, dossiers, candidatures, profil maître, passages, paramètres |

Détails : [architecture technique](DOCS/02-architecture-technique.pdf).

## Installation

Prérequis : Docker Desktop. Puis :

```sh
git clone https://github.com/vistamedia/JobBrew.git && cd JobBrew
make up      # crée .env, construit l'image, démarre tout
make user    # crée le compte de connexion
```

JobBrew répond sur http://127.0.0.1:8460, n8n sur http://127.0.0.1:8461, Mailpit sur http://127.0.0.1:8462.

Pour essayer avec des données fictives : `make seed-demo`. Pour charger un vrai profil : le déposer dans `storage/app/private/profile.json`, puis `make seed-profile`. Pas à pas, de Gmail aux notifications : [guide d'installation](DOCS/05-guide-installation.pdf).

**Analyse par IA.** Deux pilotes, au choix dans « Paramètres » : la CLI officielle Claude Code avec le jeton de votre propre abonnement (`claude setup-token`, dans `CLAUDE_CODE_OAUTH_TOKEN`), ou une clé d'API facturée à l'usage (`ANTHROPIC_API_KEY`). Si vous installez JobBrew pour vous-même, la clé d'API est le choix conseillé. `make artisan c="ai:check"` vérifie la connexion.

**Notifications.** Par e-mail (dans Mailpit tant que le serveur SMTP n'est pas réglé dans n8n), et sur le téléphone par Telegram ou ntfy ; « Paramètres » > « Envoyer un essai » vérifie les réglages.

![Tableau Kanban des candidatures, sur les données de démonstration](DOCS/src/images/candidatures-kanban.png)

## Documentation

| Document | Contenu |
| --- | --- |
| [01 — Spécification fonctionnelle](DOCS/01-specification-fonctionnelle.pdf) | Besoins, règles métier, écrans, parcours |
| [02 — Architecture technique](DOCS/02-architecture-technique.pdf) | Conteneurs, échanges, pilotes d'IA, sécurité, sauvegardes, intégration continue |
| [03 — Schéma de la base de données](DOCS/03-schema-base-de-donnees.pdf) | Généré depuis les migrations |
| [04 — README](DOCS/04-readme.pdf) | Ce document |
| [05 — Guide d'installation](DOCS/05-guide-installation.pdf) | D'une machine vide à la première connexion |
| [06 — Guide d'utilisation](DOCS/06-guide-utilisation.pdf) | Le travail quotidien, avec les captures de chaque écran |
| [07 — Journal des décisions](DOCS/07-journal-des-decisions.pdf) | Chaque décision, avec ses alternatives |

Les sources sont en Markdown dans `DOCS/src/` ; `make docs` régénère le schéma, les captures d'écran et les PDF.

## Tests et intégration continue

```sh
make test
```

Pest pour la logique, et le plugin navigateur de Pest, qui pilote Playwright, pour chaque écran et chaque parcours. Aucun appel réseau réel : les pages de France Travail sont des copies fictives, les webhooks de n8n et les envois de notifications sont simulés, Claude est remplacé par un faux client (la CLI et l'API sont simulées pour tester les deux pilotes). Les captures de la documentation sont prises par les mêmes tests, sur les données fictives de la démonstration.

À chaque push, GitHub Actions construit l'image Docker du projet et y lance Laravel Pint, le contrôle du schéma documenté et des PDF, puis tous les tests ([workflow](.github/workflows/ci.yml)).

## Technologies

PHP 8.5, Laravel 13, Filament 5, MySQL 8.4, Redis, n8n, Docker, Claude (CLI Claude Code et SDK PHP d'Anthropic), Pest, Playwright, GitHub Actions.

## Licence

JobBrew est un logiciel libre, distribué sous la licence publique générale GNU, version 3 (GPL-3.0-only) : vous pouvez l'utiliser, l'étudier, le modifier et le redistribuer, à condition de redistribuer vos versions sous la même licence, avec leur code source. Texte complet : [LICENSE](LICENSE).

## Contact

emmanuel.danan@gmail.com
