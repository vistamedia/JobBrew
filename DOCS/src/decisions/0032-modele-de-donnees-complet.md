# 0032 — Modèle de données complet dès l'étape 2

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

L'étape 2 livre « les migrations ». Les tables servent aux étapes 2 à 7.

## Options étudiées

### A. Toutes les tables du cahier dès maintenant (retenue)

Les 16 tables du cahier, plus `profile_revisions` (décision 0029). Les cinq sources sont insérées par la migration : toute base les a, y compris celle des tests. Ajouts par rapport au cahier :

- `search_queries.location_code` : code de lieu attendu par l'API France Travail ;
- `search_queries.keywords` stocké en liste JSON ;
- les colonnes de `cv_versions` décrites dans la décision 0028.

Les liens d'offres sont en `text`, sans index : une URL n'est jamais tronquée, et le volume reste faible.

- Avantages : schéma complet documenté dès maintenant ; données de démonstration réalistes.
- Inconvénients : certaines colonnes évolueront aux étapes qui les utilisent (nouvelles migrations).

### B. Créer chaque table à l'étape qui l'utilise

- Avantages : chaque table naît avec son usage.
- Inconvénients : pas de démonstration d'offres avant l'étape 3 ; document 03 incomplet.

## Décision

Option A.

## Conséquences

- Chaque colonne porte un commentaire, repris dans le document 03.
- Retour en arrière facile tant que rien n'est en production.
