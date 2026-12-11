# 0050 — Workflows n8n : structure, import au démarrage, identifiants

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : proposée

## Contexte

Le cahier demande des workflows exportés en JSON dans `n8n/workflows/`, sans identifiants, importés au premier démarrage, et des identifiants France Travail et Google chiffrés dans n8n. n8n 3.5.6 a deux particularités, constatées sur un n8n jetable : la CLI refuse d'importer un identifiant tant que n8n n'a pas démarré une fois (sa clé de chiffrement est créée au premier démarrage), et l'option d'activation à l'import n'existe qu'en mode « queue » : il faut publier le workflow ensuite.

## Options étudiées

### A. Script de démarrage du conteneur n8n et CLI (retenue)

`docker/n8n/init.sh` s'exécute avant n8n :

1. au tout premier démarrage, lance n8n une fois, attend qu'il réponde, l'arrête ;
2. crée les identifiants internes depuis `.env` (« API JobBrew (Laravel) » : jeton Bearer `N8N_API_TOKEN` ; « Secret des webhooks JobBrew » : `N8N_WEBHOOK_SECRET`), de nouveau à chaque changement d'un des deux secrets ;
3. crée une fois l'identifiant « Gmail (JobBrew) », vide, qu'Emmanuel complète dans l'éditeur ; il n'est jamais écrasé ;
4. importe les workflows au premier démarrage et chaque fois que leurs fichiers changent, puis publie « JobBrew — Passage ».

Les secrets ne passent que par un fichier temporaire du conteneur, supprimé aussitôt. Les workflows référencent les identifiants par des numéros fixes.

Le workflow « JobBrew — Passage » a deux déclencheurs (toutes les 30 minutes, webhook `run-now`) et trois branches exécutées dans l'ordre : robot France Travail (boucle « pages à lire »), alertes Gmail, bilan. « JobBrew — Erreur de passage » ferme le passage en échec si le workflow s'arrête sur une erreur.

- Avantages : `make up` suffit ; les secrets restent dans `.env` et dans la base chiffrée de n8n ; un workflow modifié dans le dépôt arrive au redémarrage suivant.
- Inconvénients : une modification faite dans l'éditeur de n8n est remplacée quand le fichier du dépôt change ; il faut la reporter dans le dépôt (téléchargement du workflow depuis l'éditeur).

### B. Import par l'API publique de n8n

- Avantages : pas de démarrage à blanc.
- Inconvénients : une clé d'API à créer à la main dans l'éditeur avant tout import.

### C. Import à la main par Emmanuel

- Avantages : rien à automatiser.
- Inconvénients : contraire au cahier (« importés au premier démarrage »).

### D. Secrets lus par `$env` dans les expressions

- Avantages : pas d'identifiants internes.
- Inconvénients : n8n bloque `$env` par défaut ; l'ouvrir exposerait aussi la clé de chiffrement aux expressions.

## Décision

Option A. Les identifiants France Travail ne sont pas créés : l'API n'est plus proposée (décision 0045). Ils s'ajouteront avec la branche API si l'accès revient.

## Conséquences

- Les variables `N8N_API_TOKEN` et `N8N_WEBHOOK_SECRET` passent au conteneur n8n sous d'autres noms (`JOBBREW_…`), pour ne pas entrer en conflit avec les réglages de n8n.
- Un test vérifie que les workflows ne contiennent aucun identifiant et n'appellent que des routes de l'API.
- Correction du 11/12/2026 (étape 5), révélée par la vérification depuis un clone neuf : le premier démarrage de n8n était arrêté dès que `/healthz` répondait, avant la création de sa clé de chiffrement des données, et sur le port 5679, celui de son « task broker ». Il tourne désormais sur le port 5690 jusqu'à la fin de son démarrage (« Editor is now accessible », 60 secondes au plus après `/healthz`) ; si l'import des identifiants échoue malgré tout, le premier démarrage est refait au démarrage suivant du conteneur.
- Retour en arrière moyen : retirer le script et importer à la main.
