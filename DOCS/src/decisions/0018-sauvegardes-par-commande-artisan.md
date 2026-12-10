# 0018 — Sauvegardes par une commande artisan

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

`make backup` exporte MySQL et le volume n8n dans `backups/`. Le planificateur le lance chaque nuit et garde 14 sauvegardes (cahier des charges).

## Options étudiées

### A. Commande `php artisan app:backup` (retenue)

Elle crée un dossier daté qui contient :

- un export MySQL compressé ;
- une copie cohérente de la base SQLite de n8n (`sqlite3 .backup`) ;
- une archive du reste du volume n8n.

Elle supprime ensuite les sauvegardes au-delà de 14. Le conteneur `scheduler` la lance chaque nuit, et `make backup` à la demande.

- Avantages : une seule implémentation, testable avec Pest (processus simulés), tout reste dans Docker.
- Inconvénients : le volume n8n doit être monté dans les conteneurs de l'application (en lecture seule).

### B. Script shell sur l'ordinateur, lancé par launchd

- Avantages : indépendant de Laravel.
- Inconvénients : hors Docker, non testé, propre à macOS.

## Décision

Option A, avec un rattrapage : chaque heure, à la demi-heure, une sauvegarde est faite si la dernière a plus de 25 heures. Un ordinateur éteint la nuit est ainsi sauvegardé dans l'heure qui suit son démarrage.

## Conséquences

- L'export passe par le client de Debian, `mysqldump` de MariaDB 11.8. Une restauration dans MySQL 8.4 a été vérifiée le 2026-12-10 (5 tables restaurées sans erreur).
- La connexion de l'export reste chiffrée, mais sans vérifier le certificat auto-signé de MySQL (`--skip-ssl-verify-server-cert`). C'est acceptable sur le réseau interne de Docker.
- Le mot de passe passe par la variable `MYSQL_PWD`, jamais par la ligne de commande.
- La restauration de n8n est décrite dans le guide d'installation mais n'a pas encore été essayée.
- Retour en arrière facile.
