# Guide d'installation

Ce guide part d'un ordinateur vide et va jusqu'à une installation complète : JobBrew, n8n, Gmail, Claude et les notifications. Il est écrit pour macOS, le système de l'ordinateur d'Emmanuel ; sous Linux, seules l'installation de Docker et la section « Utilisateur sous Linux » diffèrent.

En bref : sections 1 à 4 pour démarrer et se connecter, section 5 pour le profil maître (ou la démonstration fictive), puis sections 11 à 15 pour brancher les sources, Claude et les notifications.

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
git clone https://github.com/vistamedia/JobBrew.git JobBrew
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
- prépare n8n : au tout premier démarrage, n8n démarre une fois à blanc (une minute de plus), puis ses identifiants internes et les workflows de `n8n/workflows/` sont importés ;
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

À l'import, chaque filtre rédhibitoire du profil qui n'a pas de mots-clés reçoit ceux de `database/data/exclusion-filter-defaults.json`. Ils se règlent ensuite dans « Critères et textes », onglet « Filtres et verdicts ».

**Pour essayer sans profil réel**, dans une base vide :

```sh
make seed-demo
```

Elle charge le profil fictif de Camille Laurent et ses trois CV, neuf offres d'entreprises fictives, trois e-mails d'alerte, deux recherches France Travail, quatre passages, quatre candidatures avec leur historique, un dossier de réponse et cinq notifications. Elle refuse une base qui contient déjà un profil ou des offres : la démonstration ne se mélange jamais aux vraies données. Pour revenir ensuite à une base vide : `docker compose down -v`, qui efface toutes les données (section 9).

## 6. Créer le compte n8n

À la première visite de http://127.0.0.1:8461, n8n demande de créer son compte propriétaire : adresse e-mail, nom et mot de passe. Ce compte est distinct du compte JobBrew.

Les workflows sont déjà là : « JobBrew — Passage » et « JobBrew — Notifications », publiés, et « JobBrew — Erreur de passage ». Les identifiants « API JobBrew (Laravel) » et « Secret des webhooks JobBrew » sont créés depuis `.env` ; « Gmail (JobBrew) » attend d'être complété (section 12) ; « SMTP (JobBrew) », pointé sur Mailpit, et « Telegram (JobBrew) », vide, se règlent à la section 15.

Un workflow modifié dans l'éditeur de n8n est remplacé par celui du dépôt quand le fichier du dépôt change. Pour garder une modification, télécharger le workflow depuis l'éditeur (menu « … » > « Download ») et remplacer le fichier de `n8n/workflows/`.

`N8N_ENCRYPTION_KEY`, dans `.env`, chiffre les identifiants que n8n conserve. Sans elle, une sauvegarde de n8n est inutilisable : la garder avec les sauvegardes.

## 7. Commandes utiles

| Commande | Effet |
| --- | --- |
| `make` | Liste les commandes |
| `make up` | Démarre tout (et reconstruit l'image si besoin) |
| `make down` | Arrête tout ; les données restent dans les volumes Docker |
| `make restart` | Redémarre tout, par exemple après une modification de `.env` |
| `make build` | Reconstruit l'image de l'application |
| `make logs` | Affiche les journaux ; un seul service : `make logs s=queue` |
| `make ps` | État des services |
| `make smoke` | Vérifie que JobBrew, n8n, Mailpit et la CLI Claude Code répondent |
| `make test` | Lance tous les tests ; un seul fichier ou un seul test : `make test f=LoginTest` |
| `make docs` | Régénère le schéma, les captures et les 7 PDF de `DOCS/` |
| `make artisan c="…"` | Lance une commande artisan, par exemple `make artisan c="ai:check"` |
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

## 11. France Travail

Rien à installer. L'API « Offres d'emploi » de francetravail.io n'est plus proposée depuis l'automne 2026 : un robot lit le site public de France Travail à chaque passage (décision 0045). Aucun compte ni identifiant n'est nécessaire.

Les recherches se règlent dans JobBrew, « Réglages > Recherches France Travail » : lieu (code INSEE d'une commune et rayon, ou département suivi de D), domaine, contrats, mots-clés. Deux recherches sont créées à l'installation : Paris et 10 km, Bouches-du-Rhône, en CDI et CDD.

Si France Travail rouvre l'API, l'application sait déjà lire ses réponses ; il faudra ajouter la branche correspondante au workflow et l'identifiant OAuth de l'application francetravail.io.

## 12. Gmail et alertes

**Dans Gmail**

- Créer les libellés « Offres » et « Offres/traité ».
- Créer le filtre qui garde les alertes hors du spam, les laisse dans la boîte de réception et leur applique le libellé « Offres » :

```text
from:(jobalerts-noreply@linkedin.com OR free-work.com) -from:(profile@free-work.com OR account@free-work.com)
```

**Dans Google Cloud** (https://console.cloud.google.com, une fois)

1. Créer un projet, par exemple « JobBrew ».
2. « API et services » > « Bibliothèque » : activer l'**API Gmail**.
3. « Google Auth Platform » (écran de consentement OAuth) : type d'utilisateur **Externe**, nom de l'application « JobBrew », votre adresse e-mail ; dans « Accès aux données », ajouter la seule portée `https://www.googleapis.com/auth/gmail.modify`.
4. « Branding » : Google demande une page d'accueil, des règles de confidentialité et un domaine autorisé avant de publier. Pour ce dépôt : `https://github.com/vistamedia/JobBrew`, `https://github.com/vistamedia/JobBrew/blob/main/PRIVACY.md` et `github.com`. Ne renommez pas `README.md` ni `PRIVACY.md`, et gardez le dépôt public (décision 0051). Si vous installez votre propre copie, indiquez votre dépôt et vos propres règles.
5. « Audience » : **publier l'application** (« En production »), sans demander de validation. En mode « Test », Google coupe l'autorisation au bout de 7 jours.
6. « Clients » : créer un **ID client OAuth** de type « Application Web », avec l'URI de redirection autorisée `http://127.0.0.1:8461/rest/oauth2-credential/callback` (dans « URI de redirection autorisés », pas dans « Origines JavaScript »). Google n'affiche le code secret qu'à la création : télécharger le fichier JSON (`client_secret_….json`) et le garder hors du dossier du projet. Le `.gitignore` l'exclut par sécurité.

**Dans n8n** (http://127.0.0.1:8461)

1. Ouvrir la liste des identifiants (« Credentials ») et choisir **Gmail (JobBrew)**.
2. Coller l'ID client et le code secret du client. Laisser « Custom Scopes » coché avec la seule portée `gmail.modify`.
3. Cliquer **Sign in with Google**, choisir le compte Gmail des alertes. Google signale une « application non validée » : c'est la vôtre ; continuer (« Paramètres avancés » > « Accéder à JobBrew »), puis accepter.
4. Enregistrer.

La portée `gmail.modify` est la plus petite qui permette de poser un libellé (décision 0051). Le workflow ne fait que lire les e-mails de « Offres » et poser « Offres/traité » : il n'envoie, ne supprime ni ne déplace rien.

## 13. Vérifier un premier passage

Dans JobBrew, « Veille > Passages » : cliquer **Lancer un passage**. Le journal se met à jour toutes les 10 secondes ; un passage complet prend quelques minutes (le robot attend 3 secondes entre deux pages du site).

- **Réussi** : France Travail et Gmail ont été lus.
- **Partiel** : une source a échoué ; la fiche du passage donne l'erreur. Sans compte Google connecté, chaque passage est partiel, avec l'erreur « Libellés Gmail illisibles ».
- **Passage non lancé** : le message dit pourquoi (n8n arrêté, workflow inactif, secret refusé).

Au démarrage de l'ordinateur, si le dernier passage réussi a plus de 2 heures, un passage de rattrapage part tout seul.

## 14. Claude : jeton de l'abonnement ou clé d'API

JobBrew analyse les offres avec Claude, par l'un de deux pilotes, choisi dans « Paramètres » (décision 0053). Tant qu'aucun n'est configuré, les offres complètes restent « À analyser » et la liste des offres le signale.

**Pilote « Claude Code (abonnement) »**, celui d'Emmanuel, avec un abonnement Claude Pro, Max ou Ultra :

1. Sur l'ordinateur, dans un terminal où la CLI Claude Code est installée, lancer `claude setup-token`. Le navigateur s'ouvre sur la page de connexion d'Anthropic ; après accord, le terminal affiche un jeton valable un an. JobBrew ne voit jamais le mot de passe claude.ai.
2. Copier ce jeton dans `.env` : `CLAUDE_CODE_OAUTH_TOKEN=…`.
3. Lancer `make restart`, puis `make artisan c="ai:check"` : la commande envoie une courte requête, sans donnée personnelle, et affiche la réponse de Claude, le modèle, les jetons et la durée.
4. Dans les réglages de confidentialité de claude.ai, désactiver « Aidez à améliorer Claude ». Les conditions grand public d'Anthropic (section 4) permettent d'utiliser les contenus pour entraîner les modèles « unless you opt out of training through your account settings » ; or la page `PRIVACY.md` du projet, vers laquelle pointe l'écran de consentement Google, dit que les données envoyées à Claude ne servent pas à l'entraînement. Cette phrase n'est vraie, avec ce pilote, que si l'option est désactivée.

Les appels comptent dans les limites de l'abonnement, partagées avec l'usage habituel de Claude : un plafond, 40 appels par jour par défaut, les protège (« Paramètres »). Si Claude répond que la limite de l'abonnement est atteinte, JobBrew attend 30 minutes avant un nouvel essai. Un jeton expiré ou révoqué donne l'erreur « Le jeton de l'abonnement Claude est absent, expiré ou révoqué » : refaire les étapes 1 à 3.

**Pilote « API Anthropic »**, conseillé à toute autre personne qui installe JobBrew :

1. Créer une clé dans la console Claude (platform.claude.com), puis la copier dans `.env` : `ANTHROPIC_API_KEY=…`. Les offres Max, Ultra et Team donnent des crédits d'API chaque mois (page des tarifs d'Anthropic).
2. Lancer `make restart`, choisir « API Anthropic » dans « Paramètres », fixer le budget mensuel (20 € par défaut), puis `make artisan c="ai:check"`.

Avec l'API, les conditions commerciales d'Anthropic (section B) l'excluent : « Anthropic may not train models on Customer Content from Services ». Le coût de chaque appel est estimé au prix public du modèle, converti en euros au taux de `AI_USD_TO_EUR` (0,93 par défaut, à ajuster dans `.env`).

Les deux variables peuvent coexister : JobBrew n'utilise que celle du pilote choisi, et retire la clé d'API de l'environnement de la CLI, qui la préférerait sinon au jeton de l'abonnement.

Dès qu'un pilote est configuré, les offres « À analyser » sont reprises dans le quart d'heure (`ai:process-pending`), y compris celles reçues avant.

## 15. Notifications : e-mail, Telegram ou ntfy

JobBrew prévient Emmanuel de chaque nouvelle offre « Oui », envoie un résumé après les passages qui apportent du nouveau, les relances du jour et l'arrêt des analyses quand une limite de l'IA est atteinte (décisions 0061 à 0063). L'e-mail est le canal par défaut ; Telegram et ntfy ajoutent une notification sur le téléphone.

Les canaux se choisissent dans « Réglages > Paramètres », section « Notifications ». Le bouton **Envoyer un essai** enregistre les réglages et envoie aussitôt un message sur chaque canal coché, puis affiche le résultat de chacun. Les secrets (mot de passe SMTP, jeton du robot Telegram) restent dans les identifiants chiffrés de n8n (`http://127.0.0.1:8461`, menu « Credentials ») ; les adresses, dans « Paramètres ».

**E-mail**

À l'installation, l'identifiant « SMTP (JobBrew) » de n8n pointe sur Mailpit : les e-mails arrivent sur `http://127.0.0.1:8462`, sans quitter l'ordinateur. Pour les recevoir dans sa boîte :

1. Dans n8n, ouvrir l'identifiant **SMTP (JobBrew)** et y mettre le serveur d'envoi (SMTP) de son fournisseur de messagerie, d'un hébergeur ou d'un service d'envoi : hôte, port, utilisateur, mot de passe ; « SSL/TLS » coché pour le port 465, décoché pour le port 587 (STARTTLS). Enregistrer.
2. Dans « Paramètres », vérifier l'« Adresse e-mail » (vide : celle du compte JobBrew). Les e-mails partent de cette même adresse : la plupart des serveurs exigent qu'elle soit celle du compte SMTP.
3. Cliquer **Envoyer un essai**.

Le serveur SMTP de Gmail est déconseillé : il demande un « mot de passe d'application », qui ouvre tout le compte, alors que l'accès de JobBrew à Gmail est limité à la lecture et au libellé des e-mails de « Offres » (section 12).

**ntfy**, le plus simple sur le téléphone, sans compte :

1. Installer l'application ntfy (Android ou iOS) et s'abonner (« Subscribe to topic ») au sujet affiché dans « Paramètres » (`jobbrew-` suivi de 20 caractères), sur le serveur `https://ntfy.sh`.
2. Dans « Paramètres », cocher « ntfy », enregistrer, puis **Envoyer un essai**.

Le sujet, tiré au hasard à l'installation, sert de mot de passe : qui le connaît peut lire les notifications. Ne pas le publier ; le changer au besoin (lettres, chiffres, tirets et soulignés), puis s'abonner au nouveau. Le serveur public ntfy.sh garde les messages quelques heures pour les téléphones éteints. Un serveur ntfy à soi se règle dans « Serveur ntfy », sans contrôle d'accès en V1.

**Telegram**

1. Dans Telegram, écrire à `@BotFather`, envoyer `/newbot` et choisir un nom : BotFather donne le jeton du robot (`123456789:AA…`).
2. Dans n8n, ouvrir l'identifiant **Telegram (JobBrew)**, coller le jeton dans « Access Token », enregistrer.
3. Envoyer un premier message à son robot (un robot ne peut pas écrire le premier), puis ouvrir dans le navigateur `https://api.telegram.org/bot<jeton>/getUpdates` : le numéro de la conversation est la valeur de `"chat":{"id":…}`.
4. Dans « Paramètres », cocher « Telegram », coller ce numéro dans « Conversation Telegram (chat id) », enregistrer, puis **Envoyer un essai**.

**Plage silencieuse**

De 21 h à 7 h par défaut, réglable dans « Paramètres » : ce qui arrive pendant la plage part au premier passage qui la suit. Même heure de début et de fin : aucune plage.

**En cas de problème**

« Veille > Notifications » garde chaque notification, son texte et la réponse de chaque canal. Un canal en échec (serveur SMTP mal réglé, chat id faux, sujet ntfy refusé) se relance par **Renvoyer**, sans renvoyer sur les canaux qui ont réussi. Si n8n est arrêté, JobBrew réessaie toutes les 5 minutes pendant 24 heures. Le message « le workflow « JobBrew — Notifications » n'est pas actif » se corrige par `make up`, qui importe et publie les workflows.

## 16. Intégration continue

Rien à installer ni à régler. À chaque push sur GitHub, le workflow `.github/workflows/ci.yml` construit l'image Docker du projet, démarre `app`, `db` et `redis`, puis lance Laravel Pint, le contrôle du schéma documenté et des PDF, et tous les tests (décision 0073). Il ne demande aucun secret et ne démarre ni n8n ni le planificateur : il ne joint ni France Travail, ni Gmail, ni Claude. Le résultat s'affiche dans l'onglet « Actions » du dépôt et dans le badge du README ; une copie du dépôt (fork) a la même intégration continue, sans réglage.

Avant de pousser, les mêmes contrôles se lancent en local :

```sh
make test
docker compose exec -T app ./vendor/bin/pint --test
docker compose exec -T app php artisan docs:schema --check
docker compose exec -T app node scripts/build-docs.mjs --check
```

Si le schéma ou un PDF n'est plus à jour, lancer `make docs`, qui régénère le schéma, les captures et les PDF, puis les ajouter au commit. Une colonne sans description demande un `->comment()` dans sa migration.
