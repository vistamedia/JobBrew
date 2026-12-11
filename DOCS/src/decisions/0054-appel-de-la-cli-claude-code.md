# 0054 — Appel de la CLI Claude Code

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le cahier fixe le principe : « `claude -p`, sortie JSON, outils désactivés, une seule réponse ». Restait à choisir les options de la CLI 2.1.341 (relevées dans la [référence de la CLI](https://code.claude.com/docs/en/cli-reference) et la page [Run Claude Code programmatically](https://code.claude.com/docs/en/headless)) et la façon de lire la réponse. Sans précaution, `claude -p` charge le `CLAUDE.md`, les réglages, les hooks et les serveurs MCP du dossier où il tourne : ceux du projet JobBrew.

## Options étudiées

### A. Sortie structurée par schéma, dossier vide, rien de chargé (retenue)

```text
claude -p --output-format json --json-schema <schéma> --model <modèle> --effort <effort>
       --system-prompt-file <fichier> --tools "" --strict-mcp-config --disable-slash-commands
       --setting-sources "" --no-session-persistence --max-turns 5       (texte de l'offre sur l'entrée standard)
```

- La CLI tourne dans `storage/app/claude-code`, un dossier vide ignoré par Git. Le prompt système, qui contient le profil maître, passe par un fichier effacé aussitôt l'appel fini.
- `--tools ""` retire tous les outils intégrés : le modèle ne lit rien et n'exécute rien. La sortie structurée passe par l'outil `StructuredOutput` que la CLI ajoute elle-même ; elle peut redemander une réponse hors schéma, d'où `--max-turns 5`.
- Environnement : `CLAUDE_CODE_OAUTH_TOKEN` ; `ANTHROPIC_API_KEY` et `ANTHROPIC_AUTH_TOKEN` retirés ; `CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC=1` (ni télémétrie, ni rapport d'erreur, ni mise à jour) ; `CLAUDE_CODE_SKIP_PROMPT_HISTORY=1`.
- Lecture : le champ `structured_output` ; à défaut, l'objet JSON du champ `result`. `is_error` et `api_error` donnent l'erreur : `rate_limit` ou « usage limit » font attendre (décision 0057) ; `no_credential` renvoie au jeton. Jetons et coût estimé : `usage`, `modelUsage`, `total_cost_usd`.

- Avantages : la CLI ne voit que la requête ; schéma vérifié deux fois (par la CLI, puis par JobBrew) ; le même schéma sert à l'API.
- Inconvénients : un tour de plus pour l'outil de sortie structurée ; options à revoir si la CLI change (version figée, décision 0008).

### B. JSON demandé dans le prompt, sans `--json-schema`

- Avantages : une seule réponse texte, sans outil.
- Inconvénients : aucune contrainte côté modèle ; plus de réponses invalides.

### C. Mode `--bare`

- Avantages : démarrage plus rapide, rien de chargé.
- Inconvénients : n'utilise pas `CLAUDE_CODE_OAUTH_TOKEN`, donc pas l'abonnement.

## Décision

Option A. La documentation des options a été lue le 11/12/2026 ; leur présence dans la CLI de l'image a été vérifiée avec `claude --help`.

## Conséquences

- Les tests simulent la CLI (`Process::fake`) avec la sortie JSON relevée sur la CLI 2.1.341.
- Aucun appel réel n'a pu être fait pendant l'étape : `.env` n'a pas encore de jeton. `php artisan ai:check` fait le premier essai réel quand Emmanuel l'aura placé.
- Retour en arrière facile : `ClaudeCodeClient`.
