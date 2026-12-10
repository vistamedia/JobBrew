# 0046 — Horaires et décision de passer

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : proposée

## Contexte

Le cahier fixe : cinq horaires par défaut, du lundi au samedi, modifiables dans les paramètres ; n8n se réveille toutes les 30 minutes et demande à Laravel s'il doit passer (`GET /api/schedule/should-run`) ; Laravel répond oui « si un horaire est atteint depuis le dernier passage réussi » ; chaque passage reprend depuis le dernier passage réussi. Restaient à définir : la règle exacte, le cas d'un passage en échec, deux passages simultanés, un passage resté « en cours » après un arrêt de n8n, et le tout premier passage.

## Options étudiées

### A. Un essai par horaire, verrou, passages bloqués fermés après une heure (retenue)

- Horaires (`run_times`) et jours (`run_days`, numéros ISO, 1 = lundi) dans la table `settings`, modifiables dans « Paramètres ».
- Un passage planifié part si le dernier horaire atteint est postérieur au début du dernier passage réussi, et si aucun passage n'a commencé depuis cet horaire. Un passage en échec attend donc l'horaire suivant, ou une relance depuis l'écran « Passages ».
- Un passage manuel ou de rattrapage part tout de suite.
- Jamais deux passages à la fois (verrou, puis refus motivé). Un passage encore « en cours » au bout de 60 minutes est fermé en échec : n8n s'est arrêté sans envoyer de bilan.
- `since` vaut le début du dernier passage réussi ; un passage partiel ne l'avance pas. Sans passage réussi, le robot lit les offres des dernières 24 heures.
- La réponse donne `run`, `run_id`, `since`, `trigger` et une raison en français.

- Avantages : les horaires se changent sans toucher aux workflows ; aucune boucle de passages en échec toutes les 30 minutes ; un arrêt de deux jours est rattrapé, puisque la recherche repart du dernier passage réussi.
- Inconvénients : après un échec, il faut attendre l'horaire suivant ou relancer à la main.

### B. Retenter toutes les 30 minutes tant qu'aucun passage n'a réussi

- Avantages : lecture littérale de « depuis le dernier passage réussi ».
- Inconvénients : une panne durable (identifiant Gmail expiré, site modifié) crée 48 passages en échec par jour et autant de lectures du site.

### C. Horaires dans le déclencheur planifié de n8n

- Avantages : pas d'appel à Laravel pour décider.
- Inconvénients : changer un horaire oblige à modifier le workflow, ce que le cahier veut éviter.

## Décision

Option A.

## Conséquences

- `RunSchedule` (horaires) et `RunStarter` (décision, création du passage) portent la règle ; leurs tests couvrent le dimanche, le lundi matin, un horaire déjà tenté, le passage bloqué et l'arrêt de deux jours.
- Retour en arrière facile : la règle tient dans `RunStarter`.
