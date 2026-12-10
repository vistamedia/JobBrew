# 0022 — Squelette Laravel allégé

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le squelette de Laravel 13 apporte plusieurs éléments qui ne servent pas à JobBrew :

- un fichier `AGENTS.md` qui demande aux agents d'IA d'installer PHP sur l'ordinateur, puis Laravel Boost ;
- Vite, Tailwind et une page d'accueil, alors que Filament occupe la racine (décision 0013) et publie ses propres fichiers ;
- une licence MIT dans `composer.json`, alors que la licence du dépôt reste à choisir par Emmanuel.

## Options étudiées

### A. Retirer ce qui ne sert pas (retenue)

`AGENTS.md`, `vite.config.js`, `resources/css`, `resources/js` et la page d'accueil sont supprimés ; `package.json` ne garde que Playwright, markdown-it et Mermaid. `composer.json` porte le nom `jobbrew/jobbrew` et la licence `proprietary` en attendant le choix d'Emmanuel.

- Avantages : un dépôt vitrine sans fichier mort ; `AGENTS.md` contredisait la règle « tout tourne dans Docker » de `CLAUDE.md`.
- Inconvénients : un thème Filament personnalisé demandera de réinstaller Vite et Tailwind.

### B. Garder le squelette tel quel

- Avantages : aucun écart avec un projet Laravel neuf.
- Inconvénients : fichiers inutilisés, et instructions d'agent contraires à `CLAUDE.md`.

### C. Installer Laravel Boost, comme le propose `AGENTS.md`

- Avantages : consignes adaptées à Laravel pour les agents d'IA.
- Inconvénients : il installerait PHP hors de Docker ; `CLAUDE.md` tient déjà ce rôle.

## Décision

Option A.

## Conséquences

- La licence définitive sera choisie par Emmanuel avant la publication (étape 8).
- Retour en arrière facile.
