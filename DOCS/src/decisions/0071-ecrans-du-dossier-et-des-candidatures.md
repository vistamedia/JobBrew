# 0071 — Écrans du dossier de réponse, des candidatures et du tableau de bord

- **Date** : 2026-12-11
- **Étape** : 7 — Dossier de réponse et suivi
- **Statut** : proposée

## Contexte

Le cahier prévoit, dans la fiche offre, un onglet « Dossier de réponse » (lecture, arguments et preuves, points faibles, « versions de lettre côte à côte avec avantages, inconvénients et lecteur visé », recommandation) et ses actions (préparer, régénérer avec une consigne, choisir, modifier, copier, télécharger le CV recommandé, valider, marquer envoyée) ; un écran « Candidatures », « en liste et en tableau Kanban », avec ses actions (changer de statut, exporter) ; un tableau de bord avec « nouvelles offres depuis la veille par verdict, candidatures par statut, relances dues ». Il ne dit pas où placer l'écran dans le menu (Veille, Profil maître, Réglages).

## Options étudiées

### A. Fiche à deux onglets, « Candidatures » juste sous le tableau de bord (retenue)

- **Fiche offre** : deux onglets, « Offre et analyse » (la fiche actuelle, inchangée) et « Dossier de réponse », ouvert directement par `?onglet=dossier` (liens depuis les candidatures). L'onglet affiche :
  1. la **candidature** : statut, CV retenu, lettre choisie, dates, notes, historique ; « Valider », « Marquer envoyée », « Changer de statut » ;
  2. le dossier, dans l'ordre du cahier : **lecture de l'offre**, **arguments** (exigence, preuves avec leur numéro de ligne, force), **points faibles** (écart, parade ou « ne pas l'aborder », « À vérifier » pour un écart net), **versions de lettre** côte à côte (trois par rangée), puis **recommandation** et « Télécharger le CV recommandé ».
  « Préparer le dossier » est un bouton de la fiche et de l'onglet ; un sélecteur ouvre les dossiers précédents.
- **Candidatures** : entrée du menu sans groupe, juste sous le tableau de bord, car c'est le travail de chaque jour. Deux vues : la liste (statut, offre, verdict, lettre choisie, dates d'envoi et de relance, relance due en rouge, notes ; filtres par statut et « Relance due » ; actions « Changer de statut », « Marquer envoyée », « Notes ») et le tableau Kanban (une colonne par statut, cartes glissées d'une colonne à l'autre ; vers « Envoyée », la fenêtre des dates s'ouvre). Une ligne ou une carte ouvre l'onglet « Dossier de réponse » de l'offre. « Exporter les démarches » dans les deux vues.
- **Tableau de bord** : sous « Dernier passage », les nouvelles offres depuis hier par verdict, puis les candidatures par statut et les relances dues ; chaque nombre ouvre la liste filtrée.
- Les blocs du dossier sont une vue Blade à styles en ligne, comme le tableau des écarts (décision 0060) ; les boutons y appellent les actions Filament de la page.

- Avantages : la fiche existante ne bouge pas ; tout le travail sur une candidature se fait dans l'onglet ; le suivi est à un clic du tableau de bord.
- Inconvénients : un onglet de plus à ouvrir pour le dossier.

### B. Dossier sur sa propre page, « Candidatures » dans le groupe « Veille »

- Avantages : une fiche offre plus courte ; menu en trois groupes seulement.
- Inconvénients : contraire au cahier (« Onglet Dossier de réponse ») ; « Veille » mélangerait la collecte et le suivi.

### C. Kanban seulement, sans liste

- Avantages : un seul écran.
- Inconvénients : le cahier demande les deux ; sans liste, ni filtre ni tri par dates.

## Décision

Option A.

## Conséquences

- `ApplicationResource` (liste et page « Tableau », en pleine largeur pour ses sept colonnes), widget `FollowUpWidget` sous celui du dernier passage.
- Tests navigateur de chaque parcours (préparer, choisir, modifier, copier, régénérer, valider, marquer envoyée, changer de statut, glisser une carte, exporter) et captures pour le guide d'utilisation.
- Retour en arrière facile.
