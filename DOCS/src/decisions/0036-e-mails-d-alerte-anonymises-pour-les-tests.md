# 0036 — E-mails d'alerte réels gardés privés, copies anonymisées versionnées

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : validée par Emmanuel

## Contexte

Le cahier demande d'écrire les analyseurs d'alertes à partir d'un ou deux e-mails réels (`.eml`), rangés dans `tests/fixtures/emails/`, avec les tests écrits d'abord. Ces e-mails contiennent des offres réelles, l'adresse d'Emmanuel, son profil LinkedIn et des jetons de suivi. Or le dépôt sera public, et une règle absolue interdit d'y mettre des offres réelles.

Le connecteur Gmail de la session a donné les trois e-mails du libellé « Offres » (une alerte LinkedIn, une alerte Free-Work, une newsletter Free-Work) au format MIME brut complet.

## Options étudiées

### A. Copies anonymisées en entier, versionnées (retenue)

Les `.eml` réels restent dans `tests/fixtures/emails/private/`, ignoré par Git. Un script privé, rangé au même endroit, en tire des copies où sont remplacés : l'adresse, le nom, le titre et le lien du profil, les jetons de suivi et de désinscription, les identifiants, les en-têtes de transport et de signature, les logos (image vide), et toutes les données d'offre (intitulé, entreprise, lieu, salaire, lien). La structure MIME et HTML reste celle des vrais e-mails. Les offres fictives sont choisies pour faire jouer chaque filtre.

- Avantages : aucune donnée réelle dans le dépôt ; les tests tournent partout, intégration continue comprise ; le format reste fidèle.
- Inconvénients : la table de correspondance et le script restent hors du dépôt ; une nouvelle variante d'e-mail demande de relancer le script.

### B. Remplacer seulement l'adresse, les liens de suivi et les entreprises

- Avantages : plus fidèle encore.
- Inconvénients : les intitulés, lieux et extraits réels restent : ce sont encore des offres réelles.

### C. Ne rien versionner

- Avantages : aucun risque.
- Inconvénients : les tests des analyseurs sont sautés dans un clone et dans l'intégration continue ; la vitrine perd une partie de ses tests.

## Décision

Option A, choisie par Emmanuel le 10/12/2026. Le script vérifie à la fin qu'aucune valeur réelle connue ne reste dans les copies.

## Conséquences

- `tests/fixtures/emails/` contient trois copies : `linkedin-job-alert.eml`, `freework-job-alert.eml`, `freework-newsletter.eml`.
- Un test supplémentaire tourne sur les `.eml` réels quand le dossier privé existe, et vérifie que l'analyseur y trouve autant d'offres que dans la copie.
- Retour en arrière facile : supprimer les copies.
