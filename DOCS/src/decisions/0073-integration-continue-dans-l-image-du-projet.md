# 0073 — Intégration continue dans l'image Docker du projet

- **Date** : 2026-12-11
- **Étape** : 8 — Vitrine
- **Statut** : proposée

## Contexte

Le cahier demande une « intégration continue GitHub Actions à chaque push : tests Pest, tests Playwright, Laravel Pint, contrôle du schéma de base documenté », et précise que « les tests tournent dans Docker, navigateurs Playwright installés dans l'image de développement, et dans GitHub Actions à chaque push ». Les tests demandent MySQL (base `jobbrew_test`, décision 0012) et le Chromium de Playwright. Il ne dit pas comment monter cet environnement dans GitHub Actions.

Un point impose une précaution : démarrer toute la pile (`make up`) en CI lancerait n8n et le planificateur. Le rattrapage au démarrage (décision 0048) et le déclencheur de n8n toutes les 30 minutes feraient alors partir un vrai passage depuis les serveurs de GitHub : robot sur le site de France Travail, appel à Gmail, à chaque push.

## Options étudiées

### A. L'image Docker du projet, avec `db`, `redis` et `app` seulement (retenue)

- La CI construit `docker/app/Dockerfile` avec `docker/build-push-action`, cache GitHub Actions compris, sous le nom `jobbrew-app:local` qu'attend `docker-compose.yml`. Puis `docker compose up -d --no-build --wait app` démarre `app` et ses dépendances `db` et `redis` : le conteneur installe les dépendances et migre comme au premier `make up` (décision 0011), MySQL crée `jobbrew_test`.
- `.env` est créé par `docker/bin/init-env.sh`, avec des secrets aléatoires. Aucun secret GitHub : `phpunit.xml` vide déjà le jeton Claude, la clé d'API et le secret des webhooks.
- Le dépôt est rendu inscriptible par tous (`chmod -R a+rwX .`) : l'image tourne sous l'UID 1000, l'utilisateur de GitHub en a un autre.
- Cinq contrôles, chacun lancé même si un précédent a échoué : `pint --test`, `docs:schema --check`, `build-docs.mjs --check` (décision 0074), Pest (`Unit`, `Feature`, `Integration`), Pest navigateur (`Browser`). Les captures des tests navigateur en échec sont gardées comme artefact ; les journaux des conteneurs s'affichent.
- Déclencheurs : chaque push, sur toutes les branches, et le lancement à la main ; une exécution plus ancienne sur la même branche est annulée. Droits du jeton : lecture seule.
- Actions désignées par leur version majeure (`actions/checkout@v7`, `docker/build-push-action@v7`…).
- Un test (`tests/Unit/ContinuousIntegrationTest.php`) vérifie que le workflow garde ces contrôles, ne démarre que `app` et n'utilise aucun secret.

- Avantages : exactement l'environnement d'Emmanuel (PHP 8.5, extensions, fuseau, Chromium, polices) ; l'image et le premier démarrage sont vérifiés à chaque push, ce que demande le critère de l'étape 1 (« depuis un clone vide ») ; rien ne sort vers France Travail, Gmail, Claude ou n8n.
- Inconvénients : la première construction de l'image prend plusieurs minutes (extensions PHP, Chromium, CLI Claude Code) ; le cache la réduit ensuite à quelques secondes tant que le `Dockerfile` ne change pas. La pile complète, n8n compris, n'est pas démarrée en CI : elle reste vérifiée par `make smoke` et par le clone de fin d'étape.

### B. PHP, Node et MySQL installés directement sur la machine de GitHub

`shivammathur/setup-php`, service MySQL, `npx playwright install --with-deps chromium`.

- Avantages : plus rapide au premier lancement ; schéma classique.
- Inconvénients : un second environnement à tenir à jour à côté du `Dockerfile` (versions de PHP, extensions, `php.ini`, fuseau, polices des captures) ; un test pourrait passer en CI et échouer dans Docker, ou l'inverse ; contraire à la règle de `CLAUDE.md` « Tout tourne dans Docker ».

### C. Toute la pile par `make up`, comme en local

- Avantages : vérifie aussi n8n et ses workflows.
- Inconvénients : passages réels depuis les serveurs de GitHub (rattrapage au démarrage, déclencheur de n8n), donc requêtes vers France Travail et Gmail à chaque push ; plus long. Couper ces déclenchements demanderait des réglages propres à la CI dans `docker-compose.yml`.

### D. Actions désignées par leur empreinte de commit plutôt que par leur version

- Avantages : une action modifiée par son éditeur ne peut pas changer la CI à son insu.
- Inconvénients : workflow moins lisible, mises à jour à la main. Les actions utilisées viennent de GitHub et de Docker, et le jeton n'a que le droit de lecture.

## Décision

Option A, avec les actions désignées par leur version majeure.

## Conséquences

- `.github/workflows/ci.yml` ; le badge de la CI en tête du README ; une section « Intégration continue » dans les documents 02 et 05.
- Depuis la CI, comme depuis un clone, 4 tests sont ignorés : ceux qui demandent le profil réel ou les e-mails d'alerte réels.
- Retour en arrière facile : un seul fichier. Passer à l'option D ne change que les lignes `uses:`.
