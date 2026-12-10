# 0047 — Bilan et compteurs des passages

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : proposée

## Contexte

`POST /api/runs/{id}/finish` enregistre le bilan d'un passage : compteurs par source (reçues, nouvelles, doublons, filtrées), erreurs, statut (réussi, partiel, échec). Mais Laravel traite les offres en file d'attente, souvent après la fin du passage côté n8n, et une requête rejouée ne doit rien compter deux fois.

## Options étudiées

### A. Laravel compte à partir de ce que le passage a reçu (retenue)

- Chaque réponse France Travail (`offer_payloads.outcome`) et chaque e-mail (`alert_emails.outcomes`) garde l'issue de son traitement : créée, filtrée, doublon, republiée, revue, hors recherche.
- `runs.counts` est recalculé depuis ces lignes à chaque élément traité et à la fin du passage : `sources` (par source : reçues, nouvelles, dont filtrées, déjà connues, dont republiées, hors recherche, en attente), `emails`, `robot` (pages, offres listées, fiches lues…, tenu par le robot), `n8n` (ce que n8n a compté lui-même).
- Statut : échec si n8n le dit, ou s'il y a des erreurs et rien de reçu ; partiel s'il y a des erreurs ; réussi sinon. Seul un passage réussi avance le début de la recherche suivante.
- Un bilan reçu deux fois ne change rien. Si le workflow s'arrête sur une erreur, le workflow d'erreur de n8n appelle `POST /api/runs/abort`, qui ferme aussitôt le passage de cette exécution en échec.

- Avantages : compteurs justes même quand la file traite après le bilan, ou quand une requête est rejouée ; l'écran « Passages » se met à jour seul.
- Inconvénients : deux colonnes de plus (`outcome`, `outcomes`) et un recalcul par élément traité, peu coûteux au volume attendu.

### B. n8n compte et envoie les compteurs avec le bilan

- Avantages : aucun calcul côté Laravel.
- Inconvénients : n8n ne sait pas si une offre est nouvelle, en doublon ou filtrée : c'est Laravel qui le décide, après le bilan.

### C. Compteurs incrémentés par les tâches

- Avantages : pas de recalcul.
- Inconvénients : une tâche rejouée compte deux fois ; un oubli ne se rattrape pas.

## Décision

Option A. Un passage est aussi « partiel » quand le robot atteint son plafond de requêtes : la suite de la recherche sera lue au passage suivant.

## Conséquences

- `RunCounts`, `RunFinisher` et le point d'accès `runs/abort`, ajouté au cahier.
- Retour en arrière facile.
