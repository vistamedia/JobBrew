# Guide d'installation

Ce guide part d'un ordinateur vide et va jusqu'à la première connexion. Il est écrit pour macOS, le système de l'ordinateur d'Emmanuel ; sous Linux, seules l'installation de Docker et la section « Utilisateur » diffèrent.

Les sections marquées « étape N » seront complétées à l'étape indiquée.

## 1. Installer Docker Desktop

1. Télécharger Docker Desktop depuis le site de Docker et l'installer.
2. Ouvrir Docker Desktop, puis **Settings > General** : cocher **Start Docker Desktop when you sign in to your computer**.
3. Vérifier dans un terminal :

```sh
docker compose version
```

Avec le démarrage automatique, JobBrew tourne dès que l'ordinateur est allumé et la session ouverte : chaque service redémarre seul.

## 2. Récupérer le projet

```sh
git clone <adresse du dépôt> JobBrew
cd JobBrew
```

Rien d'autre n'est nécessaire sur l'ordinateur : PHP, Composer, Node.js et Chromium sont dans l'image Docker.

## 3. Démarrer

```sh
make up
```

Au premier lancement, cette commande :

- crée `.env` à partir de `.env.example`, avec des secrets aléatoires ;
- construit l'image de l'application (de l'ordre de 5 à 10 minutes la première fois) ;
- installe les dépendances, crée les bases, applique les migrations ;
- démarre les huit services et attend qu'ils soient prêts.

Elle affiche ensuite les adresses :

| Service | Adresse |
| --- | --- |
| JobBrew (Filament) | http://127.0.0.1:8460 |
| n8n | http://127.0.0.1:8461 |
| Mailpit | http://127.0.0.1:8462 |

Pour vérifier que tout répond :

```sh
make smoke
```

## 4. Créer le compte JobBrew

```sh
make user
```

La commande demande le nom affiché, l'adresse e-mail de connexion et un mot de passe d'au moins 12 caractères, avec majuscules, minuscules et chiffres. Le mot de passe ne s'écrit nulle part ailleurs qu'en base, sous forme chiffrée. La même commande sert à changer l'adresse ou le mot de passe plus tard.

Se connecter ensuite sur http://127.0.0.1:8460.

## 5. Charger le profil maître

Le profil maître et les CV ne sont jamais versionnés. Ils se rangent dans `storage/app/private/` :

| Fichier | Contenu |
| --- | --- |
| `storage/app/private/profile.json` | Profil maître au format JSON (version de schéma 1) |
| `storage/app/private/cv/` | PDF des versions du CV, aux chemins indiqués dans le profil |

Puis :

```sh
make seed-profile
```

La commande affiche le nombre de compétences, d'expériences, de réglages et de versions du CV importés, et signale un CV introuvable. Elle ne s'exécute qu'une fois : ensuite, le profil se modifie dans JobBrew (menu « Profil maître »), qui garde chaque version précédente.

À l'import, chaque filtre rédhibitoire du profil qui n'a pas de mots-clés reçoit ceux de `database/data/exclusion-filter-defaults.json`. Ils se règlent ensuite dans « Critères et textes », onglet « Filtres et verdicts ». Un profil déjà importé avant l'étape 3 les reçoit au démarrage suivant, par une migration.

**Pour essayer sans profil réel**, dans une base vide :

```sh
make seed-demo
```

Elle charge le profil fictif de Camille Laurent, huit offres d'entreprises fictives, trois e-mails d'alerte fictifs et deux candidatures. Elle refuse une base qui contient déjà un profil ou des offres : la démonstration ne se mélange jamais aux vraies données.

## 6. Créer le compte n8n

À la première visite de http://127.0.0.1:8461, n8n demande de créer son compte propriétaire : adresse e-mail, nom et mot de passe. Ce compte est distinct du compte JobBrew.

`N8N_ENCRYPTION_KEY`, dans `.env`, chiffre les identifiants que n8n conserve. Sans elle, une sauvegarde de n8n est inutilisable : la garder avec les sauvegardes.

## 7. Commandes utiles

| Commande | Effet |
| --- | --- |
| `make` | Liste les commandes |
| `make up` | Démarre tout (et reconstruit l'image si besoin) |
| `make down` | Arrête tout ; les données restent dans les volumes Docker |
| `make restart` | Redémarre tout, par exemple après une modification de `.env` |
| `make logs` | Affiche les journaux ; un seul service : `make logs s=queue` |
| `make ps` | État des services |
| `make test` | Lance tous les tests |
| `make docs` | Régénère le schéma, les captures et les 7 PDF de `DOCS/` |
| `make backup` | Sauvegarde MySQL et n8n dans `backups/` |
| `make user` | Crée le compte JobBrew, ou change son adresse et son mot de passe |
| `make seed-profile` | Charge le profil maître réel, une seule fois |
| `make seed-demo` | Charge la démonstration fictive, dans une base vide |
| `make shell` | Ouvre un terminal dans le conteneur de l'application |

## 8. Sauvegardes et restauration

Une sauvegarde est faite chaque nuit à 3 h, ou dans l'heure qui suit le démarrage si l'ordinateur était éteint ; `make backup` en fait une à la demande. Chacune est un dossier daté de `backups/`, et les 14 plus récentes sont gardées.

Pour restaurer la base de l'application depuis une sauvegarde, services démarrés :

```sh
gunzip -c backups/<dossier>/mysql.sql.gz \
  | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" jobbrew'
```

Pour restaurer n8n, arrêter n8n (`docker compose stop n8n`), remettre `n8n-database.sqlite` sous le nom `database.sqlite` et le contenu de `n8n-files.tar.gz` dans le volume `jobbrew_n8n_data`, puis relancer avec `make up`. `N8N_ENCRYPTION_KEY` doit être la même qu'au moment de la sauvegarde.

## 9. En cas de problème

- **Un port est déjà pris** (« port is already allocated ») : choisir d'autres ports dans `.env` (`WEB_PORT`, `N8N_PORT`, `MAILPIT_PORT`), puis `make up`.
- **Un service ne démarre pas** : `make ps` pour voir lequel, puis `make logs s=<service>`.
- **Repartir de zéro** : `docker compose down -v` supprime aussi les volumes, donc **toutes les données** (offres, candidatures, n8n). Faire une sauvegarde avant.

## 10. Utilisateur sous Linux

Les processus de l'application tournent avec l'UID 1000, le même que l'utilisateur de n8n, ce qui permet de sauvegarder son volume. Si l'utilisateur de l'ordinateur a un autre UID, renseigner `APP_UID` et `APP_GID` dans `.env`, puis `make build`. Sous macOS, rien à faire.

## 11. Identifiants France Travail (étape 4)

Compte sur francetravail.io, application abonnée à l'API « Offres d'emploi » : son `client_id` et son `client_secret` seront saisis comme identifiants dans n8n.

## 12. Gmail et alertes (étape 4)

- Autoriser n8n à lire Gmail (OAuth Google), avec un accès limité à la lecture et aux libellés.
- Filtre Gmail, qui garde les alertes hors du spam, les laisse dans la boîte de réception et leur applique le libellé « Offres » :

```text
from:(jobalerts-noreply@linkedin.com OR free-work.com) -from:(profile@free-work.com OR account@free-work.com)
```

- Créer les libellés « Offres » et « Offres/traité ».

## 13. Jeton Claude (étape 5)

Avec un abonnement Claude Pro ou Max, lancer `claude setup-token` sur l'ordinateur, puis copier le jeton affiché dans `.env` (`CLAUDE_CODE_OAUTH_TOKEN`) et lancer `make restart`. Pour toute autre personne qui installe JobBrew, le pilote `anthropic_api`, avec une clé d'API dans `ANTHROPIC_API_KEY`, est conseillé.
