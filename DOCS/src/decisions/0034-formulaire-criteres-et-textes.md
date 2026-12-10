# 0034 — Formulaire « Critères et textes »

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

Les réglages du profil sont des valeurs JSON imbriquées : objets, listes d'objets, listes de textes. Les modifier dans Filament ne doit ni perdre ni ajouter de données.

## Options étudiées

### A. Un formulaire structuré en six onglets, enregistré par fusion (retenue)

Chaque réglage a ses champs (listes répétables, étiquettes, nombres, interrupteurs). À l'enregistrement :

- les objets sont fusionnés clé par clé : une sous-clé que le formulaire ne montre pas est conservée ;
- les listes sont remplacées entières ;
- un champ vide qui n'existait pas n'est pas ajouté ;
- les nombres restent des entiers ;
- seuls les réglages réellement changés sont enregistrés, avec leur version précédente.

Vérifié le 2026-12-10 sur le profil réel : enregistrer le formulaire sans rien toucher ne change rien.

- Avantages : lisible pour Emmanuel ; aucune perte de données.
- Inconvénients : le formulaire doit suivre la structure du profil ; une nouvelle clé du fichier n'aura pas de champ tant qu'on ne l'ajoute pas.

### B. Éditeur JSON brut

- Avantages : couvre toute structure sans code.
- Inconvénients : facile de casser le JSON ; peu lisible.

### C. Une ressource Filament par réglage

- Avantages : écrans simples.
- Inconvénients : une vingtaine d'écrans pour des réglages qui se lisent ensemble.

## Décision

Option A.

## Conséquences

- Retour en arrière facile.
