# 0028 — Correspondance du fichier du profil avec les tables

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

Le fichier du profil contient plus que les champs prévus par le cahier des charges : identité, positionnement, accroche, postes visés, formation, règles de verdict, règles d'écriture du CV, rythme, éléments à compléter. Les versions du CV ont aussi un identifiant (`developer`, `sme`, `ats`), un titre et un public visé.

## Options étudiées

### A. Tout garder, dans les tables du cahier (retenue)

- Chaque clé de `settings` devient une ligne de `profile_settings` (clé, valeur JSON), ainsi que `identity`, `pending` et les métadonnées du fichier (`source`).
- Les règles de verdict sont stockées sous des clés anglaises (`yes`, `maybe`, `no`, `dedupe`).
- Les réalisations d'une expérience sont une liste JSON.
- `cv_versions` reçoit trois colonnes de plus que le cahier : `key`, `title`, `audience`. Le chemin du PDF est stocké relativement à `storage/app/private`.
- Les niveaux de compétence écrits en français sont convertis en enum.

- Avantages : rien n'est perdu (vérifié le 2026-12-10 : 50 comparaisons entre le fichier réel et la base, aucun écart) ; une clé ajoutée plus tard au fichier est importée sans changer le code.
- Inconvénients : MySQL réordonne les clés des objets JSON ; le contenu est identique, pas l'ordre.

### B. N'importer que les champs listés par le cahier

- Avantages : schéma minimal.
- Inconvénients : perte du positionnement, de la formation, des règles d'écriture du CV, pourtant utiles aux dossiers de réponse.

### C. Un seul objet JSON pour tout le profil

- Avantages : import trivial.
- Inconvénients : contredit le cahier (tables `skills`, `experiences`…) ; historique et écrans beaucoup moins lisibles.

## Décision

Option A.

## Conséquences

- La page « Critères et textes » couvre toutes les clés du profil actuel.
- Retour en arrière moyen : migrations et import à reprendre.
