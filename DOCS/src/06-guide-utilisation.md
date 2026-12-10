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

Après une modification, cliquer sur « Enregistrer » (ou Cmd + S). Seuls les réglages réellement modifiés sont enregistrés ; « Aucun changement » s'affiche sinon.

### Versions du CV

Chaque version du CV (développeuse, PME, ATS…) a un nom, un titre, les postes qu'elle vise et son fichier PDF. Les PDF restent dans `storage/app/private/cv/` et ne sont jamais versionnés. « Télécharger » ouvre le PDF ; dans la fiche, un nouveau fichier peut être déposé (l'ancien n'est pas supprimé).

![Versions du CV](images/profil-versions-cv.png)

### Historique

L'écran « Historique » liste toutes les modifications et suppressions du profil, de la plus récente à la plus ancienne. « Comparer » affiche, champ par champ, la valeur avant et après le changement ; « Restaurer » remet la version précédente. La restauration est elle-même gardée dans l'historique : rien ne se perd.

![Comparaison d'un changement](images/profil-historique.png)

## À venir

| Tâche | Étape |
| --- | --- |
| Trier les offres, les filtrer, écarter une offre | 3 |
| Compléter une offre d'alerte en collant son texte | 3 |
| Lancer un passage et consulter le journal des passages | 4 |
| Lire l'analyse d'une offre et son tableau des écarts | 5 |
| Régler les notifications et la plage silencieuse | 6 |
| Préparer un dossier de réponse, choisir et modifier une version de lettre | 7 |
| Suivre les candidatures, marquer envoyée, exporter les démarches | 7 |
