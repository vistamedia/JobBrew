# 0021 — Emplacement du profil maître réel et des CV

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker (action à l'étape 2)
- **Statut** : validée par Emmanuel (2026-12-10)

## Contexte

Le profil maître réel et les CV sont aujourd'hui dans `DOCS/private/` (`profile.json` et `cv/`). `CLAUDE.md` et le cahier des charges les attendent dans `storage/app/private/`, où `ProfileSeeder` lit le profil.

## Options étudiées

### A. Tout déplacer vers `storage/app/private/` au début de l'étape 2 (retenue)

`DOCS/private/profile.json` et `DOCS/private/cv/` sont déplacés vers `storage/app/private/` avant l'écriture de `ProfileSeeder`.

- Avantages : un seul emplacement, celui que lit l'application (le CV recommandé se télécharge depuis Filament) ; `DOCS/private/` ne garde que le cahier des charges.
- Inconvénients : aucun relevé.

### B. Laisser les fichiers dans `DOCS/private/` et y faire pointer `ProfileSeeder`

- Inconvénients : l'application lirait dans le dossier de documentation ; contredit `CLAUDE.md`.

## Décision

Option A. Rien n'est déplacé à l'étape 1.

## Conséquences

- Les deux dossiers sont ignorés par Git.
- Retour en arrière facile.
