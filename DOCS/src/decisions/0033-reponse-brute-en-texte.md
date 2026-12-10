# 0033 — Réponse brute de France Travail stockée en texte

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

Le cahier exige de garder la réponse JSON brute de l'API pour chaque offre (`offers.raw_payload`). Pendant l'étape 2, un test a montré qu'une colonne JSON de MySQL réordonne les clés des objets : le contenu reste le même, mais pas le texte reçu.

## Options étudiées

### A. Colonne texte (`longText`), remplie avec le corps reçu tel quel (retenue)

- Avantages : conservation octet pour octet, comme le demande le cahier.
- Inconvénients : pas de requête SQL directe sur le contenu JSON ; il faut le décoder en PHP.

### B. Colonne JSON de MySQL

- Avantages : requêtes JSON en SQL.
- Inconvénients : ordre des clés et écriture des nombres modifiés ; ce n'est plus la réponse brute.

## Décision

Option A. Les champs utiles (intitulé, entreprise, salaire…) sont de toute façon copiés dans leurs colonnes à la normalisation (étape 3).

## Conséquences

- L'étape 3 devra enregistrer le corps de la réponse sans le décoder puis le réencoder.
- Retour en arrière facile.
