# 0053 — Règles d'Anthropic vérifiées, modèle et effort par défaut

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le cahier demande de vérifier au début de l'étape 5 les règles d'Anthropic sur l'usage des abonnements par la CLI (« elles ont changé plusieurs fois en 2026 ») et de choisir le modèle. Textes relevés le 11/12/2026 :

- [Legal and compliance](https://code.claude.com/docs/en/legal-and-compliance), section « Authentication and credential use » :
  - « OAuth authentication is intended exclusively for purchasers of Claude Free, Pro, Max, Ultra, Team, and Enterprise subscription plans and is designed to support ordinary use of Claude Code and other native Anthropic applications » ;
  - « Anthropic does not permit third-party developers to offer Claude.ai login into their own applications, or to route requests through Free, Pro, Max, or Ultra plan credentials on behalf of their users. Moreover, developers may not collect, store, or intermediate Claude.ai credentials or session tokens — sign-in to a Claude account must complete through Anthropic's own flow » ;
  - « Nor does it prevent an end user from signing in to the unmodified Claude Code binary with their own Claude subscription ».
- Même page, section « Acceptable use » : « Advertised usage limits for Pro, Max, and Ultra plans assume ordinary, individual usage of Claude Code and the Agent SDK. »
- [Authentication](https://code.claude.com/docs/en/authentication), « Generate a long-lived token » : `claude setup-token` donne un jeton d'un an, pour les offres Pro, Max, Ultra, Team ou Enterprise, à placer dans `CLAUDE_CODE_OAUTH_TOKEN` « for CI pipelines, scripts, or other environments where interactive browser login isn't available ». Ordre des identifiants : `ANTHROPIC_AUTH_TOKEN` et `ANTHROPIC_API_KEY` passent avant `CLAUDE_CODE_OAUTH_TOKEN` ; « In non-interactive mode (-p), the key is always used when present ». Le mode `--bare` ne lit pas `CLAUDE_CODE_OAUTH_TOKEN`.
- [Conditions grand public](https://www.anthropic.com/legal/consumer-terms) (en vigueur depuis le 8 octobre 2025), section 4 : les contenus peuvent servir à entraîner les modèles « unless you opt out of training through your account settings ».
- [Modèles](https://platform.claude.com/docs/en/about-claude/models/overview) et [tarifs](https://platform.claude.com/docs/en/about-claude/pricing) : Claude Opus 5.5 (`claude-opus-5-5`, 4 $ et 20 $ par million de jetons en entrée et en sortie, effort `medium` par défaut, réflexion adaptative toujours active) est le modèle conseillé « for most workloads » ; Sonnet 5.5 (2 $ et 10 $), Haiku 5.5 (0,10 $ et 0,50 $), Fable 5.2 (8 $ et 40 $). La page des tarifs rappelle aussi que les offres Max, Ultra et Team donnent des crédits d'API mensuels.

## Options étudiées

### A. Garder le pilote `claude_code` de la décision 0003, Claude Opus 5.5 en effort moyen (retenue)

L'usage de JobBrew entre dans ce que les textes autorisent : Emmanuel est à la fois l'auteur et le seul utilisateur, il se connecte lui-même par le parcours d'Anthropic (`claude setup-token`), la CLI est la version officielle non modifiée, et la consommation est la sienne, individuelle. JobBrew ne propose aucune connexion claude.ai et ne garde aucun identifiant en base. Le jeton est lu dans `.env` et passé à la CLI, sur l'ordinateur d'Emmanuel.

- Avantages : conforme au cahier ; aucun coût en plus de l'abonnement ; Opus 5.5 est le modèle conseillé et coûte moins que Opus 5 ; l'effort moyen est sa valeur par défaut.
- Inconvénients : la limite d'usage de l'abonnement est partagée avec l'usage habituel d'Emmanuel, d'où le plafond d'appels par jour (décision 0057). Le README doit continuer de dire que toute autre personne prend une clé d'API.

### B. Basculer sur l'API seule

- Avantages : aucune question sur l'usage de l'abonnement ; coût exact.
- Inconvénients : contredit le cahier ; facturé en plus de l'abonnement.

### C. Modèle par défaut moins cher (Sonnet 5.5 ou Haiku 5.5)

- Avantages : deux à quarante fois moins cher avec l'API ; plus rapide.
- Inconvénients : la qualité de l'analyse (niveaux, écarts, verdict) compte plus que le coût, faible au volume attendu. Le choix reste ouvert dans « Paramètres ».

## Décision

Option A. Le modèle et l'effort se changent dans « Paramètres » : Opus 5.5, Sonnet 5.5, Haiku 5.5 ou Fable 5.2 ; effort faible, moyen ou élevé.

## Conséquences

- Le pilote `claude_code` retire `ANTHROPIC_API_KEY` et `ANTHROPIC_AUTH_TOKEN` de l'environnement de la CLI et n'utilise pas `--bare` (décision 0054).
- Le guide d'installation rappelle de désactiver « Aidez à améliorer Claude » dans claude.ai, condition de la phrase de PRIVACY.md sur l'entraînement avec le pilote `claude_code`.
- Les prix sont recopiés dans `config/jobbrew.php` avec leur date de lecture : à revoir si Anthropic les change.
- Retour en arrière facile : un réglage.
