# Règles de confidentialité de JobBrew

Dernière mise à jour : 11 décembre 2026 (dossiers de réponse)

JobBrew est un outil personnel de recherche d'emploi, utilisé uniquement par son auteur, Emmanuel Danan (emmanuel.danan@gmail.com). Il tourne sur son ordinateur et n'a pas d'autres utilisateurs.

## Données Gmail consultées

Avec l'autorisation de son auteur, JobBrew accède à son compte Gmail par les API Google, avec la portée `https://www.googleapis.com/auth/gmail.modify`. Il s'en sert uniquement pour :

- lire les e-mails d'alertes d'offres d'emploi rangés sous le libellé « Offres » ;
- ajouter le libellé « Offres/traité » à chacun de ces e-mails une fois qu'il est enregistré.

Il ne lit pas les autres e-mails du compte. Par cet accès, il n'envoie aucun e-mail, ne crée aucun brouillon, et ne supprime ni ne déplace aucun message. La portée `gmail.modify` est la plus petite qui permette d'ajouter un libellé.

## Stockage et traitement

Les e-mails lus sont conservés en entier, avec les offres qu'ils contiennent, dans une base de données sur l'ordinateur de l'auteur, dans des conteneurs Docker (application Laravel et serveur n8n). Aucun serveur externe ne les héberge.

Pour analyser une offre et préparer une réponse, JobBrew envoie à Claude, le service d'intelligence artificielle d'Anthropic :

- le texte de l'offre, y compris quand il vient d'un e-mail d'alerte, et, pour préparer une réponse, l'analyse de cette offre ;
- le profil professionnel de son auteur (compétences, expériences, critères de recherche et, pour préparer une réponse, ses règles d'écriture et ses versions de CV), sans nom, numéro de téléphone ni adresse : la signature des lettres est ajoutée sur son ordinateur ;
- quand un e-mail d'alerte vient d'un site dont JobBrew ne connaît pas le format, l'expéditeur, l'objet, la date et le contenu de cet e-mail, pour en extraire les offres.

Ces envois servent uniquement à ces traitements. Ces données ne servent pas à entraîner des modèles d'intelligence artificielle.

## Notifications

JobBrew prévient son auteur des offres qui lui correspondent, des relances à faire et de l'arrêt des analyses. Ces notifications contiennent l'intitulé, l'entreprise, le lieu, le contrat et le salaire des offres, y compris celles tirées des e-mails d'alerte, la raison du verdict et le lien vers l'offre ; jamais le contenu complet d'un e-mail. Elles partent seulement vers les canaux que l'auteur a choisis :

- par e-mail, à sa propre adresse, par le serveur d'envoi (SMTP) qu'il a réglé ; par défaut, elles restent sur son ordinateur (Mailpit). Elles ne passent jamais par l'accès Gmail décrit ci-dessus ;
- sur son téléphone, s'il les a activés : par Telegram, avec son propre robot Telegram, et par ntfy, sur le serveur ntfy qu'il a choisi (ntfy.sh par défaut).

## Partage

Les données ne sont ni vendues, ni louées, ni partagées à des fins publicitaires. Elles ne sont transmises à aucun autre tiers qu'Anthropic, pour le traitement décrit ci-dessus, et que les services de notification choisis par l'auteur (serveur SMTP, Telegram, ntfy), pour les notifications.

L'utilisation des informations reçues des API Google, et leur transfert vers toute autre application, respectent le [Règlement sur les données utilisateur des services d'API Google](https://developers.google.com/terms/api-services-user-data-policy), y compris les exigences d'utilisation limitée (Limited Use).

## Conservation et suppression

JobBrew conserve les e-mails et les offres en entier tant que son auteur s'en sert pour sa recherche d'emploi ; l'auteur peut les effacer à tout moment. L'accès de JobBrew au compte Google se révoque à tout moment sur https://myaccount.google.com/permissions.

## Contact

emmanuel.danan@gmail.com
