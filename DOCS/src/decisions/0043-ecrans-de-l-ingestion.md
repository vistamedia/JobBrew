# 0043 — Écrans livrés avec l'ingestion

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : proposée

## Contexte

Le plan de livraison ne nomme pas d'écran pour l'étape 3. Mais l'ingestion n'est vérifiable qu'avec la liste des offres et leur fiche, la saisie manuelle fait partie des sources, et « Coller l'offre complète » est la seule façon de compléter une alerte absente de France Travail.

## Options étudiées

### A. Livrer les écrans de la veille dès l'étape 3 (retenue)

- « Offres » : liste triée par date puis score, filtres verdict, statut de candidature, source, période, offres recyclées et écartées ; actions ouvrir, coller l'offre complète, écarter, restaurer.
- Fiche offre, en lecture : verdict et raison, détails, texte intégral et ses versions, apparitions, e-mail d'origine ou réponse de France Travail.
- « Saisir une offre » : lien, intitulé, entreprise, lieu, contrat, texte ; l'offre suit le même traitement que les autres sources (une offre déjà connue reçoit le texte et une apparition).
- « E-mails d'alerte », en lecture : comment chaque e-mail a été lu, les offres qui en sont tirées, le texte, le code HTML et les en-têtes.
- « Paramètres » : les trois seuils de la décision 0040, en attendant les réglages des étapes 4 à 6.

- Avantages : chaque étape de l'ingestion se voit et se teste dans un vrai navigateur ; les captures du guide montrent la veille.
- Inconvénients : des écrans qui s'enrichiront aux étapes 5 (tableau des écarts, relancer l'analyse) et 7 (dossier de réponse).

### B. Attendre les étapes suivantes

- Avantages : écrans complets d'un coup.
- Inconvénients : une ingestion invisible pendant deux étapes, sans parcours navigateur.

## Décision

Option A, avec deux règles d'affichage :

- Les textes s'affichent tels que reçus, sauts de ligne compris.
- Un e-mail n'est jamais rendu en HTML : son code s'affiche comme du texte. Ainsi aucun pixel de suivi ne se charge et aucun lien ne s'ouvre seul.

Une offre complète qui franchit les filtres n'a pas encore de verdict : la liste l'affiche « À analyser » jusqu'à l'analyse de l'étape 5.

## Conséquences

- Le menu regroupe « Veille » (offres, e-mails), « Profil maître » et « Réglages ».
- Retour en arrière facile.
