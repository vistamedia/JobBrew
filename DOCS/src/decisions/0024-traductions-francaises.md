# 0024 — Traductions françaises de Laravel

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

L'interface est en français. Filament fournit ses propres traductions, mais les messages de Laravel (validation, authentification, pagination) n'existent qu'en anglais dans le squelette.

## Options étudiées

### A. Laravel Lang, en dépendance de développement, fichiers publiés dans `lang/fr` (retenue)

`laravel-lang/lang` et `laravel-lang/publisher`, puis `php artisan lang:add fr`.

- Avantages : traductions maintenues par la communauté ; les fichiers publiés sont versionnés et l'application n'en dépend pas en production.
- Inconvénients : deux paquets de développement de plus.

### B. `laravel-lang/common`

- Avantages : une seule dépendance.
- Inconvénients : il tire une douzaine de sous-paquets inutiles ici (modèles, routes, kits).

### C. Traduire les fichiers à la main

- Avantages : aucune dépendance.
- Inconvénients : long, et à refaire à chaque nouvelle version de Laravel.

## Décision

Option A. Locale `fr`, repli en anglais, données factices en `fr_FR`.

## Conséquences

Retour en arrière facile.
