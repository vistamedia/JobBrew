# 0027 — Le profil maître est importé une fois, puis modifié dans Filament

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

`ProfileSeeder` charge le vrai profil maître depuis `storage/app/private/profile.json`. Une fois en base, le profil se modifie dans Filament, qui garde chaque version précédente. Il faut décider ce que fait un second import.

## Options étudiées

### A. Import unique : un second import ne touche à rien (retenue)

`make seed-profile` refuse d'importer si un profil est déjà en base et l'explique.

- Avantages : une modification faite dans Filament n'est jamais écrasée par un ancien fichier ; une seule source de vérité après l'import.
- Inconvénients : une correction faite dans le fichier JSON après l'import doit être refaite dans Filament.

### B. Réimport qui remplace le profil en base

- Avantages : le fichier JSON reste la référence.
- Inconvénients : écrase les modifications faites dans Filament ; deux endroits où modifier le profil.

### C. Réimport qui fusionne fichier et base

- Avantages : pas de perte des deux côtés.
- Inconvénients : règles de fusion difficiles à expliquer, conflits silencieux.

## Décision

Option A.

## Conséquences

- Le fichier JSON reste dans `storage/app/private/` comme trace de l'import initial ; ses métadonnées sont gardées dans le réglage `source`.
- Retour en arrière facile : une option de réimport pourra être ajoutée.
