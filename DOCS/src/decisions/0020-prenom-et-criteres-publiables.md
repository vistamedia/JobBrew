# 0020 — Prénom et critères de recherche publiables

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : validée par Emmanuel (2026-12-10)

## Contexte

`CLAUDE.md` interdisait toute donnée réelle dans le dépôt public, critères compris (salaire, lieux). Or le document 01 part du cahier des charges, qui contient le prénom d'Emmanuel et ses critères de recherche. Emmanuel : « Je cherche un boulot donc c'est public. Tous mes critères peuvent être publics. »

## Options étudiées

### A. Prénom et critères publiables (retenue)

Le prénom d'Emmanuel et ses critères (salaire, lieux, mots-clés, contrats, alertes) peuvent figurer dans le dépôt et dans `DOCS/`. Restent hors du dépôt, comme le prévoit le cahier des charges :

- le fichier du profil maître ;
- les CV ;
- les offres réelles ;
- la liste des termes interdits, qui contient des noms à ne pas publier ;
- les secrets ;
- les sauvegardes.

- Avantages : document 01 fidèle au cahier des charges ; vitrine plus parlante.
- Inconvénients : aucun relevé.

### B. Documents anonymisés

« L'utilisateur » à la place du prénom, valeurs de `DemoSeeder` à la place des critères.

- Avantages : rien de personnel dans le dépôt.
- Inconvénients : document 01 qui s'écarte du cahier des charges.

## Décision

Option A. La règle correspondante de `CLAUDE.md` est mise à jour.

## Conséquences

- Les captures restent prises sur les données de `DemoSeeder` : aucune offre réelle n'y apparaît.
- Retour en arrière moyen : réécrire le document 01 et les passages concernés.
