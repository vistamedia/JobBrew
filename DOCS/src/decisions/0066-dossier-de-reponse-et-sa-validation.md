# 0066 — Dossier de réponse : ce qui part vers Claude et ce que JobBrew vérifie

- **Date** : 2026-12-11
- **Étape** : 7 — Dossier de réponse et suivi
- **Statut** : proposée

## Contexte

Le cahier fixe le contenu du dossier (lecture de l'offre, quatre à six arguments reliés à une exigence et à une preuve citée, points faibles repris des écarts de l'analyse, deux ou trois lettres de 150 à 200 mots, recommandation et CV), les règles de chaque lettre (vouvoiement, ton direct et sobre, « signée Emmanuel DANAN », une phrase tirée de l'offre, disponibilité, proposition d'échange, formules interdites) et une « sortie JSON validée par un schéma, comme pour l'analyse ». Il ne dit pas comment tenir ces règles, ni comment signer une lettre sans envoyer le nom à Claude, ce que la décision 0056 exclut.

## Options étudiées

### A. Même chemin que l'analyse, règles vérifiées par JobBrew, signature ajoutée par JobBrew (retenue)

- **Profil envoyé** : le profil numéroté de l'analyse (`ProfileDigest`), plus trois sections propres à la rédaction : l'accroche (`[P1]`), les règles d'écriture des lettres (`[W1]`…, sans la signature) et les versions du CV avec leur public et la règle de choix (`[K1]`…). Toujours sans nom, coordonnées ni termes interdits.
- **Message** : l'offre (faits et texte intégral), puis son analyse, exigences numérotées `R1`, `R2`… (niveau demandé, ligne du profil, preuves, écart, commentaire), critères, verdict et raison ; le signal « Offre ancienne ou recyclée » s'il s'applique.
- **Réponse** (`response-dossier.schema.json`) : lecture (attentes écrites ou sous-entendues avec leur citation, lecteur probable parmi RH, responsable technique, dirigeant de PME ou autre, ce qui compte le plus) ; arguments (exigence `R…`, preuves, force) ; points faibles (exigence `R…` ou aucune, parade ou « ne pas l'aborder ») ; lettres (angle, lecteur visé, arguments mis en avant `A…`, passage de l'offre utilisé, texte, avantages, inconvénients) ; recommandation (numéro de la lettre, raison, version du CV et raison).
- **Vérifications** (`DossierValidator`), une erreur rend la réponse invalide :
  - le schéma ;
  - 4 à 6 arguments, chacun sur une exigence de l'analyse, avec au moins une preuve qui existe dans le profil et n'est pas une compétence non revendiquée ;
  - chaque exigence de l'analyse avec un écart (petit ou net) a son point faible ;
  - 2 ou 3 lettres aux angles différents, chacune avec ses arguments (qui existent), au moins un avantage et un inconvénient, un lecteur visé ;
  - la longueur de chaque lettre, signature comprise, dans les bornes du profil (`writing_rules.letter.length_words`, 150 à 200 par défaut) ; un mot est une suite de caractères sans espace qui contient une lettre ou un chiffre (« l'offre » compte pour un mot, un tiret seul pour aucun) ;
  - une recommandation qui désigne une lettre existante et une version du CV du profil.
- Une citation introuvable dans l'offre est seulement retirée, avec un avertissement, comme pour l'analyse.
- Une réponse invalide est gardée (« invalide » dans le journal) et la seconde demande reçoit la liste des erreurs, longueurs comptées comprises ; une seconde réponse invalide fait échouer le dossier.
- **Signature** : Claude ne signe pas ; JobBrew ajoute à chaque lettre la signature du profil (`writing_rules.letter.signature`, ou le nom de l'identité). Le nom ne part jamais.
- **Ce qu'Emmanuel ne sait pas faire** (cahier : « signalé clairement ») : déduit par JobBrew, pas par Claude. Un point faible sur une exigence à écart net est marqué « À vérifier : pouvez-vous tenir le poste ? ».
- **Termes interdits** : cherchés après coup, jamais envoyés (décision 0068).

- Avantages : les règles chiffrables du cahier sont tenues par construction ; le nom reste sur l'ordinateur ; la même logique que l'analyse, déjà éprouvée.
- Inconvénients : la longueur exacte est la règle la plus souvent manquée par un modèle ; elle coûte parfois une seconde demande.

### B. Faire confiance au modèle, schéma seulement

- Avantages : moins de réponses refusées.
- Inconvénients : lettres trop longues, arguments sans preuve, écarts oubliés : exactement ce que le cahier veut éviter.

### C. Envoyer le nom pour que Claude signe

- Avantages : lettre complète sortie du modèle.
- Inconvénients : contraire à la décision 0056 et à PRIVACY.md (profil « sans nom ») ; aucun gain, la signature est un texte fixe.

## Décision

Option A. Prompts `response-dossier-1` et `letter-regeneration-1` dans `resources/prompts/`, avec leur schéma, les mêmes pour les deux pilotes.

## Conséquences

- `response_dossiers` reçoit la lettre recommandée, la raison du CV et les avertissements ; `letter_versions` reçoit le passage de l'offre utilisé, la version d'origine d'une régénération et l'appel à l'IA.
- PRIVACY.md dit que les règles d'écriture et l'analyse de l'offre partent aussi vers Claude.
- Le dossier de démonstration est écrit à la main et passe par le même validateur.
- Retour en arrière facile : `DossierValidator`, `ProfileDigest`, les prompts.
