# 0074 — Contrôle des PDF en intégration continue

- **Date** : 2026-12-11
- **Étape** : 8 — Vitrine
- **Statut** : proposée

## Contexte

Critère d'acceptation de l'étape 8 : « les 7 PDF décrivent la V1 livrée ». Le cahier fait contrôler par la CI le document 03 (« L'intégration continue échoue si `DOCS/src/03-schema-base-de-donnees.md` ne correspond plus aux migrations »), mais rien ne vérifie qu'un PDF a été réimprimé après une modification de sa source (README, guides, décisions). `scripts/build-docs.mjs` garde déjà l'empreinte de chaque document dans `DOCS/src/pdf-hashes.json` (décision 0015).

Deux détails empêchaient de s'en servir hors de l'ordinateur d'Emmanuel :

- l'empreinte comprenait le chemin du dépôt (`file:///var/www/html/...`, inscrit dans la page) : elle aurait changé dans toute autre copie ;
- le badge de la CI, image distante en tête du README, aurait demandé le réseau à l'impression, et le script refuse une image qu'il ne peut charger.

## Options étudiées

### A. `build-docs.mjs --check` lancé par la CI (retenue)

- `--check` calcule l'empreinte de chaque document sans lancer Chromium et échoue, en nommant le document, si un PDF manque ou si son empreinte ne correspond plus. Il n'écrit rien.
- L'empreinte ne contient plus le chemin du dépôt : la même dans le conteneur, en CI et dans un clone.
- Une image distante devient son texte dans le PDF, lien conservé : le badge s'imprime « Intégration continue ». Son état serait de toute façon périmé dans un document imprimé.
- `DOCS_ROOT` fait travailler le script sur une autre copie : le test `tests/Unit/DocsBuildTest.php` imprime 7 petits PDF dans un dossier temporaire, puis vérifie le contrôle (à jour, source modifiée, PDF manquant).

- Avantages : un PDF oublié se voit au push, comme un schéma oublié ; quelques lignes de script, aucun Chromium en plus dans la CI.
- Inconvénients : une modification du README faite directement sur GitHub rend la CI rouge jusqu'au prochain `make docs`, qui imprime le document 04.

### B. Aucun contrôle des PDF

- Avantages : rien à maintenir ; le README se modifie sur GitHub sans conséquence.
- Inconvénients : rien ne garantit que les PDF suivent leurs sources, alors que le critère de l'étape porte sur eux.

### C. La CI réimprime les PDF et les compare

- Avantages : vérifie aussi que l'impression réussit.
- Inconvénients : la comparaison d'octets est impossible (Chromium inscrit une date dans chaque PDF) ; plus long ; il faudrait ensuite pousser les PDF depuis la CI, ce qui lui donnerait le droit d'écrire dans le dépôt.

## Décision

Option A.

## Conséquences

- Toutes les empreintes changent une fois (nouveau script) : les 7 PDF sont réimprimés à l'étape 8.
- Le guide d'installation (section 16) donne les commandes pour lancer les mêmes contrôles avant de pousser.
- Retour en arrière facile : retirer l'étape du workflow.
