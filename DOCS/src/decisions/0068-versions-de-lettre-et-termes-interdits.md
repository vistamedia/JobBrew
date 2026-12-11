# 0068 — Versions de lettre : choisir, modifier, régénérer, termes interdits

- **Date** : 2026-12-11
- **Étape** : 7 — Dossier de réponse et suivi
- **Statut** : proposée

## Contexte

Le cahier : « Emmanuel choisit une version, la modifie, ou en régénère une avec une consigne. Chaque version reste enregistrée avec sa date ; le texte final est copié dans la candidature. » Et : « Après chaque génération, Laravel cherche les termes interdits listés en base. S'il en trouve, la fiche affiche un avertissement et la lettre n'est pas proposée à la copie avant correction. » La liste reste hors du dépôt et n'est jamais envoyée à Claude (décision 0056). Le cahier ne dit pas comment se cherche un terme, ni ce que devient une version régénérée.

## Options étudiées

### A. Chaque version garde son texte d'origine ; recherche à l'affichage, sans majuscules ni accents (retenue)

- **Régénérer** : une nouvelle version s'ajoute au dossier, avec la consigne, la version d'origine (`based_on_id`) et son appel à l'IA. Claude reçoit l'offre, l'analyse, les arguments du dossier et la version d'origine telle qu'Emmanuel l'a peut-être modifiée. Mêmes règles et même validation qu'une lettre du dossier.
- **Modifier** : le texte modifié va dans `edited_body` ; le texte de Claude (`body`) ne change jamais. « Revenir au texte de Claude » efface la modification.
- **Choisir** : une seule version choisie par offre, tous dossiers confondus. Le choix copie le texte final (modifié, sinon d'origine) dans la candidature (`cover_letter`, `letter_version_id`) ; une modification de la version choisie y est recopiée. Sans candidature (offre devenue « Oui » ou « Peut-être » avant l'étape 5, par exemple), le choix la crée « À valider ».
- **Termes interdits** : cherchés dans le texte final de chaque version à chaque affichage et à chaque enregistrement, avec la liste du moment (`profile_settings.forbidden_terms`) : sans majuscules ni accents, par mots entiers (« Passionnée » trouve « passionnée », pas « passionnant »). Une version qui en contient affiche l'avertissement avec les termes trouvés ; « Copier » et « Choisir » sont remplacés par « Corrigez d'abord » ; « Valider » refuse une lettre choisie qui en contient (elle a pu être modifiée après coup). Rien n'est envoyé à Claude pour cela.
- **Copier** : dans le navigateur (presse-papiers), le texte final avec sa signature, sans passer par le serveur.

- Avantages : une liste modifiée vaut aussitôt pour toutes les lettres ; rien n'est perdu ; le texte copié dans la candidature est toujours celui qu'Emmanuel voit.
- Inconvénients : la recherche se refait à chaque affichage (quelques lettres, coût négligeable).

### B. Résultat de la recherche enregistré au moment de la génération

- Avantages : calculé une fois.
- Inconvénients : faux après une modification du texte ou de la liste ; une colonne de plus à tenir à jour.

### C. Terme interdit trouvé = réponse invalide, redemandée à Claude

- Avantages : la lettre arrive propre.
- Inconvénients : Claude ne connaît pas la liste (elle contient des noms à ne pas publier) et ne saurait pas quoi corriger ; le cahier prévoit un avertissement, pas une nouvelle demande.

## Décision

Option A.

## Conséquences

- `letter_versions` : `based_on_id`, `ai_call_id`, `offer_quote` (passage de l'offre sur lequel la lettre s'appuie).
- Service `ForbiddenTerms`, testé avec la liste fictive de la démonstration ; la liste réelle reste dans la base d'Emmanuel.
- Retour en arrière facile.
