# 0067 — Préparation du dossier en file d'attente, et son état

- **Date** : 2026-12-11
- **Étape** : 7 — Dossier de réponse et suivi
- **Statut** : proposée

## Contexte

Le dossier se prépare « sur demande, pour les offres Oui ou Peut-être », avec des « appels en file d'attente, avec délai maximum et nouvelle tentative ». Un dossier, trois lettres comprises, demande à Claude bien plus de texte qu'une analyse : une à deux minutes. Une requête web de cette durée dépasserait les délais de nginx et de PHP-FPM. Le cahier ne dit pas que faire quand une limite de l'IA est atteinte au moment de la demande, ni s'il faut prévenir Emmanuel quand le dossier est prêt.

## Options étudiées

### A. Tâches sur la file `ai`, état sur l'offre, fiche qui se met à jour seule (retenue)

- « Préparer le dossier » et « Régénérer » placent une tâche (`PrepareDossier`, `RegenerateLetter`) sur la file `ai`, une seule à la fois par offre. L'offre note le travail en cours ou en échec : `dossier_status` (« En préparation », « Échec »), `dossier_task` (préparation, ou régénération de telle version avec telle consigne) et `dossier_error`.
- La fiche le montre dans l'onglet « Dossier de réponse » et se recharge toutes les 5 secondes tant que Claude travaille ; les boutons qui lanceraient un second travail sont masqués.
- Avant de placer la tâche, JobBrew vérifie qu'un appel peut partir (pilote configuré, plafond, budget, pause). Sinon rien n'est demandé et la raison s'affiche : c'est une action d'Emmanuel, pas un travail de fond à reprendre plus tard. Si la limite tombe entre-temps, le travail passe « Échec » avec la raison.
- Une erreur d'appel : trois essais (après 30 secondes, puis 2 minutes), puis « Échec ». Deux réponses invalides : « Échec » tout de suite.
- Un dossier ne remplace jamais le précédent : « Préparer un nouveau dossier » en ajoute un, et un sélecteur permet de relire les anciens. La demande repart toujours vers Claude, même identique (pas de cache) : redemander, c'est vouloir autre chose.
- Aucune notification « dossier prêt » : Emmanuel l'a demandé devant l'écran, la fiche se met à jour.
- Le dossier n'est proposé que pour une offre « Oui » ou « Peut-être », analysée, non écartée.

- Avantages : aucune requête web longue ; un seul travail à la fois, donc aucun dossier en double ; un refus immédiat et expliqué quand la limite est atteinte.
- Inconvénients : trois colonnes de plus sur `offers` ; la fiche interroge le serveur pendant la préparation.

### B. Appel direct pendant la requête, sans file

- Avantages : résultat affiché dès le clic.
- Inconvénients : une à deux minutes de requête, au-delà des délais de nginx et de PHP-FPM ; contraire au cahier (« en file d'attente »).

### C. Ligne de dossier créée vide à la demande, remplie par la tâche

- Avantages : l'état vit avec le dossier.
- Inconvénients : un dossier sans lecture ni arguments, qui oblige à rendre facultatives les colonnes du cahier ; rien pour la régénération d'une seule version.

## Décision

Option A.

## Conséquences

- Migration : `offers.dossier_status`, `offers.dossier_task`, `offers.dossier_error`.
- Les tâches tournent avec le délai des analyses (deux appels et une marge) ; les appels sont journalisés dans `ai_calls` sous les tâches « Dossier de réponse » et « Nouvelle version de lettre », et comptent dans le plafond et le budget.
- « Paramètres » compte les dossiers dans la consommation du mois.
- Retour en arrière facile.
