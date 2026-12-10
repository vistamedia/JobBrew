# 0025 — Réglages de n8n

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

n8n tourne dans son image officielle (version 3.5.6), avec sa base SQLite sur le volume `n8n_data`, et n'est accessible que sur `127.0.0.1:8461`. Plusieurs réglages par défaut ne conviennent pas à un outil personnel en local.

## Options étudiées

### A. Réglages adaptés à un usage local et privé (retenue)

- Télémétrie, personnalisation et annonces de nouvelles versions désactivées : n8n n'envoie rien à son éditeur.
- Cookie de session sans l'attribut « secure », car l'accès se fait en HTTP sur `127.0.0.1`.
- Clé de chiffrement fournie par `.env` (`N8N_ENCRYPTION_KEY`), générée au premier `make up`.
- Compte propriétaire créé par Emmanuel à la première visite.

- Avantages : aucune donnée d'usage ne sort ; la clé de chiffrement est connue et sauvegardable.
- Inconvénients : le compte propriétaire demande une action manuelle après l'installation.

### B. Réglages par défaut

- Avantages : rien à configurer.
- Inconvénients : télémétrie active ; en HTTP, le cookie « secure » peut empêcher la connexion ; clé de chiffrement générée par n8n dans son volume, donc absente de `.env`.

### C. Proxy HTTPS local devant n8n

- Avantages : cookie « secure » conservé.
- Inconvénients : certificat local à gérer, pour un service qui n'écoute que sur `127.0.0.1`.

## Décision

Option A.

## Conséquences

- Le guide d'installation explique la création du compte propriétaire.
- Retour en arrière facile.
