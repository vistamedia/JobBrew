# 0003 — Abonnement Claude par la CLI officielle Claude Code

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : validée (cahier des charges) ; règles d'Anthropic revérifiées le 11/12/2026 (décision 0053)

## Contexte

Emmanuel dispose d'un abonnement Claude (Pro ou Max) et veut s'en servir pour les analyses et les lettres plutôt que de payer l'API à l'usage. Les conditions d'Anthropic interdisent aux applications tierces de proposer une connexion avec un compte claude.ai ou d'en stocker les identifiants.

## Options étudiées

### A. CLI officielle Claude Code, plus l'API en second pilote (retenue)

La CLI, non modifiée, est installée dans l'image de `queue`. Elle est appelée en mode non interactif (`claude -p`, sortie JSON, outils désactivés, une seule réponse) avec un jeton qu'Emmanuel génère lui-même (`claude setup-token`) et place dans `.env` (`CLAUDE_CODE_OAUTH_TOKEN`). Le pilote `anthropic_api` reste disponible derrière la même interface `AiClient`.

- Avantages : utilise l'abonnement ; la connexion passe par le parcours d'Anthropic et l'application ne voit jamais le mot de passe.
- Inconvénients : consommation partagée avec l'usage habituel de Claude par Emmanuel, d'où un plafond d'appels par jour. Jetons et coût moins précis qu'avec l'API. Règles d'Anthropic changeantes en 2026.

### B. Clé d'API Anthropic seule

- Avantages : simple, coût mesuré à l'appel près ; c'est ce que le README conseillera à toute autre personne.
- Inconvénients : facturé en plus de l'abonnement d'Emmanuel.

### C. Appeler l'API depuis PHP avec le jeton de l'abonnement

- Inconvénients : interdit aux applications tierces par les conditions d'Anthropic.

## Décision

Option A, imposée par le cahier des charges.

## Conséquences

- La CLI est installée dès l'étape 1 dans l'image commune (voir décision 0008).
- Aucun bouton « Se connecter avec Claude », aucun identifiant claude.ai en base.
- À retenir pour l'étape 5 : en mode `-p`, la CLI utilise `ANTHROPIC_API_KEY` en priorité quand elle est présente. Le pilote `claude_code` devra donc la retirer de l'environnement de la CLI, sinon la clé d'API passerait devant le jeton d'abonnement.
- Étape 5 : appel de la CLI détaillé dans la décision 0054.
- Retour en arrière facile : basculer le pilote sur `anthropic_api` dans les paramètres.
