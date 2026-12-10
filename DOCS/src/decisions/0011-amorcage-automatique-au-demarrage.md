# 0011 — Préparation automatique de l'application au démarrage

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Critère d'acceptation de l'étape 1 : depuis un clone vide, `make up` démarre tout.

## Options étudiées

### A. Le conteneur `app` prépare l'application à son démarrage (retenue)

Il installe les dépendances Composer et npm si elles manquent, crée la clé d'application si elle est vide, applique les migrations et publie les fichiers de Filament. `web`, `queue` et `scheduler` attendent qu'il soit prêt (contrôles de santé).

- Avantages : un seul `make up`, y compris après un `git pull` qui ajoute une migration.
- Inconvénients : migrations appliquées sans confirmation, acceptable sur une seule machine avec sauvegardes ; premier démarrage plus long.

### B. Commande `make install` séparée, lancée une fois

- Avantages : rien d'implicite.
- Inconvénients : une étape à ne pas oublier ; les migrations des mises à jour restent manuelles.

## Décision

Option A.

## Conséquences

Retour en arrière facile.
