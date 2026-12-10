# 0018 — Sauvegardes par une commande artisan

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

`make backup` exporte MySQL et le volume n8n dans `backups/`. Le planificateur le lance chaque nuit et garde 14 sauvegardes (cahier des charges).

## Options étudiées

### A. Commande `php artisan app:backup` (retenue)

Elle produit un export MySQL compressé et une archive du volume n8n, avec une copie cohérente de sa base SQLite (`sqlite3 .backup`), puis supprime au-delà de 14 sauvegardes. Le conteneur `scheduler` la lance chaque nuit, et `make backup` à la demande.

- Avantages : une seule implémentation, testable avec Pest (processus simulés), tout reste dans Docker.
- Inconvénients : le volume n8n et le dossier `backups/` doivent être montés dans les conteneurs de l'application.

### B. Script shell sur l'ordinateur, lancé par launchd

- Avantages : indépendant de Laravel.
- Inconvénients : hors Docker, non testé, propre à macOS.

## Décision

Option A.

## Conséquences

- Si l'ordinateur est éteint la nuit, la sauvegarde n'a pas lieu. Un rattrapage au démarrage, comme pour les passages, pourra être ajouté si besoin.
- Retour en arrière facile.
