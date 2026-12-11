# 0062 — Journal et file d'envoi des notifications

- **Date** : 2026-12-11
- **Étape** : 6 — Notifications
- **Statut** : proposée

## Contexte

Une notification ne doit partir qu'une fois (une alerte par offre, un résumé par passage), attendre pendant la plage silencieuse, survivre à un n8n arrêté, et laisser une trace : Emmanuel doit pouvoir vérifier qu'une offre « Oui » a bien été signalée. Les envois partent de tâches en file, qui peuvent être rejouées.

## Options étudiées

### A. Une table `outgoing_notifications`, clé unique, envoi en file (retenue)

- Une ligne par notification : type (alerte, résumé, relances, limite de l'IA, essai), **clé unique** (`offer_alert:12`, `run_summary:45`, `follow_ups:2026-12-11`, `ai_limit:daily_cap:2026-12-11`…), offre ou passage concerné, titre, message structuré (lignes, offres, liens), canaux, statut, résultat de chaque canal, nombre d'essais, erreur, date d'envoi.
- Une notification déjà créée pour la même clé n'est jamais recréée : rejouer une tâche ne renvoie rien.
- Statuts : « À envoyer », « En attente » (plage silencieuse), « Envoyée », « Envoyée en partie » (un canal a échoué), « Échec ».
- Envoi par la tâche `SendNotification`, sur la file `default`, traitée avant les analyses de la file `ai` : une alerte part dès la fin de l'analyse qui l'a créée. n8n injoignable : trois essais (après 30 secondes, puis 2 minutes), puis la commande planifiée `notifications:process` réessaie toutes les 5 minutes pendant 24 heures, puis « Échec ».
- Un canal en échec quand n8n a répondu (SMTP mal réglé, chat id faux) n'est pas réessayé seul : le réessai renverrait aussi sur les canaux réussis. « Renvoyer », dans le journal, ne renvoie que sur les canaux en échec.
- Les canaux sont lus dans « Paramètres » au moment de l'envoi : une alerte retenue la nuit part le matin sur les canaux choisis alors.

- Avantages : aucun doublon par construction ; rien ne se perd si n8n est arrêté ; tout envoi est vérifiable, canal par canal.
- Inconvénients : une table de plus et une commande planifiée.

### B. Notifications de Laravel (`Notification`) et table `notifications` standard

- Avantages : mécanisme connu.
- Inconvénients : pensé pour des canaux envoyés par Laravel ; la table standard sert aussi aux notifications de Filament, source de confusion ; pas de clé anti-doublon.

### C. Envoi direct, sans trace, depuis l'analyse

- Avantages : le plus simple.
- Inconvénients : une tâche rejouée renvoie l'alerte ; un n8n arrêté la perd ; rien à vérifier.

## Décision

Option A. Le nom `outgoing_notifications` évite la table `notifications` de Laravel et de Filament.

## Conséquences

- Migration : table `outgoing_notifications`, colonne `runs.summarized_at` (décision 0063), réglages par défaut des notifications.
- Les tests remplacent le transport vers n8n par un faux (`tests/TestCase.php`), et `phpunit.xml` vide `N8N_WEBHOOK_SECRET` : aucun test ne peut joindre le vrai n8n.
- Retour en arrière facile.
