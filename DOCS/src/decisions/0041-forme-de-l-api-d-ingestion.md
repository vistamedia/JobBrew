# 0041 — Forme de l'API d'ingestion

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : proposée

## Contexte

Le cahier fixe deux points d'accès d'ingestion (`POST /api/offers/ingest`, `POST /api/alerts/ingest`), un jeton Bearer, des FormRequest, des réponses JSON, l'idempotence par `external_id` et `message_id`, et un traitement en file d'attente. Il cite aussi `should-run`, `search-queries` et `runs/{id}/finish`, qui servent aux passages de l'étape 4.

## Options étudiées

### A. Une réponse France Travail ou un e-mail par requête, points d'accès des passages à l'étape 4 (retenue)

- `POST /api/offers/ingest` : `{"run_id"?, "response": "<réponse de France Travail, telle quelle>"}` (décision 0037) ; réponse 202 avec le nombre d'offres reçues, nouvelles et déjà reçues.
- `POST /api/alerts/ingest` : un e-mail par requête, comme le nœud HTTP de n8n les envoie par défaut : `message_id` (identifiant Gmail), `sender`, `subject`, `received_at`, `headers`, `html`, `text`, `run_id` facultatif ; 202 à la première réception, 200 ensuite.
- Le jeton est comparé en temps constant ; sans jeton configuré, tout est refusé. `TrimStrings` et `ConvertEmptyStringsToNull` sont coupés pour `/api/*` : rien de ce qui arrive n'est modifié.
- Une erreur de validation ou de traitement s'ajoute au journal d'erreurs du passage nommé par `run_id`, s'il existe.
- Une donnée reçue mais pas encore traitée (file arrêtée) est remise en file quand elle revient.

- Avantages : simple pour n8n ; chaque e-mail réussit ou échoue seul ; l'idempotence tient à une contrainte d'unicité.
- Inconvénients : une requête par e-mail ; les compteurs par source du passage arrivent avec `finish` à l'étape 4.

### B. Lots d'e-mails

- Avantages : moins de requêtes.
- Inconvénients : n8n doit regrouper les éléments ; une erreur bloque tout le lot.

### C. Laravel Sanctum pour le jeton

- Avantages : jetons multiples, révocables.
- Inconvénients : un seul client, n8n ; une table et un paquet de plus pour un seul secret déjà dans `.env`.

## Décision

Option A. `should-run`, `search-queries` et `runs/{id}/finish` sont livrés à l'étape 4, avec les workflows qui les appellent : ils dépendent de la logique des passages (horaires, rattrapage).

## Conséquences

- Les tâches `ProcessOfferPayload` et `ProcessAlertEmail` tournent sur Redis (synchrones dans les tests), avec trois essais.
- Retour en arrière facile.
