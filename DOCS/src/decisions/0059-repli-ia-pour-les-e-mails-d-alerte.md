# 0059 — Repli IA pour les e-mails d'alerte au format inconnu

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le cahier prévoit « l'IA en repli pour un format inconnu : intitulé, entreprise, lieu, lien, extrait », par exemple Welcome to the Jungle tant que son analyseur n'existe pas (décision 0042). Les e-mails sans analyseur attendent depuis l'étape 3. Le système n'ouvre jamais les liens des alertes.

## Options étudiées

### A. Claude lit l'e-mail, JobBrew vérifie chaque offre dans l'e-mail (retenue)

- Envoyé : expéditeur, objet, date et texte de l'e-mail ; sa partie texte, sinon sa partie HTML lue comme du texte, chaque lien suivi de son adresse. Rien n'est chargé : ni image, ni lien.
- Réponse : `is_job_alert` (une lettre d'information donne zéro offre, comme à la décision 0042) et la liste des offres.
- Contrôle : une offre n'est gardée que si son intitulé est écrit dans l'e-mail et si son lien, quand il y en a un, y figure caractère pour caractère. Les autres sont écartées et comptées (« rejected »), jamais reçues dans le bilan du passage.
- Les offres gardées sont des extraits (« À compléter »), traités comme ceux des analyseurs. Source : « Alertes Welcome to the Jungle » pour ce domaine, sinon une nouvelle source « Autres alertes e-mail » (`gmail_other`).
- L'e-mail est marqué lu par `ai` ; en attente, il ne porte aucune erreur ; deux réponses invalides ou trois échecs laissent l'erreur sur l'e-mail et dans le journal du passage.

- Avantages : aucune offre inventée n'entre dans la base ; le même parcours que les analyseurs.
- Inconvénients : un appel par e-mail inconnu ; un intitulé reformulé par le modèle est écarté.

### B. Envoyer le HTML brut

- Avantages : rien n'est perdu.
- Inconvénients : beaucoup de jetons pour la mise en page ; liens de suivi difficiles à lire.

### C. Attendre l'analyseur de chaque plateforme

- Avantages : aucun appel.
- Inconvénients : contraire au cahier ; e-mails sans suite d'ici là.

## Décision

Option A. `PRIVACY.md` est mis à jour dans le même commit : JobBrew envoie désormais à Claude le contenu d'un e-mail d'alerte d'une plateforme qu'il ne sait pas lire, et le profil maître pour l'analyse.

## Conséquences

- Nouvelle source `gmail_other`, insérée par la migration.
- Retour en arrière facile : `AlertEmailExtractor`.
