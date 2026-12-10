# 0006 — Une seule image Docker, basée sur Debian

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

`app`, `queue` et `scheduler` utilisent la même image (cahier des charges). Elle doit contenir PHP, la CLI officielle Claude Code et Playwright.

## Options étudiées

### A. Une image unique, base PHP-FPM officielle sur Debian (retenue)

Composer, Node LTS, Chromium de Playwright, CLI Claude Code, outils de sauvegarde ; processus lancés par un utilisateur non-root.

- Avantages : une seule image à construire ; Playwright est pris en charge sur Debian ; les tests tournent dans le même environnement que l'application.
- Inconvénients : image lourde (3,2 Go mesurés, Chromium compris), premier build long.

### B. Image Alpine

- Avantages : beaucoup plus légère.
- Inconvénients : le Chromium de Playwright n'est pas pris en charge sur Alpine (musl).

### C. Image en plusieurs étapes : cible `prod` sans Playwright, cible `dev` avec

- Avantages : image d'exécution plus légère.
- Inconvénients : deux images à maintenir alors que tout tourne sur une seule machine, sans serveur de production.

## Décision

Option A : `php:8.5.13-fpm-trixie` (Debian 13), Node.js et Composer copiés depuis leurs images officielles, extensions `bcmath`, `intl`, `pcntl`, `pdo_mysql`, `redis`, `sockets` (exigée par le plugin navigateur de Pest) et `zip`. OPcache fait partie du cœur de PHP depuis la 8.5.

## Conséquences

- Tous les processus tournent sous l'utilisateur `app`, UID 1000, le même que l'utilisateur de l'image n8n : la sauvegarde peut lire le volume de n8n.
- Retour en arrière facile : ajouter une cible au Dockerfile.
