# Règles de confidentialité de JobBrew

Dernière mise à jour : 11 décembre 2026

JobBrew est un outil personnel de veille sur les offres d'emploi, utilisé uniquement par son auteur, Emmanuel Danan (emmanuel.danan@gmail.com). Il n'a pas d'autres utilisateurs.

## Données consultées

Avec l'autorisation de son auteur, JobBrew accède à son compte Gmail via les API Google, avec la portée `https://www.googleapis.com/auth/gmail.modify`. Il s'en sert pour :

- lire les e-mails d'alertes d'offres d'emploi ;
- les classer avec des libellés ;
- préparer des brouillons, qui ne sont jamais envoyés sans validation manuelle.

## Stockage et traitement

Les données sont traitées et stockées uniquement sur l'ordinateur personnel de l'auteur, dans des conteneurs Docker (application Laravel et serveur n8n). Aucun serveur externe ne les héberge.

Pour analyser une offre ou rédiger un brouillon, des extraits d'e-mails peuvent être envoyés à un service d'intelligence artificielle tiers, par son API, et uniquement pour ce traitement.

## Partage

Les données ne sont ni vendues, ni louées, ni partagées à des fins publicitaires. Elles ne sont transmises à aucun autre tiers que ceux mentionnés ci-dessus.

L'utilisation des informations reçues des API Google, et leur transfert vers toute autre application, respectent le [Règlement sur les données utilisateur des services d'API Google](https://developers.google.com/terms/api-services-user-data-policy), y compris les exigences d'utilisation limitée (Limited Use).

## Conservation et suppression

Les données restent en local aussi longtemps que l'outil en a besoin pour la recherche d'emploi, puis elles sont supprimées. On peut révoquer à tout moment l'accès de JobBrew au compte Google sur https://myaccount.google.com/permissions.

## Contact

emmanuel.danan@gmail.com
