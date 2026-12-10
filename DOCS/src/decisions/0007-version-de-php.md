# 0007 — Version de PHP : 8.5

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le cahier des charges demande PHP 8.3 ou plus.

## Options étudiées

### A. PHP 8.5 (retenue)

- Avantages : dernière version stable (sortie en novembre 2025), maintenue le plus longtemps.
- Inconvénients : si une dépendance ne l'accepte pas encore, il faut redescendre.

### B. PHP 8.4

- Avantages : plus éprouvée.
- Inconvénients : support actif terminé fin 2026, sécurité seulement ensuite.

### C. PHP 8.3, le minimum du cahier

- Inconvénients : déjà en support de sécurité seulement.

## Décision

Option A : PHP 8.5.13. Toutes les dépendances l'acceptent (Laravel 13, Filament 5, Pest 5) ; le repli sur 8.4 n'a pas été nécessaire.

## Conséquences

- `composer.json` exige PHP 8.5 ou plus.
- Retour en arrière facile : une ligne du Dockerfile et une de `composer.json`.
