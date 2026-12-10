# 0008 — Installation de la CLI Claude Code dans l'image

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le pilote `claude_code` (étape 5) appelle la CLI officielle Claude Code, installée sans modification dans l'image commune. Il faut choisir comment l'installer.

## Options étudiées

### A. Installeur officiel d'Anthropic, version fixée, mise à jour automatique désactivée (retenue)

- Avantages : méthode documentée par Anthropic ; image reproductible ; aucun changement de comportement entre deux démarrages.
- Inconvénients : monter de version demande de reconstruire l'image.

### B. Paquet npm `@anthropic-ai/claude-code`

- Avantages : Node est déjà dans l'image ; version fixée dans une ligne.
- Inconvénients : Anthropic met désormais en avant son propre installeur (à confirmer dans la documentation au moment d'écrire le Dockerfile).

### C. Dernière version à chaque build, mise à jour automatique active

- Avantages : toujours à jour.
- Inconvénients : comportement qui change sans prévenir dans un conteneur qui tourne en continu.

## Décision

Option A. La méthode exacte est revérifiée dans la documentation officielle au moment d'écrire le Dockerfile ; cette entrée est mise à jour avec la méthode et la version retenues.

## Conséquences

- `make smoke` vérifie que `claude --version` répond dans le conteneur `queue`.
- Retour en arrière facile.
