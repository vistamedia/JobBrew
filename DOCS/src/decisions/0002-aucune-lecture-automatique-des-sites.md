# 0002 — Aucune lecture automatique des sites d'offres

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : validée (cahier des charges) ; assouplie pour le seul site de France Travail par la décision 0045

## Contexte

Les offres de LinkedIn, Welcome to the Jungle et Free-Work seraient plus complètes si l'application lisait leurs pages. Leurs conditions d'utilisation l'interdisent : LinkedIn interdit toute collecte automatisée, et Free-Work limite sa licence à l'affichage pour la navigation (CGU, article 7).

## Options étudiées

### A. Sources autorisées seulement (retenue)

API France Travail, alertes e-mail du libellé Gmail « Offres », saisie manuelle.

- Avantages : respect des conditions d'utilisation, aucun risque pour les comptes d'Emmanuel.
- Inconvénients : une alerte e-mail ne donne qu'un extrait. Le texte complet vient de France Travail quand l'offre y est publiée, sinon Emmanuel le colle à la main.

### B. Lire automatiquement les pages des offres

Navigateur sans interface ou requêtes HTTP sur les liens des alertes.

- Avantages : texte complet sans effort.
- Inconvénients : contraire aux conditions d'utilisation, risque de suspension du compte LinkedIn, fragile à chaque changement de mise en page.

### C. Agrégateur tiers payant

- Avantages : davantage de sources.
- Inconvénients : coût, et la question des conditions d'utilisation se pose aussi chez l'agrégateur.

## Décision

Option A, imposée par le cahier des charges et règle absolue de `CLAUDE.md`.

## Conséquences

- Verdict provisoire « À compléter » pour les offres d'alerte, action « Coller l'offre complète » dans Filament, recherche ciblée sur France Travail.
- Le système n'ouvre jamais les liens des alertes ; il les garde tels quels.
- Retour en arrière exclu : c'est une règle absolue.
- Étape 4 : l'API France Travail n'étant plus proposée, Emmanuel a autorisé la lecture du site de France Travail, et de lui seul, par un robot transparent qui respecte robots.txt (décision 0045). LinkedIn, Welcome to the Jungle et Free-Work restent exclus.
