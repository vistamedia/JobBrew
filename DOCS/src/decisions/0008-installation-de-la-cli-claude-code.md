# 0008 — Installation de la CLI Claude Code dans l'image

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le pilote `claude_code` (étape 5) appelle la CLI officielle Claude Code, installée sans modification dans l'image commune. Il faut choisir comment l'installer.

La documentation officielle (code.claude.com, consultée le 2026-12-10) présente l'installeur natif comme la méthode recommandée. Il accepte un numéro de version et place la CLI dans `~/.local/bin` de l'utilisateur qui l'installe. Le paquet npm reste une méthode prise en charge.

## Options étudiées

### A. Installeur natif officiel, version fixée, mise à jour automatique désactivée (retenue)

`curl -fsSL https://claude.ai/install.sh | bash -s 2.1.341`, lancé sous l'utilisateur `app`, avec `DISABLE_AUTOUPDATER=1`.

- Avantages : méthode recommandée par Anthropic ; image reproductible ; aucun changement de comportement entre deux démarrages.
- Inconvénients : monter de version demande de changer `CLAUDE_CODE_VERSION` dans le Dockerfile et de reconstruire l'image.

### B. Paquet npm `@anthropic-ai/claude-code`

- Avantages : Node est déjà dans l'image ; installation pour tous les utilisateurs.
- Inconvénients : méthode secondaire dans la documentation officielle.

### C. Dernière version à chaque build, mise à jour automatique active

- Avantages : toujours à jour.
- Inconvénients : comportement qui change sans prévenir dans un conteneur qui tourne en continu.

## Décision

Option A, avec la version 2.1.341 (sortie le 9 décembre 2026).

## Conséquences

- `make smoke` vérifie que `claude --version` répond dans le conteneur `queue`, et un test Pest vérifie que la version est fixée.
- Retour en arrière facile.
