# JobBrew

JobBrew est un outil personnel et semi-automatique de veille sur les offres d'emploi, développé par Emmanuel Danan pour sa propre recherche d'emploi.

Il repose sur une application Laravel et un serveur n8n, qui tournent dans Docker sur l'ordinateur de son auteur. Il n'est ni hébergé en ligne ni proposé à d'autres utilisateurs.

## Ce que fait JobBrew

- repérer les offres qui correspondent à des critères définis à l'avance ;
- préparer des lettres de motivation et des adaptations du CV ;
- tout soumettre à la relecture de l'auteur : rien n'est envoyé sans sa validation.

## Accès à Gmail

JobBrew se connecte au compte Gmail de son auteur, via OAuth et la portée `gmail.modify`, pour lire les e-mails d'alertes d'offres, les classer avec des libellés et préparer des brouillons. Il n'envoie aucun e-mail de lui-même.

## Confidentialité

Voir les [règles de confidentialité](PRIVACY.md).

## Contact

emmanuel.danan@gmail.com
