# 0058 — Déclenchement de l'analyse et file d'attente

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le cahier veut des appels « en file d'attente, avec délai maximum et nouvelle tentative », une analyse dès qu'une offre complète franchit les filtres, et « Relancer l'analyse » dans la liste et la fiche. Un appel peut durer plusieurs minutes, quand la normalisation d'une offre prend un instant.

## Options étudiées

### A. File `ai` séparée, après la file `default`, déclenchée par les filtres (retenue)

- `OfferIngestor::applyFilters` met une offre complète qui franchit les filtres « À analyser » et place la tâche `AnalyzeOffer` en file `ai`, après validation de la transaction. Une tâche par offre à la fois.
- Le conteneur `queue` traite `default` (ingestion) avant `ai` : un lot d'analyses ne retarde pas les offres suivantes. Délai : 660 secondes par tâche (deux appels de 300 secondes et une marge) ; `retry_after` de Redis porté à 900 secondes.
- Rien ne peut partir : l'offre reste « À analyser » avec la raison, sans échec ; `ai:process-pending` la reprend.
- Deux réponses invalides : « Analyse en échec » tout de suite. Erreur d'appel : trois essais (après 1, puis 5 minutes), puis « Analyse en échec ».
- Une analyse en échec n'est retentée seule que si un nouveau texte arrive ; sinon par « Relancer l'analyse ».
- « Relancer l'analyse » garde le verdict affiché jusqu'au nouveau. Elle n'existe que pour une offre complète, non filtrée, non écartée.
- Le passage recalcule ses compteurs après chaque analyse : verdicts des offres qu'il a créées (préparation du résumé de l'étape 6).

- Avantages : l'ingestion reste rapide ; une limite atteinte ne fait rien échouer ; les offres déjà en base (14 « À analyser » sur la base réelle) sont reprises par la commande planifiée.
- Inconvénients : un délai de quelques minutes entre l'arrivée de l'offre et son verdict.

### B. Analyse dans la tâche d'ingestion

- Avantages : une seule tâche.
- Inconvénients : un appel lent ou en échec bloque le traitement des offres suivantes et rejoue l'ingestion.

### C. Analyse planifiée seulement (toutes les 15 minutes)

- Avantages : simple.
- Inconvénients : jusqu'à 15 minutes de retard en plus pour les alertes de l'étape 6.

## Décision

Option A.

## Conséquences

- `docker-compose.yml` : `queue:work redis --queue=default,ai`.
- La migration met « À analyser » les offres complètes sans verdict.
- Retour en arrière facile.
