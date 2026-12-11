# 0055 — Pilote `anthropic_api` par le SDK PHP officiel

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le pilote `anthropic_api` appelle l'API Messages avec une clé facturée à l'usage. Il faut une bibliothèque, des réglages de requête, et la même forme de réponse que le pilote `claude_code`.

## Options étudiées

### A. SDK PHP officiel d'Anthropic, `anthropic-ai/sdk` 1.20 (retenue)

Appel `beta->messages->create` avec :

- la sortie structurée (`output_config.format`, type `json_schema`) et l'effort (`output_config.effort`) ;
- la mise en cache automatique du prompt (`cache_control`) : consignes et profil maître, identiques d'une offre à l'autre, coûtent ensuite 5 % du prix d'entrée avec Opus 5.5 ;
- le repli côté serveur (`fallbacks: "default"`, en-tête bêta `server-side-fallback-2026-07-01`) : si le modèle refuse pour une raison de politique d'usage, l'API rejoue la requête sur le modèle de repli choisi par Anthropic ; un modèle sans repli répond seul ;
- aucun paramètre `thinking` : les modèles actuels réfléchissent de façon adaptative, réglée par l'effort ;
- 16 000 jetons de sortie au plus, délai de 300 secondes, deux nouvelles tentatives par le SDK.

Erreurs : 429 et 529 font attendre (décision 0057) ; clé refusée, refus du modèle (`stop_reason` « refusal ») et réponse coupée (« max_tokens ») sont des échecs.

- Avantages : bibliothèque maintenue par Anthropic, à jour des paramètres récents (repli, sortie structurée) ; client HTTP remplaçable dans les tests.
- Inconvénients : une dépendance de plus, qui envoie la clé en `Authorization: Bearer`.

### B. Requêtes HTTP écrites à la main (`Http` de Laravel)

- Avantages : aucune dépendance ; `Http::fake` dans les tests.
- Inconvénients : il faudrait suivre soi-même les évolutions de l'API (en-têtes, versions, erreurs, nouvelles tentatives).

### C. Bibliothèque PHP non officielle

- Avantages : parfois plus simple.
- Inconvénients : retard sur l'API, maintenance incertaine.

## Décision

Option A, avec `opis/json-schema` pour vérifier les réponses des deux pilotes contre le même schéma (décision 0056).

## Conséquences

- Seule la clé de `.env` est utilisée : jamais un profil `ant` ni un jeton trouvé ailleurs sur la machine.
- Les tests passent par un faux client HTTP (PSR-18) et vérifient le corps de la requête.
- Retour en arrière facile : `AnthropicApiClient`.
