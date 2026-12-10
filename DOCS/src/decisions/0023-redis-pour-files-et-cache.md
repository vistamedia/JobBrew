# 0023 — Redis pour les files et le cache, tables MySQL inutiles retirées

- **Date** : 2026-12-10
- **Étape** : 1 — Socle Docker
- **Statut** : proposée

## Contexte

Le cahier des charges confie les files d'attente et le cache à Redis. Le squelette de Laravel crée pourtant en base les tables `cache`, `cache_locks`, `jobs` et `password_reset_tokens`, que JobBrew n'utiliserait pas : il n'y a pas de réinitialisation de mot de passe (décision 0014).

## Options étudiées

### A. Redis pour les files et le cache, avec journal sur disque ; MySQL pour le reste (retenue)

Redis tourne avec son journal (`appendonly`) sur le volume `redis_data`. MySQL garde `sessions`, `job_batches` et `failed_jobs`. Les quatre tables inutiles ne sont pas créées.

- Avantages : le schéma documenté ne contient que des tables utiles ; les tâches en attente survivent à un redémarrage ; les tâches en échec restent consultables en base.
- Inconvénients : un troisième volume Docker.

### B. Garder les migrations par défaut

- Avantages : aucun écart avec Laravel.
- Inconvénients : quatre tables vides dans le document 03, qui prêtent à confusion.

### C. Redis sans persistance

- Avantages : plus simple.
- Inconvénients : une analyse ou une notification en attente serait perdue si Redis redémarre.

## Décision

Option A. Les sessions restent en base : elles survivent ainsi à un redémarrage de Redis.

## Conséquences

Retour en arrière facile : remettre les migrations par défaut.
