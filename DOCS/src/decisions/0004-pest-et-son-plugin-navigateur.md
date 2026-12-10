# 0004 — Pest et son plugin navigateur pour les tests Playwright

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : validée (cahier des charges)

## Contexte

Chaque écran et chaque parcours doit être testé dans un vrai navigateur piloté par Playwright, sans appel réseau réel.

## Options étudiées

### A. Pest et son plugin navigateur (retenue)

Le plugin pilote Playwright depuis les tests PHP.

- Avantages : une seule pile de tests, en PHP. Mêmes fabriques de données, même base de test et mêmes faux objets de Laravel (faux client d'IA, faux webhooks n8n) que les tests unitaires. Vérification des erreurs JavaScript intégrée.
- Inconvénients : plugin plus jeune que Playwright en TypeScript ; Node et Playwright restent nécessaires dans l'image.

### B. Playwright en TypeScript (`@playwright/test`)

- Avantages : outil de référence, débogage très riche.
- Inconvénients : second langage ; données de test préparées par un autre chemin ; pas d'accès aux faux objets de Laravel.

### C. Laravel Dusk

- Avantages : intégré à Laravel.
- Inconvénients : ChromeDriver, plus lent, moins actif que Playwright.

## Décision

Option A, imposée par le cahier des charges.

## Conséquences

- Node LTS et le Chromium de Playwright sont installés dans l'image de développement (voir décision 0006).
- Retour en arrière coûteux après quelques étapes : il faudrait réécrire tous les tests navigateur.
