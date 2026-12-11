# 0072 — Plafond de jetons de sortie relevé, délai réel pour l'API

- **Date** : 2026-12-11
- **Étape** : 7 — Dossier de réponse et suivi
- **Statut** : proposée

## Contexte

À l'étape 5, `AI_MAX_TOKENS` valait 16 000 : assez pour une analyse. L'essai réel d'un dossier de réponse, le 11/12/2026 (Claude Opus 5.5 par l'abonnement, effort moyen, une offre « Peut-être » de la base d'Emmanuel), a produit 17 335 jetons de sortie, réflexion comprise, pour une réponse JSON d'environ 14 000 caractères : valide du premier coup, en 129 secondes. Avec le pilote `anthropic_api`, la même réponse aurait été coupée au plafond (« Réponse coupée »), puis redemandée trois fois en vain.

En vérifiant ce pilote, un second défaut est apparu : l'option `timeout` passée au client du SDK PHP n'a aucun effet, le SDK ne l'applique pas ; le délai se règle sur le client HTTP (Guzzle). Le délai de 300 secondes ne valait donc que pour la CLI, et un appel à l'API n'était arrêté que par le délai de la tâche (660 secondes).

## Options étudiées

### A. Plafond à 32 000 jetons pour tous les appels, délai posé sur le client HTTP (retenue)

- `AI_MAX_TOKENS` vaut 32 000 par défaut. Le plafond ne coûte rien en soi : seuls les jetons produits sont facturés. Une analyse en produit bien moins.
- Le pilote `anthropic_api` reçoit un client Guzzle avec `timeout` = `AI_TIMEOUT` (300 s).
- Sans streaming, la documentation d'Anthropic conseille de rester vers 16 000 jetons pour ne pas dépasser les délais HTTP. Au débit mesuré (environ 130 jetons par seconde), 32 000 jetons prennent environ 4 minutes : sous les 300 secondes.

- Avantages : deux lignes de configuration ; un dossier tient avec une marge de près de deux fois ; le délai annoncé vaut enfin pour les deux pilotes.
- Inconvénients : au-delà de 32 000, ou si le débit baisse, il faudra passer au streaming.

### B. Streaming pour le pilote `anthropic_api`, plafond à 64 000

- Avantages : c'est la recommandation d'Anthropic pour les longues réponses ; aucun délai HTTP sur la génération elle-même.
- Inconvénients : réécriture du pilote de l'étape 5 et de ses tests (réponses en flux simulées) pour un besoin que A couvre aujourd'hui.

### C. Plafond propre à chaque tâche (16 000 pour l'analyse, 32 000 pour le dossier)

- Avantages : chaque tâche a la marge qu'il lui faut.
- Inconvénients : un réglage de plus pour aucun gain : un plafond plus haut ne coûte rien.

## Décision

Option A. Le streaming (option B) devient la suite naturelle si un dossier approche un jour du plafond.

## Conséquences

- `config/jobbrew.php`, `.env.example` et le document 02 donnent 32 000.
- `AnthropicApiClient::client()` construit le client Guzzle avec le délai ; les tests, qui injectent leur propre transport, ne changent pas.
- Retour en arrière facile.
