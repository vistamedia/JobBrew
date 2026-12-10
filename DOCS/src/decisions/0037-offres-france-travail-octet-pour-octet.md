# 0037 — Offres France Travail gardées octet pour octet, dans une table d'arrivée

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : proposée

## Contexte

Le cahier demande la réponse JSON brute de l'API pour chaque offre, et une ingestion qui enregistre les données brutes, répond tout de suite, puis traite en file d'attente. La décision 0033 range `offers.raw_payload` en texte. Deux difficultés restent :

- une recherche France Travail renvoie un seul document JSON pour toute une page d'offres : le décoder puis réencoder chaque offre changerait le texte (ordre des clés, écriture des nombres, échappements) ;
- avant traitement, il faut un endroit où ranger ce qui arrive. Une offre déjà connue (doublon, republication) doit aussi garder sa réponse.

## Options étudiées

### A. n8n transmet la réponse telle quelle dans un champ texte ; Laravel la découpe sans la décoder (retenue)

n8n reçoit le corps de la réponse en texte (format de réponse « Text » du nœud HTTP) et l'envoie dans `{"response": "..."}`. Laravel découpe la liste `resultats` avec un petit analyseur qui suit les chaînes et les crochets : chaque offre est un morceau exact de la réponse reçue. Chaque morceau va dans une nouvelle table `offer_payloads` (empreinte SHA-256 unique, lien vers l'offre et le passage), puis une tâche en file le traite.

- Avantages : octet pour octet ; rejouer la même réponse ne stocke rien de nouveau ; une offre mise à jour garde chacune de ses versions ; la validation et les réponses restent en JSON.
- Inconvénients : un analyseur JSON maison, d'environ cent lignes, couvert par ses tests.

### B. Corps brut de la requête (`Content-Type: application/json` envoyé tel quel)

- Avantages : aucune enveloppe.
- Inconvénients : le `run_id` doit passer dans l'adresse ; un FormRequest valide mal un corps qu'il ne doit pas décoder ; le découpage par offre reste nécessaire.

### C. n8n découpe la réponse et envoie un objet par offre

- Avantages : plus simple côté Laravel.
- Inconvénients : n8n décode puis réencode : ce n'est plus la réponse brute.

### D. Seulement `offers.raw_payload`, sans table d'arrivée

- Avantages : une table de moins.
- Inconvénients : rien où ranger la réponse avant traitement, ni celle d'un doublon ou d'une republication.

## Décision

Option A. `offers.raw_payload` reçoit le morceau qui a créé l'offre, ou complété une offre d'alerte ; `offer_payloads` les garde tous.

## Conséquences

- Le workflow n8n de l'étape 4 règle le nœud HTTP de France Travail en réponse texte et envoie ce texte sans le transformer.
- Une réponse vide (HTTP 204, aucun résultat) est acceptée et ne stocke rien.
- Retour en arrière moyen : la table et l'analyseur se retirent sans toucher aux offres.
