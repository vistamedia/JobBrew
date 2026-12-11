# Guide d'utilisation

Ce guide décrit le travail quotidien dans JobBrew. Ses captures sont prises par les tests navigateur sur les données fictives de la démonstration (profil de Camille Laurent, `make seed-demo`) : elles suivent chaque changement d'écran et ne montrent aucune donnée réelle.

JobBrew prépare ; Emmanuel lit, corrige, valide et envoie lui-même. L'application n'envoie jamais de candidature.

## Se connecter

Ouvrir http://127.0.0.1:8460 dans le navigateur de l'ordinateur, puis saisir l'adresse e-mail et le mot de passe du compte créé avec `make user`.

![Page de connexion](images/connexion.png)

- Il n'y a ni inscription ni « mot de passe oublié » : JobBrew n'a qu'un compte. Pour changer de mot de passe, lancer `make user` dans le dossier du projet.
- « Se souvenir de moi » garde la session ouverte sur cet ordinateur.
- L'adresse ne fonctionne que sur l'ordinateur où tourne JobBrew : sur le téléphone, seuls les liens vers les offres d'origine sont utiles.

## Tableau de bord

Après la connexion, le tableau de bord s'ouvre :

- **Dernier passage** : son heure, son statut, les nouvelles offres de France Travail et des alertes e-mail, et le prochain horaire. **Lancer un passage** en déclenche un tout de suite.
- **Nouvelles offres depuis hier**, par verdict (« Oui », « Peut-être », « À compléter », « Non », « À analyser »), hors offres écartées ;
- **Candidatures** par statut, et les **relances dues** : chaque candidature envoyée dont la date de relance est atteinte, avec un lien vers son dossier.

Chaque nombre ouvre la liste filtrée.

![Tableau de bord](images/tableau-de-bord.png)

## Veille : les offres

Les offres arrivent de trois sources : le site de France Travail et les alertes e-mail, que n8n lit à chaque passage, et la saisie manuelle. Chacune est gardée en entier et n'est jamais supprimée.

### Trier les offres

Le menu « Veille » > « Offres » liste les offres, les plus récentes d'abord, puis par score.

![Liste des offres](images/offres-liste.png)

- **Verdict** : « Oui », « Peut-être » ou « Non » donnés par l'analyse de Claude ; « Non » aussi quand un filtre rédhibitoire du profil a écarté l'offre (la règle en cause est dans la fiche) ; « À compléter » pour un extrait d'alerte ; « À analyser » pour une offre complète qui attend son analyse ; « Analyse en échec » quand Claude n'a pas donné de réponse valable.
- **Score** : de 0 à 100, pour classer les offres d'un même verdict.
- **Sources** : toutes les sources où l'offre a été vue. Une offre vue sur France Travail et dans une alerte LinkedIn n'apparaît qu'une fois.
- **En ligne** : depuis la première publication connue. Le badge orange « Ancienne ou recyclée » signale une offre en ligne depuis plus de 60 jours ou republiée trois fois ou plus ; il ne change pas le verdict.
- **Filtres** (icône d'entonnoir) : verdict (dont « À analyser » et « Analyse en échec »), statut de candidature, source, période de publication, offres anciennes ou recyclées, offres écartées. Par défaut, les offres écartées sont masquées.
- **Rechercher** : dans l'intitulé, l'entreprise et le lieu.
- **Écarter** (menu « ⋮ » de la ligne, ou bouton de la fiche) retire l'offre de la liste sans la supprimer ; « Restaurer » la fait revenir.
- Quand des offres attendent leur analyse et qu'aucun appel à Claude ne peut partir (pilote non configuré, plafond du jour ou budget du mois atteint, pause demandée par Claude), la phrase sous le titre de la liste le dit, avec la raison.

### Lire une fiche

Un clic sur une ligne ouvre la fiche de l'offre, en deux onglets : **Offre et analyse**, décrit ici, et **Dossier de réponse** (voir « Candidatures » plus bas).

![Fiche d'une offre republiée](images/offre-fiche.png)

- En haut : le verdict et sa raison, le score, l'état du texte (extrait ou complet), le signal d'offre recyclée ; pour une offre en attente ou en échec, la raison.
- **Tableau des écarts** : voir « Lire l'analyse » ci-dessous.
- **Offre** : entreprise, lieu, contrat, télétravail, salaire (la fourchette lue, puis le texte d'origine), date de publication, source, lien d'origine, à ouvrir soi-même dans le navigateur.
- **Texte intégral** : le plus complet des textes reçus, tel quel. **Versions du texte** : chaque texte reçu ou collé, avec sa source et sa date ; un nouveau texte ne remplace jamais l'ancien.
- **Apparitions** : première et dernière vue, durée en ligne, et chaque doublon ou republication, avec sa source, sa date et son lien.
- **E-mail d'origine** ou **Réponse d'origine de France Travail** : l'e-mail d'alerte dont l'offre est tirée, ou le JSON reçu de l'API, octet pour octet.

### Lire l'analyse

Chaque offre complète qui franchit les filtres est analysée par Claude, une fois, à partir du profil maître. L'analyse arrive quelques minutes après l'offre.

![Tableau des écarts d'une offre](images/offre-ecarts.png)

- **Ligne de résumé** : date de l'analyse, pilote, modèle, version du prompt, jetons et coût estimé (avec l'abonnement, ce qu'aurait coûté l'appel avec l'API).
- **Tableau des écarts** : pour chaque exigence de l'offre, avec le passage de l'offre qui l'exprime :
  - **Niveau demandé** par l'offre, ou « Non précisé » ;
  - **Niveau du profil** : celui de la compétence du profil maître qui y correspond, jamais estimé par Claude ; « Non listé » si aucune compétence n'y correspond ;
  - **Preuve** : les lignes du profil maître qui le montrent, avec leur numéro (S pour une compétence, E pour une expérience et ses réalisations), et une phrase sur ce qui couvre l'exigence ou ce qui manque ;
  - **Écart** : « Aucun », « Petit écart » (un niveau de moins, une compétence voisine), « Écart net » (deux niveaux de moins, ou une compétence absente).
- **Critères** : lieu, contrat, salaire, télétravail, poste et technologies, chacun « Conforme », « À négocier » ou « Rédhibitoire ».
- Le verdict suit les règles du profil : « Oui » sans écart net, avec au plus un petit écart et tous les critères conformes ; « Non » avec un critère rédhibitoire ou deux écarts nets ; « Peut-être » sinon. Une offre « Oui » ou « Peut-être » entre dans le suivi des candidatures avec le statut « À valider ».
- **Relancer l'analyse** (bouton de la fiche, ou menu « ⋮ » de la ligne) demande une nouvelle analyse, par exemple après une modification du profil maître ; le verdict actuel reste affiché jusqu'au nouveau. L'appel compte dans le plafond du jour ou le budget du mois. Pour une offre qui attend, le bouton s'appelle « Lancer l'analyse ».
- **Analyse en échec** : Claude a donné deux réponses qui ne respectaient pas les règles, ou l'appel a échoué trois fois ; la fiche en donne la raison. « Relancer l'analyse » essaie de nouveau.

### Compléter une offre d'alerte

Une alerte ne donne qu'un extrait. Pour obtenir le texte complet, ouvrir le lien d'origine dans le navigateur, copier tout le texte de l'offre, puis, dans la fiche, cliquer sur « Coller l'offre complète » et coller le texte tel quel.

![Coller l'offre complète](images/offre-coller.png)

Le texte s'ajoute aux versions de l'offre, qui devient complète ; les filtres rédhibitoires s'appliquent de nouveau, puis, si elle les franchit, Claude l'analyse. JobBrew n'ouvre jamais lui-même les liens des alertes : LinkedIn et Free-Work interdisent la lecture automatique de leurs pages.

### Saisir une offre

« Saisir une offre », en haut de la liste, enregistre une offre trouvée ailleurs : lien, intitulé, entreprise, lieu, contrat et texte complet.

![Saisir une offre](images/offre-saisie.png)

L'offre suit le même traitement que les autres. Si elle est déjà connue (même lien, ou même entreprise, intitulé et ville), le texte s'ajoute à la fiche existante, qui s'ouvre avec le message « Offre déjà connue ».

### E-mails d'alerte

Le menu « Veille » > « E-mails d'alerte » liste les e-mails reçus du libellé Gmail « Offres », gardés en entier.

![E-mails d'alerte](images/e-mails-alerte.png)

La colonne « Lecture » dit comment chaque e-mail a été lu : par l'analyseur LinkedIn ou Free-Work, ou « Lu par l'IA (repli) » pour une plateforme que JobBrew ne sait pas lire lui-même, comme Welcome to the Jungle. Le repli IA demande à Claude la liste des offres de l'e-mail, puis ne garde que celles dont l'intitulé et le lien figurent bien dans l'e-mail ; la fiche de l'e-mail dit combien ont été écartées. « En attente du repli IA » : l'appel à Claude n'a pas encore pu partir. Une newsletter est lue avec zéro offre.

![Un e-mail d'alerte et ses offres](images/e-mail-alerte.png)

La fiche d'un e-mail montre les offres qui en sont tirées, son texte, son code HTML et ses en-têtes. Le code HTML s'affiche comme du texte : l'e-mail n'est jamais rendu, ses images de suivi ne se chargent pas.

## Candidatures

JobBrew prépare la réponse et suit la candidature ; **vous l'envoyez vous-même**. Une offre « Oui » ou « Peut-être » entre dans le suivi au statut « À valider » dès son analyse.

### Préparer un dossier de réponse

Dans la fiche d'une offre « Oui » ou « Peut-être », **Préparer le dossier** (en haut de la fiche, ou dans l'onglet « Dossier de réponse ») demande à Claude un dossier pour réfléchir avant d'écrire. Comptez une à deux minutes : l'onglet le dit, puis se met à jour tout seul. L'appel compte dans le plafond du jour ou le budget du mois ; si aucun appel ne peut partir, la raison s'affiche et rien n'est demandé.

![Onglet « Dossier de réponse »](images/dossier-onglet.png)

L'onglet présente, de haut en bas :

- **Candidature** : son statut, la lettre choisie, le CV retenu, les dates de validation, d'envoi et de relance, vos notes, et l'historique daté de chaque changement ;
- **Dossier de réponse** : quand et par quel modèle il a été préparé, ce qu'il contient ; le badge « Offre ancienne ou recyclée » s'il y a lieu ; un sélecteur pour relire un dossier précédent (un nouveau dossier ne remplace jamais l'ancien : **Préparer un nouveau dossier**) ;
- **Lecture de l'offre** : ce que le recruteur cherche, attentes écrites (avec le passage de l'offre) ou sous-entendues, le lecteur probable (RH, responsable technique, dirigeant de PME) et ce qui compte le plus pour lui ;
- **Arguments** : quatre à six, chacun relié à une exigence de l'offre (R1, R2… comme dans le tableau des écarts) et prouvé par des lignes du profil maître, avec sa force (forte, moyenne, faible) ;
- **Points faibles** : chaque écart de l'analyse, avec la parade possible ou le conseil de ne pas l'aborder. Un écart net est marqué en rouge « À vérifier : pouvez-vous tenir le poste sur ce point ? » ;
- **Versions de lettre**, puis **Recommandation** : voir ci-dessous.

![Points faibles d'un dossier](images/dossier-points-faibles.png)

Claude ne reçoit ni votre nom ni vos coordonnées : la signature des lettres, lue dans « Critères et textes » > « Écriture », est ajoutée par JobBrew. Chaque réponse est vérifiée (arguments prouvés, écarts repris, longueur des lettres) ; une réponse qui ne respecte pas les règles est redemandée une fois, puis la préparation échoue avec la raison.

### Choisir, modifier, copier une version

Les deux ou trois versions de lettre sont côte à côte, chacune construite sur un angle différent, avec le lecteur pour lequel elle marche le mieux, les arguments qu'elle met en avant, le passage de l'offre sur lequel elle s'appuie, ses avantages et ses inconvénients, et son nombre de mots, signature comprise (en rouge hors des 150 à 200 mots du profil).

![Versions de lettre côte à côte](images/dossier-versions.png)

- **Choisir** : la version devient celle de la candidature (une seule par offre) ; son texte est copié dans la candidature.
- **Modifier** : votre texte remplace celui de Claude pour la copie et la candidature ; celui de Claude reste gardé, et vider le champ le rétablit. Le badge « Modifiée » le signale.
- **Copier** : met la lettre, signature comprise, dans le presse-papiers, prête à coller dans un e-mail ou un formulaire.
- **Régénérer** : Claude réécrit la version, telle que vous la voyez, selon une consigne : « Plus court », « Insiste sur la relation client »… La nouvelle version s'ajoute à la suite, avec sa consigne ; l'ancienne est gardée.
- **Termes interdits** : si une version contient un terme de votre liste (« Critères et textes » > « Interdits »), un avertissement rouge le nomme, et « Copier » et « Choisir » laissent place à « Corrigez d'abord » : corrigez avec « Modifier ».

![Régénérer une version avec une consigne](images/dossier-regenerer.png)

La **Recommandation** donne la version conseillée et pourquoi, et la version du CV à envoyer (développeur, PME ou ATS selon le poste), avec **Télécharger le CV recommandé**.

### Valider et marquer envoyée

Dans la section « Candidature » de l'onglet :

- **Valider** : vous approuvez la lettre choisie et choisissez le CV que vous enverrez (le CV recommandé par défaut). Une lettre qui contient un terme interdit est refusée.
- Envoyez vous-même votre candidature, puis **Marquer envoyée** : la date d'envoi (maintenant par défaut) et la date de relance, calculée à 10 jours (délai réglable dans « Critères et textes » > « Formation et suivi »), toutes deux modifiables, et une note facultative (« par le formulaire du site »).
- **Changer de statut** : relancée, entretien, refus, abandonnée…, à une date donnée, avec une note.

![Marquer une candidature envoyée](images/candidature-envoyee.png)

### Suivre les candidatures

Le menu « Candidatures », juste sous le tableau de bord, liste toutes les candidatures ; son badge rouge compte les relances dues.

![Liste des candidatures](images/candidatures-liste.png)

- Colonnes : l'offre et l'entreprise, le statut, le verdict, la lettre choisie, le CV, les dates d'envoi et de relance (« Relance due » en rouge), vos notes.
- Filtres : par statut, et « Relance due ».
- Une ligne ouvre l'onglet « Dossier de réponse » de l'offre ; **Marquer envoyée**, **Changer de statut** et **Notes** sont sur chaque ligne.
- Chaque matin, les relances dues arrivent aussi par notification ; une fois la relance faite, passez la candidature en « Relancée » : elle ne revient plus.

**Tableau Kanban** présente les mêmes candidatures en colonnes, une par statut. Glissez une carte d'une colonne à l'autre pour changer son statut (vers « Envoyée », JobBrew demande les dates d'envoi et de relance), ou utilisez le menu « Déplacer vers… » de la carte. Un clic sur l'intitulé ouvre le dossier.

![Tableau Kanban des candidatures](images/candidatures-kanban.png)

### Exporter les démarches

**Exporter les démarches**, en haut de la liste ou du tableau, télécharge un fichier CSV qui sert de justificatif pour France Travail : une ligne par démarche faite sur une candidature envoyée (envoi, relance, entretien, refus, abandon), de la plus ancienne à la plus récente, avec la date, l'entreprise, le poste, le lien, la source et le statut. Choisissez une période (par exemple le mois de votre actualisation), ou laissez les dates vides pour tout exporter. Le fichier s'ouvre tel quel dans Excel ou LibreOffice.

![Exporter les démarches](images/candidatures-export.png)

## Veille : les passages

Le robot passe cinq fois par jour, du lundi au samedi (7 h 30, 10 h 30, 13 h 30, 16 h 30, 19 h 30 par défaut). À chaque passage, il lit le site de France Travail et les alertes du libellé Gmail « Offres », depuis le dernier passage réussi : un ordinateur éteint deux jours ne fait perdre aucune offre.

### Le journal

Le menu « Veille » > « Passages » liste les passages, du plus récent au plus ancien. La liste se met à jour toute seule.

![Journal des passages](images/passages-liste.png)

- **Déclencheur** : « Planifié » (horaire), « Manuel » (bouton) ou « Rattrapage » (démarrage de l'ordinateur plus de 2 heures après le dernier passage réussi).
- **Statut** : « En cours », « Réussi », « Partiel » (une source a échoué, ou le robot a atteint son plafond de 200 requêtes), « Échec » (rien n'a pu être lu, ou n8n s'est arrêté pendant le passage).
- **France Travail** et **Alertes e-mail** : les nouvelles offres parmi celles reçues.
- **Lancer un passage** déclenche un passage tout de suite. JobBrew affiche son numéro, ou la raison s'il ne part pas : un passage déjà en cours, n8n arrêté, workflow inactif.
- **Relancer**, sur un passage en échec ou partiel, lance un nouveau passage qui reprend depuis le dernier passage réussi.

Un passage planifié en échec n'est pas retenté toutes les demi-heures : il attend l'horaire suivant, ou « Relancer ».

### La fiche d'un passage

![Un passage](images/passage-fiche.png)

- **Offres par source** : offres reçues, nouvelles (dont filtrées), déjà connues (dont republiées), hors recherche, encore en file d'attente. Les offres lues par le repli IA comptent dans « Alertes Welcome to the Jungle » ou « Autres alertes e-mail ».
- **Verdicts des nouvelles offres** : pour les offres créées par le passage, combien sont « Oui », « Peut-être », « Non », « À compléter », encore « À analyser » ou en échec ; mis à jour après chaque analyse. « Hors recherche » : une fiche France Travail lue pour son intitulé, mais sans aucun de vos mots-clés dans son texte complet ; elle est gardée sans devenir une offre.
- **Robot France Travail** : pages de résultats lues, offres listées, offres jamais vues, fiches lues ou ignorées, requêtes faites au site.
- **E-mails d'alerte** : e-mails reçus pendant le passage, lus (par un analyseur ou le repli IA), en file d'attente, ou d'un format inconnu qui attend le repli IA.
- **Erreurs** : chaque erreur avec son heure et son origine.
- **Exécution n8n** : ouvre l'exécution dans l'éditeur de n8n, pour le détail technique.
- **Offres vues par le robot** : chaque offre vue pour la première fois dans les pages de France Travail, avec la décision du robot et sa raison : lue pour un mot-clé, pour un mot de l'intitulé, parce qu'elle complète une offre d'alerte ; ignorée parce que déjà connue, écartée par un filtre (par exemple une stack Java), sans mot-clé, ou laissée au passage suivant à cause du plafond. L'intitulé ouvre l'offre sur le site de France Travail.

![Un passage avec une erreur](images/passage-erreur.png)

Sans compte Google connecté dans n8n, chaque passage est partiel avec l'erreur « Libellés Gmail illisibles » : voir le guide d'installation, section « Gmail et alertes ».

### Les recherches France Travail

Le menu « Réglages » > « Recherches France Travail » règle ce que le robot lit sur le site.

![Une recherche France Travail](images/recherche-france-travail.png)

- **Ce que le robot demande au site** : le lieu (code INSEE d'une commune et son rayon, ou numéro de département suivi de D), le domaine professionnel (Informatique / Télécommunication par défaut) et les contrats. Le site ferme aux robots la recherche par mots-clés : le robot ne s'en sert pas.
- **Ce que Laravel garde** : une offre est lue en entier si son intitulé ou son extrait contient un **mot-clé**, ou si son intitulé contient un **mot large** ; dans ce second cas, elle n'est gardée que si son texte complet contient un mot-clé.
- Une recherche se désactive ; elle n'est jamais supprimée.

## Veille : les notifications

JobBrew prévient par e-mail, et sur le téléphone par Telegram ou ntfy si vous l'avez choisi (réglages : « Paramètres », ci-dessous ; installation : guide d'installation, section 15) :

- **Offre « Oui »** : dès que l'analyse donne « Oui », souvent pendant le passage. Le message donne l'intitulé, l'entreprise, le lieu, le contrat, le salaire, le score, la raison du verdict et le lien vers l'offre d'origine. Une offre n'est signalée qu'une fois.
- **Résumé de passage** : quand un passage apporte du nouveau en « Oui », « Peut-être » ou « À compléter », une fois ses offres analysées ; il liste ces offres, « Oui » d'abord.
- **Relances du jour** : au premier passage du matin, les candidatures envoyées dont la date de relance est atteinte. Passez-les en « Relancée » une fois la relance faite.
- **Limite de l'IA** : quand le plafond du jour, le budget du mois ou une pause demandée par Claude arrête les analyses.

Pendant la plage silencieuse (21 h à 7 h), les notifications attendent le premier passage qui la suit. Dans l'e-mail, « Ouvrir dans JobBrew » mène à la fiche, sur l'ordinateur seulement ; sur le téléphone, seul le lien vers l'offre d'origine sert.

Le menu « Veille » > « Notifications » garde tout ce qui est parti : type, titre, canaux et statut (« Envoyée », « Envoyée en partie » quand un canal a échoué, « En attente » pendant la plage silencieuse, « À envoyer » tant que n8n ne l'a pas prise, « Échec »). Les filtres trient par type et par statut. **Envoyer un essai** vérifie vos réglages.

![Journal des notifications](images/notifications-liste.png)

La fiche d'une notification montre le message tel qu'il part par e-mail, la réponse de chaque canal et les liens vers l'offre ou le passage. **Renvoyer** relance seulement les canaux en échec ; **Envoyer maintenant** fait partir sans attendre une notification retenue par la plage silencieuse.

![Résumé de passage](images/notification-resume.png)

## Profil maître

Le profil maître fait foi : l'analyse des offres et la rédaction des lettres ne s'appuient que sur lui. Il se charge une fois avec `make seed-profile` (voir le guide d'installation), puis se modifie dans le menu « Profil maître ». **Chaque modification garde la version précédente.**

### Compétences

Chaque compétence a un niveau (débutant, intermédiaire, avancé, expert) et une preuve, un fait vérifiable que l'analyse et les lettres citent tel quel. L'analyse n'estime jamais une compétence au-dessus de ce niveau.

![Liste des compétences](images/profil-competences.png)

- **Ajouter** : bouton « Créer » ; la compétence se place en fin de liste.
- **Modifier** ou **supprimer** : boutons de la ligne.
- **Réordonner** : icône en haut à gauche du tableau, puis glisser les lignes.
- **Filtrer** par niveau : icône d'entonnoir.

### Expériences

Chaque expérience a une période, un poste, une organisation et une liste de réalisations, qui servent de preuves dans les dossiers de réponse. Dans la fiche d'une expérience, « Ajouter une réalisation » ajoute une ligne ; les flèches la déplacent ; la corbeille la retire.

### Critères et textes

Cette page rassemble tout ce qui n'est ni une compétence ni une expérience, en six onglets :

| Onglet | Contenu |
| --- | --- |
| Positionnement | Identité, langues, résumé, points forts, accroche, temps de travail, rythme des candidatures |
| Critères | Postes visés et version du CV associée, lieux et rayons, contrats, salaire plancher et cible, entreprises visées |
| Filtres et verdicts | Filtres rédhibitoires, règles de verdict, compétences non revendiquées |
| Écriture | Longueur, ton, signature, éléments à inclure ou à éviter dans les lettres ; règles d'adaptation du CV |
| Interdits | Termes interdits, recherchés dans chaque lettre générée ; ce qui ne doit jamais être écrit |
| Formation et suivi | Diplômes, statuts de suivi, délai de relance, informations à compléter |

![Onglet Critères](images/profil-criteres.png)

Dans l'onglet « Critères », chaque lieu est une ville et son rayon, un département entier, ou le télétravail complet : le filtre de lieu les lit tous.

Dans l'onglet « Filtres et verdicts », chaque filtre rédhibitoire a sa règle, ses **mots-clés** et ses **exceptions**. Les mots-clés se comparent sans majuscules ni accents, par mots entiers :

- dans l'intitulé, pour l'infrastructure, la stack et le framework ;
- dans le contrat, ou à défaut dans l'intitulé, pour le contrat ;
- pour le lieu, ce sont les expressions du télétravail complet.

Retirer un filtre de la liste le désactive.

![Mots-clés des filtres rédhibitoires](images/profil-filtres.png)

Après une modification, cliquer sur « Enregistrer » (ou Cmd + S). Seuls les réglages réellement modifiés sont enregistrés ; « Aucun changement » s'affiche sinon.

### Versions du CV

Chaque version du CV (développeuse, PME, ATS…) a un nom, un titre, les postes qu'elle vise et son fichier PDF. Les PDF restent dans `storage/app/private/cv/` et ne sont jamais versionnés. « Télécharger » ouvre le PDF ; dans la fiche, un nouveau fichier peut être déposé (l'ancien n'est pas supprimé).

![Versions du CV](images/profil-versions-cv.png)

### Historique

L'écran « Historique » liste toutes les modifications et suppressions du profil, de la plus récente à la plus ancienne. « Comparer » affiche, champ par champ, la valeur avant et après le changement ; « Restaurer » remet la version précédente. La restauration est elle-même gardée dans l'historique : rien ne se perd.

![Comparaison d'un changement](images/profil-historique.png)

## Paramètres

Le menu « Réglages » > « Paramètres » règle :

- **Passages** : les horaires (au format HH:MM, Entrée après chacun) et les jours. Le message d'enregistrement donne le prochain passage.
- **Notifications** :
  - les **canaux** : e-mail, Telegram, ntfy, un au moins ;
  - l'**adresse e-mail** (vide : celle de votre compte JobBrew), la **conversation Telegram** (chat id), le **serveur** et le **sujet ntfy** auquel votre téléphone est abonné ;
  - la **plage silencieuse** (21:00 à 07:00 par défaut ; même heure de début et de fin : aucune) ;
  - le **dernier envoi**, avec son erreur le cas échéant ;
  - **Envoyer un essai** : enregistre les réglages, envoie un message sur chaque canal coché et affiche le résultat de chacun.
- **Intelligence artificielle** :
  - le **pilote** : « Claude Code (abonnement) » ou « API Anthropic » (le jeton ou la clé se placent dans `.env`, voir le guide d'installation) ;
  - le **modèle**, avec ses prix publics (Claude Opus 5.5 par défaut), et l'**effort** (moyen par défaut) ;
  - le **plafond d'appels par jour** avec l'abonnement (40), qui protège les limites partagées avec votre usage habituel de Claude ;
  - le **budget mensuel** avec l'API (20 €) ;
  - la **consommation du mois** : appels à Claude, dont analyses, e-mails lus par l'IA, dossiers et lettres, jetons, coût estimé, dépense de l'API sur le budget, appels du jour sur le plafond ;
  - l'**état** : quel pilote est configuré, et pourquoi aucun appel ne part, le cas échéant.
  Une fois le plafond ou le budget atteint, les appels s'arrêtent ; les offres attendent et reprennent seules le lendemain, le mois suivant, ou dès que la limite est relevée.
- **Republications et offres recyclées** : le seuil de similarité au-dessus duquel deux textes désignent la même offre (90 %), et les seuils du badge « Ancienne ou recyclée » (60 jours en ligne, 3 republications).

![Paramètres](images/parametres.png)
