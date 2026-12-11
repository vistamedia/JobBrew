# 0056 — Analyse d'une offre et sa validation

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le cahier demande une sortie JSON validée par un schéma (exigences avec niveau demandé, niveau d'Emmanuel, preuve et écart ; critères ; verdict, raison en deux phrases, score), et deux garde-fous : « une compétence n'est jamais estimée au-dessus du niveau du profil maître ; une preuve cite une ligne du profil maître ». Une sortie invalide a droit à une nouvelle tentative, puis l'offre passe en « Analyse en échec ».

## Options étudiées

### A. Profil en lignes numérotées, niveaux lus en base, règles vérifiées par JobBrew (retenue)

- **Profil envoyé** (`ProfileDigest`) : lu en base au moment de l'appel, une ligne numérotée par fait : `[S3]` compétence et niveau, `[E2.1]` réalisation, `[C5]` critère, `[X1]` compétence non revendiquée, `[V1]` règle de verdict, `[R1]` règle « Ce qui ne doit jamais être écrit » (ajoutée à chaque prompt, comme le veut le cahier). Jamais envoyés : nom, téléphone, adresse, e-mail, termes interdits, règles d'écriture.
- **Réponse** : pour chaque exigence, la ligne de compétence qui la couvre (`skill`) et les lignes qui la prouvent (`proofs`) ; le modèle ne donne jamais le niveau d'Emmanuel. Critères : lieu, contrat, salaire, télétravail, poste et technologies, chacun « ok », « à négocier » ou « rédhibitoire ».
- **Vérifications** :
  - le schéma (`opis/json-schema`) ;
  - chaque numéro cité existe ; une compétence non revendiquée n'est jamais une preuve ;
  - le niveau du profil affiché vient de la base, donc jamais au-dessus ;
  - un écart n'est jamais plus petit que la différence des niveaux : un niveau de moins, au moins un petit écart ; deux, un écart net ;
  - le verdict suit les règles du cahier : « Non » si un critère est rédhibitoire ou s'il y a deux écarts nets ; « Oui » seulement sans écart net, avec au plus un petit écart et tous les critères conformes ; « Peut-être » sinon ;
  - score de 0 à 100.
- Une citation de l'offre introuvable est seulement retirée, avec un avertissement.
- Une réponse invalide est gardée (statut « invalide »), et la seconde demande donne au modèle la liste des erreurs.
- La preuve gardée dans l'analyse est le texte de la ligne au moment de l'analyse.
- Les offres « Oui » et « Peut-être » entrent dans le suivi au statut « À valider ».

- Avantages : les deux garde-fous sont tenus par construction, pas par la bonne volonté du modèle ; le tableau des écarts est fiable.
- Inconvénients : des règles plus strictes peuvent produire plus de réponses invalides ; le découpage des exigences reste celui du modèle.

### B. Faire confiance au modèle, schéma seulement

- Avantages : simple, moins d'échecs.
- Inconvénients : niveaux surestimés et preuves inventées possibles, contre le cahier.

### C. Verdict calculé par JobBrew à partir des écarts

- Avantages : verdict toujours cohérent.
- Inconvénients : la raison en deux phrases, écrite par le modèle, pourrait contredire le verdict.

## Décision

Option A. Prompts versionnés dans `resources/prompts/` (`offer-analysis-1`), schéma à côté (`offer-analysis.schema.json`), le même pour les deux pilotes.

## Conséquences

- `offers.analysis` garde le tableau complet ; `ai_prompt_version`, `analysis_ai_call_id` et `analyzed_at` disent d'où il vient.
- Les analyses de la démonstration sont écrites à la main et passent par le même validateur.
- Retour en arrière facile : `AnalysisValidator`, `ProfileDigest`, le prompt.
