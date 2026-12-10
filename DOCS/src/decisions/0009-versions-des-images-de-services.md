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

Option A. Les versions exactes sont notées ici au moment de l'installation.

## Conséquences

- Chaque montée de version majeure fera l'objet d'une nouvelle décision.
- Retour en arrière facile.
