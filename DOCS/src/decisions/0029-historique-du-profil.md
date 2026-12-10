# 0029 — Historique du profil maître

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

Le cahier des charges demande que chaque modification du profil maître garde la version précédente.

## Options étudiées

### A. Table `profile_revisions` remplie par un trait des modèles, avec restauration (retenue)

À chaque modification ou suppression d'une compétence, d'une expérience, d'un réglage ou d'une version du CV, l'ancienne valeur des seuls champs changés est enregistrée, avec la nouvelle. L'écran « Historique » les compare côte à côte et permet de restaurer la version précédente ; la restauration est elle-même une modification, donc rien ne se perd.

- Avantages : aucune dépendance ; historique lisible champ par champ ; testé.
- Inconvénients : une modification faite par une requête SQL directe, sans passer par les modèles, n'est pas enregistrée.

### B. Paquet `spatie/laravel-activitylog`

- Avantages : éprouvé, riche.
- Inconvénients : une dépendance et une table génériques pour quatre modèles ; écran et restauration à écrire quand même.

### C. Lignes versionnées (dates de début et de fin de validité)

- Avantages : l'état du profil à n'importe quelle date se relit directement.
- Inconvénients : chaque lecture du profil doit filtrer les versions courantes ; plus complexe partout.

## Décision

Option A. La création d'un élément n'est pas enregistrée : il n'existe pas de version précédente.

## Conséquences

- Les changements d'ordre par glisser-déposer passent par une requête groupée de Filament et ne sont pas tous enregistrés : l'ordre n'est pas une donnée du profil à protéger.
- Retour en arrière facile.
