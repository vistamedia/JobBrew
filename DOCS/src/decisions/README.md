# Journal des décisions

Une décision par fichier, numérotée. Chaque entrée donne le contexte, les options étudiées (dont au moins une alternative), la décision, ses conséquences et son statut. Le PDF `DOCS/07-journal-des-decisions.pdf` les rassemble derrière ce tableau.

Statuts : **proposée** (Claude Code a décidé seul, à relire), **validée** (par Emmanuel ou par le cahier des charges), **remplacée par la décision n°…**.

| N° | Titre | Retenu | Alternative principale | Statut | Étape |
| --- | --- | --- | --- | --- | --- |
| [0001](0001-n8n-pour-les-echanges-laravel-pour-la-logique.md) | n8n pour les échanges, Laravel pour la logique | n8n : horaires, collecte, notifications ; Laravel : données, règles, IA | Tout dans Laravel ; tout dans n8n | validée (cahier des charges) | 1 |
| [0002](0002-aucune-lecture-automatique-des-sites.md) | Aucune lecture automatique des sites d'offres | API France Travail, alertes Gmail, saisie manuelle ; site de France Travail par son robot depuis la décision 0045 | Lire les pages des offres ; agrégateur tiers | validée (cahier des charges), assouplie par 0045 | 1 |
| [0003](0003-abonnement-claude-par-la-cli-officielle.md) | Abonnement Claude par la CLI officielle | `claude -p` avec jeton `setup-token`, API en second pilote | Clé d'API seule ; jeton de l'abonnement depuis PHP (interdit) | validée (cahier des charges) | 1 |
| [0004](0004-pest-et-son-plugin-navigateur.md) | Pest et son plugin navigateur | Tests navigateur écrits en PHP | Playwright en TypeScript ; Laravel Dusk | validée (cahier des charges) | 1 |
| [0005](0005-structure-du-depot.md) | Structure du dépôt | Laravel à la racine, `docker/`, `n8n/`, `DOCS/` à côté | Laravel dans `src/` | proposée | 1 |
| [0006](0006-image-docker-unique-debian.md) | Une seule image Docker, basée sur Debian | Image commune avec Node, Playwright, CLI Claude, non-root | Alpine ; images dev et prod séparées | proposée | 1 |
| [0007](0007-version-de-php.md) | Version de PHP | PHP 8.5.13 (le repli sur 8.4 n'a pas servi) | PHP 8.4 ; PHP 8.3 | proposée | 1 |
| [0008](0008-installation-de-la-cli-claude-code.md) | Installation de la CLI Claude Code | Installeur officiel, version fixée, sans mise à jour automatique | Paquet npm ; dernière version à chaque build | proposée | 1 |
| [0009](0009-versions-des-images-de-services.md) | Versions fixées des images de services | MySQL 8.4 LTS, Redis 8, n8n et Mailpit en version exacte | Étiquettes `latest` ; MySQL 8.0 | proposée | 1 |
| [0010](0010-un-seul-env-et-profil-dev-pour-mailpit.md) | Un seul `.env`, Mailpit dans le profil `dev` | `.env` commun à Compose et Laravel, `COMPOSE_PROFILES=dev` | `docker-compose.override.yml` ; deux fichiers d'environnement | proposée | 1 |
| [0011](0011-amorcage-automatique-au-demarrage.md) | Préparation automatique au démarrage | `app` installe, migre et publie ; les autres attendent | `make install` séparé | proposée | 1 |
| [0012](0012-base-mysql-dediee-aux-tests.md) | Base MySQL dédiée aux tests | Base `jobbrew_test` | SQLite en mémoire | proposée | 1 |
| [0013](0013-filament-a-la-racine.md) | Filament à la racine de l'adresse | `http://127.0.0.1:8460/` | `/admin` | proposée | 1 |
| [0014](0014-compte-filament-unique.md) | Compte Filament unique | Créé ou réinitialisé par `make user` | Identifiants dans `.env` ; inscription ouverte | proposée | 1 |
| [0015](0015-fabrication-des-pdf.md) | Fabrication des PDF | Script Node, Markdown vers HTML, PDF par Chromium, Mermaid local | Pandoc et LaTeX ; Browsershot | proposée | 1 |
| [0016](0016-schema-genere-depuis-la-base.md) | Document 03 généré depuis la base de test | `docs:schema` et commentaires MySQL des migrations | Descriptions dans un YAML à part ; paquet Graphviz | proposée | 1 |
| [0017](0017-captures-prises-par-les-tests.md) | Captures prises par les tests Pest | Groupe de tests `docs` sur la base de test | Script contre l'application qui tourne | proposée | 1 |
| [0018](0018-sauvegardes-par-commande-artisan.md) | Sauvegardes par une commande artisan | `app:backup` lancé la nuit et par `make backup` | Script shell et launchd | proposée | 1 |
| [0019](0019-ports-sur-l-ordinateur.md) | Ports sur l'ordinateur | 8460 Filament, 8461 n8n, 8462 Mailpit | Garder 8080 et 5678, déplacer les autres projets | validée par Emmanuel | 1 |
| [0020](0020-prenom-et-criteres-publiables.md) | Prénom et critères de recherche publiables | Publiables ; profil, CV, offres, termes interdits, secrets restent privés | Documents anonymisés | validée par Emmanuel | 1 |
| [0021](0021-emplacement-du-profil-et-des-cv.md) | Emplacement du profil maître réel et des CV | Déplacés vers `storage/app/private/` au début de l'étape 2 | Laisser dans `DOCS/private/` | validée par Emmanuel | 1 (action à l'étape 2) |
| [0022](0022-squelette-laravel-allege.md) | Squelette Laravel allégé | Sans `AGENTS.md`, Vite ni page d'accueil ; licence `proprietary` en attendant ton choix | Garder le squelette ; installer Laravel Boost | proposée | 1 |
| [0023](0023-redis-pour-files-et-cache.md) | Redis pour les files et le cache | Redis avec journal sur disque ; tables `cache`, `jobs`, `password_reset_tokens` retirées | Migrations par défaut ; Redis sans persistance | proposée | 1 |
| [0024](0024-traductions-francaises.md) | Traductions françaises de Laravel | Laravel Lang en développement, fichiers publiés dans `lang/fr` | `laravel-lang/common` ; traduire à la main | proposée | 1 |
| [0025](0025-reglages-de-n8n.md) | Réglages de n8n | Télémétrie coupée, cookie adapté au HTTP local, clé de chiffrement dans `.env` | Réglages par défaut ; proxy HTTPS local | proposée | 1 |
| [0026](0026-organisation-des-tests.md) | Organisation des tests | Suites `Unit`, `Feature`, `Integration`, `Browser` ; groupe `docs` à part | Une seule suite | proposée | 1 |
| [0027](0027-profil-importe-une-fois.md) | Profil importé une fois, puis modifié dans Filament | Second import refusé | Réimport qui remplace ; fusion | proposée | 2 |
| [0028](0028-correspondance-du-profil-avec-les-tables.md) | Correspondance du fichier du profil avec les tables | Tout garder : chaque réglage en ligne JSON, colonnes `key`, `title`, `audience` pour les CV | Seulement les champs du cahier ; un seul objet JSON | proposée | 2 |
| [0029](0029-historique-du-profil.md) | Historique du profil maître | Table `profile_revisions`, comparaison et restauration | `spatie/laravel-activitylog` ; lignes versionnées | proposée | 2 |
| [0030](0030-donnees-de-demonstration.md) | Données de démonstration | Fichiers fictifs versionnés, même import, base vide exigée | Faker ; base séparée | proposée | 2 |
| [0031](0031-enums.md) | Enums : valeurs en anglais, libellés en français | Onze enums, sept statuts du cahier | Valeurs en français | proposée | 2 |
| [0032](0032-modele-de-donnees-complet.md) | Modèle de données complet dès l'étape 2 | Toutes les tables, sources insérées par la migration | Chaque table à son étape | proposée | 2 |
| [0033](0033-reponse-brute-en-texte.md) | Réponse brute de France Travail stockée en texte | `longText`, octet pour octet | Colonne JSON (réordonne les clés) | proposée | 2 |
| [0034](0034-formulaire-criteres-et-textes.md) | Formulaire « Critères et textes » | Six onglets, fusion sans perte ni ajout | Éditeur JSON ; une ressource par réglage | proposée | 2 |
| [0035](0035-mode-strict-eloquent.md) | Mode strict d'Eloquent hors production | `Model::shouldBeStrict()` | Comportement par défaut | proposée | 2 |
| [0036](0036-e-mails-d-alerte-anonymises-pour-les-tests.md) | E-mails d'alerte réels privés, copies anonymisées versionnées | Copies où toutes les données d'offre et l'identité sont fictives | Ne remplacer que l'adresse et les liens ; ne rien versionner | validée par Emmanuel | 3 |
| [0037](0037-offres-france-travail-octet-pour-octet.md) | Offres France Travail gardées octet pour octet | Réponse transmise en texte, découpée sans décodage, table `offer_payloads` | Corps brut de la requête ; découpage par n8n | proposée | 3 |
| [0038](0038-parametres-des-filtres-dans-le-profil.md) | Paramètres des filtres rédhibitoires dans le profil | Mots-clés et exceptions à côté de chaque règle, lus dans l'intitulé | Table `settings` ; valeurs par défaut non copiées | proposée | 3 |
| [0039](0039-filtre-de-lieu-par-les-communes.md) | Filtre de lieu par une table des communes | Communes de France versionnées, distance à vol d'oiseau | Listes de villes par zone ; géocodage en ligne | proposée | 3 |
| [0040](0040-dedoublonnage-et-republications.md) | Dédoublonnage, republications et seuils | Dice sur paires de mots, empreinte avec code INSEE, seuils dans `settings` | Sac de mots ; sous-séquence commune | proposée | 3 |
| [0041](0041-forme-de-l-api-d-ingestion.md) | Forme de l'API d'ingestion | Une réponse ou un e-mail par requête ; passages à l'étape 4 | Lots d'e-mails ; Sanctum | proposée | 3 |
| [0042](0042-lecture-des-alertes.md) | Lecture des e-mails d'alerte | Partie texte ; newsletter sans offre ; plateforme inconnue pour l'IA | Partie HTML ; offres des newsletters | proposée | 3 |
| [0043](0043-ecrans-de-l-ingestion.md) | Écrans livrés avec l'ingestion | Offres, fiche, saisie, collage, e-mails, paramètres ; e-mails jamais rendus en HTML | Attendre les étapes suivantes | proposée | 3 |
| [0044](0044-identite-visuelle.md) | Intégration de l'identité visuelle | Fichiers placés selon le guide d'Emmanuel, logo dans Filament, le README et les PDF ; ambre gardé | Couleur principale bleue | proposée | 3 |
| [0045](0045-robot-du-site-france-travail.md) | Lecture du site de France Travail par un robot transparent | Pages de résultats sans mots-clés et fiches JSON, robot nommé, robots.txt respecté, 3 s entre requêtes | Robot qui imite un humain ; alertes e-mail de France Travail | validée par Emmanuel (principe), modalités proposées | 4 |
| [0046](0046-horaires-et-decision-de-passer.md) | Horaires et décision de passer | Un essai par horaire, verrou, passage bloqué fermé après 60 min, recherche depuis le dernier passage réussi | Retenter toutes les 30 min ; horaires dans n8n | proposée | 4 |
| [0047](0047-bilan-et-compteurs-des-passages.md) | Bilan et compteurs des passages | Compteurs calculés par Laravel depuis ce qui a été reçu ; statut déduit des erreurs ; `runs/abort` | Compteurs envoyés par n8n ; incréments par les tâches | proposée | 4 |
| [0048](0048-lancement-manuel-et-rattrapage.md) | Lancement manuel et rattrapage | Webhook qui répond la décision ; rattrapage en tâche de fond au démarrage du scheduler | Laravel crée le passage avant l'appel ; rattrapage seulement si un horaire est manqué | proposée | 4 |
| [0049](0049-offres-d-alerte-completees-par-le-robot.md) | Offres d'alerte complétées par le robot | Empreinte des offres listées comparée aux offres d'alerte | Recherche par mots-clés (fermée) ; rapprochement par intitulé et ville | proposée | 4 |
| [0050](0050-workflows-n8n-import-et-identifiants.md) | Workflows n8n : structure, import, identifiants | Script de démarrage : identifiants internes depuis `.env`, Gmail vide, import et publication par la CLI | API publique de n8n ; import à la main ; `$env` | proposée | 4 |
| [0051](0051-acces-gmail.md) | Accès à Gmail | Nœud Gmail, seule portée `gmail.modify`, application OAuth en production | Portées par défaut ; `gmail.readonly` | proposée | 4 |
| [0052](0052-ecrans-des-passages.md) | Écrans des passages et des recherches | « Passages » dans « Veille », bouton au tableau de bord, « Recherches France Travail » dans « Réglages » | « Passages » dans « Réglages » ; recherches par migration | proposée | 4 |
