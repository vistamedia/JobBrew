# 0013 — Filament servi à la racine de l'adresse

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Filament est la seule interface de l'application.

## Options étudiées

### A. Panneau à la racine : `http://127.0.0.1:8460/` (retenue)

- Avantages : adresse courte ; pas de page d'accueil inutile.
- Inconvénients : une future page publique devrait trouver une autre adresse.

### B. Panneau sous `/admin` (défaut de Filament)

- Avantages : convention connue.
- Inconvénients : la page d'accueil de Laravel resterait à la racine sans servir à rien.

## Décision

Option A.

## Conséquences

Retour en arrière facile : une ligne dans la configuration du panneau.
