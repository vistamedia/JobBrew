# 0010 — Un seul `.env`, et Mailpit dans le profil `dev`

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Docker Compose et Laravel ont chacun besoin de configuration. Mailpit ne sert qu'en développement, mais le cahier des charges veut qu'un seul `docker compose up -d` lance tout.

## Options étudiées

### A. Un seul `.env` à la racine ; Mailpit dans le profil Compose `dev` (retenue)

Compose et Laravel lisent le même fichier. `COMPOSE_PROFILES=dev` dans `.env.example` active Mailpit.

- Avantages : une seule configuration à remplir ; Mailpit démarre avec le reste ; pour le retirer, il suffit de vider une variable.
- Inconvénients : variables Docker et Laravel dans le même fichier (regroupées et commentées).

### B. `docker-compose.override.yml` pour Mailpit

- Avantages : séparation classique entre développement et production.
- Inconvénients : fichier supplémentaire chargé implicitement, moins visible.

### C. Deux fichiers (`.env` pour Laravel, `.env.docker` pour Compose)

- Avantages : séparation nette.
- Inconvénients : deux fichiers à tenir à jour, secrets dupliqués (`N8N_API_TOKEN`, `N8N_WEBHOOK_SECRET`).

## Décision

Option A.

## Conséquences

Retour en arrière facile.
