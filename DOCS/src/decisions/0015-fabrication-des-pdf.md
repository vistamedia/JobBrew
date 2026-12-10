# 0015 — Fabrication des PDF par un script Node et le Chromium de Playwright

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

`make docs` produit les 7 PDF de `DOCS/` à partir de sources Markdown, diagrammes Mermaid compris, en passant par le Chromium de Playwright (cahier des charges).

## Options étudiées

### A. Script Node dans le conteneur `app` (retenue)

Markdown vers HTML (markdown-it), diagrammes Mermaid rendus dans la page à partir du paquet npm local, PDF imprimé par Playwright.

- Avantages : réutilise le Chromium déjà présent dans l'image ; aucun accès réseau ; même rendu sur toutes les machines.
- Inconvénients : un petit script maison à maintenir (feuille de style, sommaire).

### B. Pandoc et LaTeX

- Avantages : rendu typographique soigné.
- Inconvénients : image beaucoup plus lourde ; Mermaid non pris en charge sans filtre supplémentaire.

### C. Commande artisan avec Browsershot

- Avantages : reste en PHP.
- Inconvénients : ajoute Puppeteer et un second Chromium.

## Décision

Option A : `scripts/build-docs.mjs`. Le document 04 est le `README.md` de la racine ; le document 07 est assemblé à partir des fichiers de `DOCS/src/decisions/`, derrière un tableau récapitulatif.

## Conséquences

- Chromium inscrit une date dans chaque PDF, qui changerait donc à chaque `make docs` même sans modification. Le script garde une empreinte du contenu de chaque document dans `DOCS/src/pdf-hashes.json` et ne réimprime que les documents modifiés.
- Le script échoue si une image manque ou si un diagramme Mermaid est invalide.
- Retour en arrière facile : les sources Markdown ne changent pas.
