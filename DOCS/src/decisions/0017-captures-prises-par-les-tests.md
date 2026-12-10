# 0017 — Captures d'écran prises par les tests Pest

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Les captures des guides et du README sont prises par Playwright sur les données de `DemoSeeder`, pour rester à jour et ne montrer aucune offre réelle.

## Options étudiées

### A. Tests Pest navigateur du groupe `docs`, sur la base de test (retenue)

Lancés par `make docs` ; à partir de l'étape 2, la base de test est remplie par `DemoSeeder` avant chaque capture.

- Avantages : base de test isolée, aucune offre réelle ne peut y apparaître ; mêmes outils que les autres tests.
- Inconvénients : `make docs` lance une partie des tests et prend donc plus de temps.

### B. Script Playwright contre l'application qui tourne (`127.0.0.1:8460`)

- Avantages : captures de l'application telle qu'Emmanuel la voit.
- Inconvénients : la base réelle contient de vraies offres.

## Décision

Option A. Les captures sont copiées dans `DOCS/src/images/`, d'où les guides et le README les affichent.

## Conséquences

Retour en arrière facile.
