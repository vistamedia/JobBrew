# 0051 — Accès à Gmail : nœud Gmail, une seule portée

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : proposée

## Contexte

Le cahier veut le nœud Gmail de n8n (OAuth Google) et un accès limité « à la lecture et au libellé des e-mails du libellé « Offres » ». L'identifiant Gmail de n8n demande par défaut six portées, dont `https://mail.google.com/` (accès complet, suppression comprise). Google n'a pas de portée « lire et poser un libellé » : poser un libellé sur un message demande `gmail.modify`.

## Options étudiées

### A. Nœud Gmail avec la seule portée `gmail.modify` (retenue)

L'identifiant « Gmail (JobBrew) » est créé avec l'option « Custom Scopes » et la portée `https://www.googleapis.com/auth/gmail.modify`. Le workflow lit les libellés, les e-mails de « Offres » sans « Offres/traité » (lus ou non, `readStatus: both`), et pose « Offres/traité » après une réponse 2xx de Laravel. Il n'envoie, ne supprime et ne modifie rien d'autre.

L'application OAuth de Google Cloud est passée « En production » sans validation : en mode « Test », Google coupe l'autorisation au bout de 7 jours.

- Avantages : la plus petite portée qui permet le libellé ; le nœud Gmail décode les e-mails (en-têtes, HTML, texte).
- Inconvénients : `gmail.modify` permettrait techniquement d'envoyer ou de mettre à la corbeille ; c'est le workflow qui s'en abstient. Google affiche « application non validée » à l'autorisation.

### B. Portées par défaut du nœud Gmail

- Avantages : rien à régler.
- Inconvénients : accès complet à la boîte, contraire au cahier.

### C. `gmail.readonly` seule

- Avantages : lecture seule.
- Inconvénients : impossible de poser « Offres/traité » ; il faudrait retenir les e-mails lus dans Laravel, et Emmanuel ne verrait plus dans Gmail ce qui a été traité.

## Décision

Option A.

## Conséquences

- Le guide d'installation détaille la création du client OAuth (URI de redirection `http://127.0.0.1:8461/rest/oauth2-credential/callback`) et la connexion dans n8n.
- Retour en arrière facile : changer la portée de l'identifiant.

## Complément du 2026-12-11 : écran de consentement

Pour publier l'application « En production », Google demande une page d'accueil, des règles de confidentialité et un domaine autorisé. Emmanuel a choisi le dépôt public GitHub : page d'accueil `https://github.com/vistamedia/JobBrew` (le README), règles de confidentialité `PRIVACY.md` sur la branche `main`, domaine autorisé `github.com`. Ces deux fichiers ne doivent être ni renommés ni supprimés, et le dépôt doit rester public. `PRIVACY.md` décrit exactement ce que fait le workflow : lecture de « Offres », pose de « Offres/traité », rien d'autre ; il mentionne aussi l'envoi du texte des offres à Claude (étape 5).

Autre possibilité écartée : une page hébergée ailleurs (GitHub Pages, site personnel), qui serait une adresse de plus à tenir à jour sans rien apporter à un outil à un seul utilisateur.
