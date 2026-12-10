# 0016 — Document 03 généré depuis la base de test

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le document 03 décrit le rôle de chaque table et de chaque champ. Il est régénéré depuis la base réelle à chaque migration et jamais écrit à la main ; l'intégration continue doit échouer s'il ne correspond plus aux migrations.

## Options étudiées

### A. Commande `php artisan docs:schema` et commentaires MySQL (retenue)

La commande lit `information_schema` de la base de test après les migrations et écrit `DOCS/src/03-schema-base-de-donnees.md` : un diagramme Mermaid `erDiagram` et un tableau par table. La description de chaque table et de chaque colonne vient des commentaires posés dans les migrations (`->comment()`), en anglais comme le reste du code. L'option `--check` servira à l'intégration continue (étape 8).

- Avantages : la description vit à côté de la colonne, impossible de l'oublier ; un champ sans commentaire se voit dans le document.
- Inconvénients : descriptions en anglais dans un document en français.

### B. Descriptions dans un fichier YAML à part, fusionnées avec le schéma lu

- Avantages : texte libre, en français.
- Inconvénients : deux endroits à tenir à jour ; une colonne ajoutée sans description passe inaperçue.

### C. Paquet tiers de diagramme (Graphviz)

- Inconvénients : dépendance système en plus ; ne décrit pas le rôle des champs.

## Décision

Option A. À l'étape 1, le document couvre les tables par défaut de Laravel, dont les migrations reçoivent leurs commentaires.

## Conséquences

- `docs:schema --check` échoue si le document ne correspond plus aux migrations, ou si une table ou une colonne n'a pas de commentaire.
- Retour en arrière facile.
