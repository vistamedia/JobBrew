# Guide d'utilisation

Ce guide décrit le travail quotidien dans JobBrew. Il s'enrichit à chaque étape, avec les captures des nouveaux écrans, prises sur les données fictives de la démonstration (profil de Camille Laurent).

JobBrew prépare ; Emmanuel lit, corrige, valide et envoie lui-même. L'application n'envoie jamais de candidature.

## Se connecter

Ouvrir http://127.0.0.1:8460 dans le navigateur de l'ordinateur, puis saisir l'adresse e-mail et le mot de passe du compte créé avec `make user`.

![Page de connexion](images/connexion.png)

- Il n'y a ni inscription ni « mot de passe oublié » : JobBrew n'a qu'un compte. Pour changer de mot de passe, lancer `make user` dans le dossier du projet.
- « Se souvenir de moi » garde la session ouverte sur cet ordinateur.
- L'adresse ne fonctionne que sur l'ordinateur où tourne JobBrew : sur le téléphone, seuls les liens vers les offres d'origine sont utiles.

## Tableau de bord

Après la connexion, le tableau de bord s'ouvre. À cette étape, il ne montre que le compte connecté et le bouton de déconnexion. Il affichera les nouvelles offres par verdict, les candidatures par statut, les relances dues et le dernier passage.

## Veille : les offres

Les offres arrivent de trois sources : l'API France Travail et les alertes e-mail, que n8n transmet à chaque passage (étape 4), et la saisie manuelle. Chacune est gardée en entier et n'est jamais supprimée.

### Trier les offres

Le menu « Veille » > « Offres » liste les offres, les plus récentes d'abord, puis par score.

![Liste des offres](images/offres-liste.png)

- **Verdict** : « Non » quand un filtre rédhibitoire du profil a écarté l'offre (la règle en cause est dans la fiche) ; « À compléter » pour un extrait d'alerte ; « À analyser » pour une offre complète qui attend l'analyse (étape 5) ; « Oui » et « Peut-être » viendront de l'analyse.
- **Sources** : toutes les sources où l'offre a été vue. Une offre vue sur France Travail et dans une alerte LinkedIn n'apparaît qu'une fois.
- **En ligne** : depuis la première publication connue. Le badge orange « Ancienne ou recyclée » signale une offre en ligne depuis plus de 60 jours ou republiée trois fois ou plus ; il ne change pas le verdict.
- **Filtres** (icône d'entonnoir) : verdict, statut de candidature, source, période de publication, offres anciennes ou recyclées, offres écartées. Par défaut, les offres écartées sont masquées.
- **Rechercher** : dans l'intitulé, l'entreprise et le lieu.
- **Écarter** (menu « ⋮ » de la ligne, ou bouton de la fiche) retire l'offre de la liste sans la supprimer ; « Restaurer » la fait revenir.

### Lire une fiche

Un clic sur une ligne ouvre la fiche de l'offre.

![Fiche d'une offre republiée](images/offre-fiche.png)

- En haut : le verdict et sa raison, le score, l'état du texte (extrait ou complet), le signal d'offre recyclée.
- **Offre** : entreprise, lieu, contrat, télétravail, salaire (la fourchette lue, puis le texte d'origine), date de publication, source, lien d'origine, à ouvrir soi-même dans le navigateur.
- **Texte intégral** : le plus complet des textes reçus, tel quel. **Versions du texte** : chaque texte reçu ou collé, avec sa source et sa date ; un nouveau texte ne remplace jamais l'ancien.
- **Apparitions** : première et dernière vue, durée en ligne, et chaque doublon ou republication, avec sa source, sa date et son lien.
- **E-mail d'origine** ou **Réponse d'origine de France Travail** : l'e-mail d'alerte dont l'offre est tirée, ou le JSON reçu de l'API, octet pour octet.

### Compléter une offre d'alerte

Une alerte ne donne qu'un extrait. Pour obtenir le texte complet, ouvrir le lien d'origine dans le navigateur, copier tout le texte de l'offre, puis, dans la fiche, cliquer sur « Coller l'offre complète » et coller le texte tel quel.

![Coller l'offre complète](images/offre-coller.png)

Le texte s'ajoute aux versions de l'offre, qui devient complète ; les filtres rédhibitoires s'appliquent de nouveau. JobBrew n'ouvre jamais lui-même les liens des alertes : LinkedIn et Free-Work interdisent la lecture automatique de leurs pages.

### Saisir une offre

« Saisir une offre », en haut de la liste, enregistre une offre trouvée ailleurs : lien, intitulé, entreprise, lieu, contrat et texte complet.

![Saisir une offre](images/offre-saisie.png)

L'offre suit le même traitement que les autres. Si elle est déjà connue (même lien, ou même entreprise, intitulé et ville), le texte s'ajoute à la fiche existante, qui s'ouvre avec le message « Offre déjà connue ».

### E-mails d'alerte

Le menu « Veille » > « E-mails d'alerte » liste les e-mails reçus du libellé Gmail « Offres », gardés en entier.

![E-mails d'alerte](images/e-mails-alerte.png)

La colonne « Lecture » dit comment chaque e-mail a été lu : par l'analyseur LinkedIn ou Free-Work, ou « En attente du repli IA » pour une plateforme que JobBrew ne sait pas encore lire (le repli IA arrive à l'étape 5). Une newsletter est lue avec zéro offre.

![Un e-mail d'alerte et ses offres](images/e-mail-alerte.png)

La fiche d'un e-mail montre les offres qui en sont tirées, son texte, son code HTML et ses en-têtes. Le code HTML s'affiche comme du texte : l'e-mail n'est jamais rendu, ses images de suivi ne se chargent pas.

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

Le menu « Réglages » > « Paramètres » règle, pour l'instant, la détection des republications : le seuil de similarité au-dessus duquel deux textes désignent la même offre (90 %), et les seuils du badge « Ancienne ou recyclée » (60 jours en ligne, 3 republications). Les horaires de passage, les notifications et le pilote d'IA s'y ajouteront aux étapes 4 à 6.

![Paramètres](images/parametres.png)

## À venir

| Tâche | Étape |
| --- | --- |
| Lancer un passage et consulter le journal des passages | 4 |
| Lire l'analyse d'une offre et son tableau des écarts | 5 |
| Régler les notifications et la plage silencieuse | 6 |
| Préparer un dossier de réponse, choisir et modifier une version de lettre | 7 |
| Suivre les candidatures, marquer envoyée, exporter les démarches | 7 |
