# 0077 — Licence GPL v3

- **Date** : 2026-12-11
- **Étape** : 8 — Vitrine
- **Statut** : validée par Emmanuel (la GPL v3, le 11/12/2026) ; la variante « version 3 seulement » est proposée

## Contexte

Le cahier range la licence dans « Ce qu'Emmanuel fournit ». Jusqu'ici, `composer.json` disait `proprietary` et le dépôt n'avait pas de fichier `LICENSE` (décisions 0022 et 0076). Emmanuel, le 11/12/2026 : « Tu peux mettre une licence GPL V3. » Restent à fixer la variante (version 3 seulement, ou version 3 et toute version ultérieure) et la façon de l'appliquer.

Compatibilité vérifiée : les dépendances PHP sont sous MIT, BSD ou Apache 2.0, toutes compatibles avec la GPL v3 ; les paquets aussi proposés sous GPL 2 seulement (Nette) le sont aussi sous BSD. Les outils que l'image télécharge à sa construction (CLI Claude Code, Chromium) et les images de n8n, MySQL, Redis ou Mailpit ne sont pas dans le dépôt : la licence de JobBrew ne les concerne pas.

## Options étudiées

### A. GPL v3 seulement (`GPL-3.0-only`), texte officiel à la racine (retenue)

- `LICENSE` : le texte de la GPL v3 tel que le publie la FSF (`https://www.gnu.org/licenses/gpl-3.0.txt`), sans modification ; GitHub le reconnaît et l'affiche.
- `composer.json` : `"license": "GPL-3.0-only"` (identifiant SPDX).
- README : section « Licence », et une phrase dans le résumé en anglais.
- Un test vérifie le texte, l'identifiant et le lien du README.

- Avantages : exactement ce qu'Emmanuel a demandé ; aucune version future de la GPL, encore inconnue, ne s'applique à son code sans son accord.
- Inconvénients : si une GPL v4 paraît, le code ne pourra se combiner avec du code « v4 seulement » qu'après un changement de licence décidé par Emmanuel.

### B. GPL v3 ou toute version ultérieure (`GPL-3.0-or-later`)

La formule que recommande la FSF.

- Avantages : compatibilité automatique avec les versions futures.
- Inconvénients : engage le code sur des textes qui n'existent pas encore ; plus que ce qu'Emmanuel a demandé.

### C. En plus, un en-tête de licence dans chaque fichier source

- Avantages : recommandé par la FSF ; la licence suit un fichier copié seul.
- Inconvénients : plusieurs centaines de fichiers modifiés pour un projet d'un seul auteur, dont le dépôt porte déjà la licence.

## Décision

Option A.

## Conséquences

- Le code de JobBrew peut être utilisé, modifié et redistribué ; toute version redistribuée doit rester sous GPL v3, avec son code source.
- Passer à l'option B ne demande que deux lignes (`composer.json`, README), tant qu'Emmanuel est le seul auteur.
- Retour en arrière : une licence accordée ne se retire pas pour les copies déjà faites ; Emmanuel, seul auteur, peut changer la licence des versions suivantes.
