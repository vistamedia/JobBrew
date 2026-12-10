# 0035 — Mode strict d'Eloquent hors production

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

Eloquent tolère par défaut le chargement paresseux des relations et ignore en silence un attribut non autorisé. Ces deux tolérances cachent des erreurs.

## Options étudiées

### A. Mode strict hors production (retenue)

`Model::shouldBeStrict()` : chargement paresseux interdit, attribut manquant ou ignoré signalé par une exception, en développement et en test.

- Avantages : les erreurs apparaissent dans les tests au lieu de passer inaperçues.
- Inconvénients : il faut charger explicitement les relations.

### B. Comportement par défaut

- Avantages : aucune contrainte.
- Inconvénients : requêtes en trop et données perdues sans avertissement.

## Décision

Option A. JobBrew tourne en environnement `local` sur l'ordinateur d'Emmanuel : le mode strict y est donc actif aussi.

## Conséquences

- Retour en arrière facile : une ligne dans `AppServiceProvider`.
