# 0001 — n8n pour les échanges, Laravel pour la logique

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : validée (cahier des charges)

## Contexte

L'application doit se réveiller plusieurs fois par jour, interroger l'API France Travail, lire un libellé Gmail et envoyer des notifications. Elle doit aussi appliquer des règles métier (dédoublonnage, filtres, verdicts) et appeler l'IA. Il faut décider quel outil fait quoi.

## Options étudiées

### A. n8n pour les échanges avec l'extérieur, Laravel pour la logique (retenue)

- Avantages : les connexions OAuth (Google, France Travail) et les canaux de notification se règlent dans n8n sans code. Laravel garde les données, les règles et les appels à l'IA, testables avec Pest. Les horaires se changent dans Filament sans toucher aux workflows.
- Inconvénients : deux outils à faire tourner et à faire dialoguer (API authentifiée dans les deux sens). Une partie du comportement vit dans des workflows JSON, moins faciles à relire que du PHP.

### B. Tout dans Laravel

- Avantages : un seul outil, tout est testable en PHP.
- Inconvénients : il faut coder et maintenir l'OAuth Google, le client Gmail, le jeton France Travail et chaque canal de notification.

### C. Tout dans n8n

- Avantages : aucun code PHP pour la collecte.
- Inconvénients : règles métier, conservation intégrale et dossiers de réponse difficiles à tester et à versionner ; pas de back-office.

## Décision

Option A, imposée par le cahier des charges (section « Architecture et déploiement Docker »).

## Conséquences

- Petite API JSON entre les deux : jeton `Bearer` de n8n vers Laravel, en-tête secret de Laravel vers n8n ; chaque appel peut être rejoué sans doublon.
- Workflows exportés en JSON dans `n8n/workflows/`, sans identifiants.
- Retour en arrière coûteux : il faudrait réécrire la collecte et les notifications dans Laravel (étapes 4 et 6).
