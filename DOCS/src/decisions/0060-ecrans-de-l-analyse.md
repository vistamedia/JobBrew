# 0060 — Écrans de l'analyse

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le cahier prévoit, dans la fiche offre, le « tableau exigence / niveau demandé / niveau d'Emmanuel / preuve / écart » et la raison du verdict ; dans la liste, « relancer l'analyse » ; dans les paramètres, le pilote, le modèle, le budget, le plafond et la consommation du mois ; et le statut « Analyse en échec ».

## Options étudiées

### A. Tableau des écarts en tête de fiche, statut dans le badge du verdict (retenue)

- Fiche : section « Tableau des écarts » sous le verdict, avec une ligne de résumé (date, pilote, modèle, version du prompt, jetons, coût estimé). Colonnes : exigence (et sa citation de l'offre), niveau demandé, niveau du profil (« Non listé » sans compétence), preuves avec leur numéro de ligne, écart en badge (aucun, petit écart, écart net). Puis les critères (conforme, à négocier, rédhibitoire).
- Badge du verdict : le verdict ; sans verdict, « À analyser », ou « Analyse en échec » en rouge, avec la raison sur la fiche. Filtre « Analyse en échec » dans la liste.
- « Relancer l'analyse » (ou « Lancer l'analyse » pour une offre qui attend) dans la fiche et dans le menu de chaque ligne, avec une confirmation qui rappelle le plafond ou le budget.
- Liste des offres : sous le titre, le nombre d'offres qui attendent et la raison, quand rien ne peut partir.
- « Paramètres », section « Intelligence artificielle » : pilote, modèle et prix, effort, plafond par jour, budget par mois, consommation du mois (appels, analyses, e-mails, jetons, coût estimé, budget, appels du jour), état des identifiants.
- « E-mails d'alerte » : « Lu par l'IA (repli) » et le nombre d'offres écartées par le contrôle. Fiche d'un passage : verdicts des nouvelles offres.
- Le tableau et les badges sont une vue Blade à styles en ligne : les classes Tailwind arbitraires ne sont pas compilées dans le thème.

- Avantages : le verdict et ses raisons se lisent sans défiler ; « Niveau du profil » reste juste pour la démonstration, qui n'est pas Emmanuel.
- Inconvénients : une fiche plus longue.

### B. Onglet « Analyse » à part

- Avantages : fiche plus courte.
- Inconvénients : le verdict sans ses raisons au premier regard ; les onglets serviront au dossier de réponse (étape 7).

### C. Colonne « État de l'analyse » distincte du verdict dans la liste

- Avantages : deux informations séparées.
- Inconvénients : une colonne presque toujours vide.

## Décision

Option A.

## Conséquences

- Tests navigateur et captures « offre-ecarts », « offre-fiche » et « parametres » pour le guide d'utilisation.
- Retour en arrière facile.
