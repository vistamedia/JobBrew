# 0009 — Versions fixées des images de services

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Compose utilise des images officielles pour MySQL, Redis, nginx, n8n et Mailpit. Le système redémarre seul à chaque ouverture de session.

## Options étudiées

### A. Versions fixées (retenue)

MySQL 8.4 LTS, Redis 8, nginx stable, n8n et Mailpit en version exacte.

- Avantages : même comportement à chaque démarrage ; une montée de version est un choix, pas une surprise.
- Inconvénients : versions à relever de temps en temps.

### B. Étiquettes `latest`

- Avantages : toujours à jour.
- Inconvénients : une nouvelle version peut casser l'installation au redémarrage, surtout n8n.

### C. MySQL 8.0

- Inconvénients : fin de vie en avril 2026.

## Décision

Option A. Versions installées le 2026-12-10 :

| Composant | Version |
| --- | --- |
| MySQL | `mysql:8.4.13` |
| Redis | `redis:8.12.2-alpine` |
| nginx | `nginx:1.30.9-alpine` |
| n8n | `docker.n8n.io/n8nio/n8n:3.5.6` |
| Mailpit | `axllent/mailpit:v1.34.1` |
| Node.js, Composer (image de l'application) | 24.24.0, 2.11.3 |
| Laravel, Filament, Livewire | 13.46.0, 5.12.5, 4.4.12 |
| Pest, plugin navigateur, PHPUnit | 5.4.0, 5.3.0, 13.4.7 |
| Playwright | 1.65.2 |

Les paquets PHP et npm sont fixés par `composer.lock` et `package-lock.json`.

## Conséquences

- Chaque montée de version majeure fera l'objet d'une nouvelle décision.
- Retour en arrière facile.
