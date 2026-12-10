# 0048 — Lancement manuel et rattrapage

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : proposée

## Contexte

Le bouton « Lancer un passage » et le rattrapage au démarrage du conteneur `scheduler` passent par le webhook `run-now` de n8n, protégé par l'en-tête `N8N_WEBHOOK_SECRET`. Le cahier dit : « si le dernier passage réussi date de plus de 2 heures, Laravel déclenche aussitôt un passage ». Restaient à préciser : ce que répond le webhook, la relance d'un passage en échec, et le moment du rattrapage, n8n pouvant démarrer après le scheduler.

## Options étudiées

### A. Le webhook répond la décision de should-run ; rattrapage en tâche de fond au démarrage (retenue)

- Laravel envoie `{"trigger": "manual" | "catch_up", "retry_of": n}` avec l'en-tête `X-JobBrew-Secret`, vérifié par n8n (identifiant « Secret des webhooks JobBrew »).
- n8n appelle `should-run` avec ce déclencheur, répond aussitôt à Laravel avec la décision (numéro du passage, ou raison du refus), puis lit les sources. Filament affiche « Passage n° 12 lancé » ou la raison.
- « Relancer » crée un passage manuel lié au passage en échec (`retry_of_id`) ; il cherche depuis le dernier passage réussi.
- Au démarrage du conteneur `scheduler`, `php artisan runs:catch-up --wait=600` tourne en tâche de fond : si le dernier passage réussi a plus de 2 heures, ou s'il n'y en a aucun, il demande un passage de rattrapage, et réessaie toutes les 15 secondes pendant 10 minutes tant que n8n ne répond pas.
- Messages d'erreur clairs : n8n arrêté, workflow inactif, secret refusé, Laravel injoignable depuis n8n.

- Avantages : Emmanuel voit tout de suite si le passage part ; le scheduler démarre sans attendre n8n ; règle du cahier appliquée telle quelle.
- Inconvénients : un redémarrage de Docker un dimanche déclenche un passage si le dernier a plus de 2 heures.

### B. Laravel crée le passage, puis appelle le webhook avec son numéro

- Avantages : le numéro est connu avant l'appel.
- Inconvénients : deux chemins de création de passage, et un passage orphelin si n8n ne répond pas.

### C. Rattrapage seulement si un horaire a été manqué

- Avantages : pas de passage le dimanche.
- Inconvénients : s'écarte de la règle du cahier ; la décision planifiée de n8n fait déjà ce travail dans la demi-heure.

## Décision

Option A.

## Conséquences

- `N8nClient`, l'action Filament `RunNowAction`, la commande `runs:catch-up` et le script de démarrage du conteneur (`JOBBREW_CATCH_UP=0` le coupe).
- Les tests utilisent de faux webhooks (`Http::fake`).
- Retour en arrière facile.
