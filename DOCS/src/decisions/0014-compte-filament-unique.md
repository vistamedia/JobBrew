# 0014 — Compte Filament unique créé par `make user`

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le cahier des charges prévoit un compte Filament unique avec un mot de passe fort.

## Options étudiées

### A. Compte créé ou réinitialisé par `make user` (retenue)

Commande interactive ; ni page d'inscription ni « mot de passe oublié ».

- Avantages : aucun mot de passe en clair sur le disque ; le même geste sert à réinitialiser le mot de passe.
- Inconvénients : une commande à lancer après le premier `make up`.

### B. E-mail et mot de passe dans `.env`, compte créé au démarrage

- Avantages : aucune commande à lancer.
- Inconvénients : mot de passe en clair dans un fichier.

### C. Inscription ouverte, puis fermée

- Inconvénients : pendant un moment, n'importe qui ayant accès à la machine peut créer un compte.

## Décision

Option A. « Mot de passe oublié » n'aurait pas d'intérêt : les e-mails de Laravel partent dans Mailpit.

## Conséquences

Retour en arrière facile.
