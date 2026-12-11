# 0069 — Suivi des candidatures : statuts, dates et historique

- **Date** : 2026-12-11
- **Étape** : 7 — Dossier de réponse et suivi
- **Statut** : proposée

## Contexte

Le cahier : sept statuts (à valider, validée, envoyée, relancée, entretien, refus, abandonnée) ; « Marquer envoyée enregistre la date d'envoi et calcule la relance à 10 jours. Rien n'est envoyé par l'application » ; `follow_up_at` « modifiable » ; un export CSV des démarches (date, entreprise, poste, lien, source, statut) qui sert de justificatif pour France Travail, et dont « l'export liste toutes les démarches ». `applications` ne garde que la date d'envoi : une relance ou un entretien n'aurait pas de date.

## Options étudiées

### A. Statut et dates sur la candidature, plus un historique de chaque changement (retenue)

- Table `application_events` : un événement par changement de statut, avec sa date (réglable : on note souvent une relance le lendemain) et une note facultative. La création de la candidature (« À valider ») est le premier événement.
- `ApplicationTracker` fait tous les changements :
  - **Valider** : statut « Validée », `validated_at`, version du CV retenue (la recommandation du dossier par défaut). Refusé si la lettre choisie contient un terme interdit.
  - **Marquer envoyée** : date d'envoi (maintenant par défaut, modifiable) et date de relance, calculée avec `tracking.follow_up_days` du profil (10 par défaut), modifiable. La fenêtre le redit : JobBrew n'envoie rien.
  - **Changer de statut** : n'importe quel statut, à une date donnée ; « Envoyée » passe par les mêmes dates. Revenir en arrière est permis (correction d'une erreur) ; l'historique garde tout.
- Les relances du matin (décision 0063) ne listent que les candidatures « Envoyée » : « Relancée », « Entretien », « Refus » ou « Abandonnée » les arrêtent, sans autre réglage.
- La migration crée l'historique des candidatures déjà en base : leur création, et leur envoi s'il est daté.

- Avantages : chaque démarche a sa date, ce qu'attend le justificatif ; on voit l'histoire d'une candidature ; aucune donnée remplacée.
- Inconvénients : une table hors du cahier.

### B. Seulement les colonnes du cahier

- Avantages : schéma du cahier, rien de plus.
- Inconvénients : une relance ou un entretien n'a pas de date ; l'export ne peut donner qu'une ligne par candidature, à la date d'envoi.

### C. Colonnes de date par statut sur `applications` (`followed_up_at`, `interview_at`…)

- Avantages : lecture simple.
- Inconvénients : une seule date par statut (deux relances, deux entretiens ?) ; un retour en arrière efface l'information.

## Décision

Option A.

## Conséquences

- Les candidatures de la démonstration ont leur historique (dont une envoyée, relancée puis refusée).
- Retour en arrière moyen : l'export devrait revenir à une ligne par candidature.
