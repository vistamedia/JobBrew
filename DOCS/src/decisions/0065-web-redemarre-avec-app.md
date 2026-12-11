# 0065 — nginx redémarré quand le conteneur app est recréé

- **Date** : 2026-12-11
- **Étape** : 6 — Notifications
- **Statut** : proposée

## Contexte

Pendant l'étape 6, l'essai sur une pile jetable a reconstruit l'image `jobbrew-app:local`, que la pile réelle partage. Le `make up` suivant (lancé par `make docs`) a recréé le conteneur `app`, qui a changé d'adresse sur le réseau Docker. nginx (`web`), qui résout `app` une seule fois à son démarrage, a continué d'appeler l'ancienne adresse : Filament répondait 502, et n8n n'aurait plus pu joindre l'API (`http://web/api`) au passage suivant. `web` était marqué « unhealthy » sans que rien ne le relance.

## Options étudiées

### A. `depends_on: app: restart: true` pour `web` (retenue)

- Avantages : une ligne ; Docker Compose redémarre nginx chaque fois qu'il recrée ou redémarre `app`.
- Inconvénients : ne couvre pas un `app` recréé hors de Compose (cas qui n'existe pas ici).

### B. Résolveur DNS de Docker dans nginx (`resolver 127.0.0.11` et adresse en variable)

- Avantages : nginx suit l'adresse de `app` sans redémarrer.
- Inconvénients : configuration nginx plus subtile (variable dans `fastcgi_pass`, durée de validité du cache DNS).

## Décision

Option A.

## Conséquences

- `docker-compose.yml` : `restart: true` sous `web.depends_on.app` (Docker Compose 2.17 ou plus récent).
- Retour en arrière facile.
