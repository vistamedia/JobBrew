# 0019 — Ports sur l'ordinateur : 8460, 8461, 8462

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : validée par Emmanuel (2026-12-10)

## Contexte

Le cahier des charges prévoyait `127.0.0.1:8080` pour Filament et `127.0.0.1:5678` pour n8n. Sur l'ordinateur d'Emmanuel, ces ports ne sont pas libres :

- 8080 est pris par le conteneur `filigrane-app` ;
- 8025 (port par défaut de l'interface Mailpit) est pris par `filigrane-mail` ;
- 5678 est réservé par un ancien conteneur n8n arrêté (`wizardly_haibt`).

JobBrew doit tourner en permanence, donc sans conflit avec les autres projets. Emmanuel a demandé de changer les ports du cahier des charges et de choisir des ports libres.

## Options étudiées

### A. Bloc 8460 à 8462 (retenue)

Filament sur 8460, n8n sur 8461, interface Mailpit sur 8462. Ces ports sont libres et ne figurent dans aucun fichier Compose de `~/Sites`. Ils sont réglables dans `.env` (`WEB_PORT`, `N8N_PORT`, `MAILPIT_PORT`) et toujours liés à `127.0.0.1`. MySQL et Redis ne sont pas publiés.

- Avantages : aucun conflit, même en relançant les autres projets ; bloc facile à retenir.
- Inconvénients : ports moins connus que 8080 et 5678.

### B. Garder 8080 et 5678 et déplacer les autres projets

- Inconvénients : touche à d'autres projets.

### C. Publier aussi MySQL sur `127.0.0.1` pour un client graphique

- Avantages : consultation de la base avec un outil graphique.
- Inconvénients : inutile pour l'instant ; `make shell` donne accès à la base.

## Décision

Option A. Le cahier des charges est mis à jour en conséquence.

## Conséquences

- À l'intérieur du réseau Docker, n8n garde son port 5678 : Laravel appelle toujours `http://n8n:5678/webhook/...`.
- Retour en arrière facile : trois variables dans `.env`.
