# 0005 — Structure du dépôt : Laravel à la racine

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le dépôt contient l'application Laravel, la configuration Docker, les workflows n8n et la documentation.

## Options étudiées

### A. Laravel à la racine (retenue)

`docker/` (Dockerfile, nginx, scripts), `n8n/workflows/` et `DOCS/` à côté des dossiers de Laravel.

- Avantages : organisation attendue par un lecteur Laravel ; `artisan`, Pint, Pest et l'intégration continue sans chemin particulier ; README visible à la racine sur GitHub.
- Inconvénients : la racine mélange fichiers Laravel et fichiers d'infrastructure.

### B. Laravel dans un sous-dossier `src/`

- Avantages : séparation nette entre application et infrastructure.
- Inconvénients : chaque commande et l'intégration continue doivent se placer dans `src/` ; moins courant pour un projet Laravel.

## Décision

Option A.

## Conséquences

Retour en arrière moyen : déplacer les fichiers et corriger les chemins du Dockerfile, de Compose et de l'intégration continue.
