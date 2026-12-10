# 0026 — Organisation des tests

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le cahier des charges demande des tests Pest pour la logique et des tests navigateur pour chaque écran et chaque parcours, sans appel réseau réel. Certains tests manipulent la base eux-mêmes (`docs:schema` la reconstruit), d'autres prennent des captures pour la documentation.

## Options étudiées

### A. Quatre suites et un groupe à part (retenue)

- `Unit` : règles sans application Laravel (journal des décisions, installation Docker) ;
- `Feature` : commandes, accès au panneau, configuration ; base remise à zéro à chaque test ;
- `Integration` : tests qui gèrent la base eux-mêmes ;
- `Browser` : parcours dans Chromium.

Les captures forment le groupe `docs`, exclu de `make test` et lancé par `make docs`. Les tests qui lancent des programmes externes interdisent tout processus non simulé.

- Avantages : chaque test a la base qu'il attend ; `make test` reste rapide ; aucun programme externe ne tourne par erreur.
- Inconvénients : quatre dossiers à comprendre.

### B. Une seule suite

- Avantages : plus simple.
- Inconvénients : `docs:schema` reconstruirait la base au milieu de tests qui s'en servent.

## Décision

Option A.

## Conséquences

- Les tests navigateur vérifient l'absence d'erreur JavaScript et de message dans la console ; le plugin garde une capture en cas d'échec dans `tests/Browser/Screenshots`.
- Retour en arrière facile.
