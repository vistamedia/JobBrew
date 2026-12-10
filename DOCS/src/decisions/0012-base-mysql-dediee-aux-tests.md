# 0012 — Base MySQL dédiée aux tests

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Les tests Pest, navigateur compris, ont besoin d'une base. Le document 03 (schéma de la base) est extrait de la base de test.

## Options étudiées

### A. Base MySQL `jobbrew_test` dans le conteneur `db` (retenue)

Créée par le script d'initialisation du conteneur, remise à zéro par `RefreshDatabase`.

- Avantages : même moteur qu'en vrai (JSON, collations, index, commentaires de colonnes) ; le schéma documenté est exactement celui de MySQL ; la base réelle n'est jamais touchée par les tests.
- Inconvénients : tests un peu plus lents ; `db` doit tourner pour lancer les tests.

### B. SQLite en mémoire

- Avantages : rapide, rien à démarrer.
- Inconvénients : comportement différent (JSON, contraintes) et commentaires de colonnes ignorés, donc document 03 impossible à extraire fidèlement.

## Décision

Option A.

## Conséquences

- Deux garde-fous protègent la base réelle : les tests refusent de démarrer si la base configurée n'est pas `jobbrew_test`, et `docs:schema` ne reconstruit qu'une base dont le nom finit par `_test`.
- Retour en arrière facile.
