# 0057 — Journal, cache, budget et plafond des appels à l'IA

- **Date** : 2026-12-11
- **Étape** : 5 — Analyse IA
- **Statut** : proposée

## Contexte

Le cahier fixe : « une seule analyse par offre (cache par empreinte) » ; chaque appel journalisé dans `ai_calls` avec ses jetons et son coût estimé ; avec `anthropic_api`, un budget mensuel en euros ; avec `claude_code`, un plafond d'appels par jour ; « une fois la limite atteinte, les appels s'arrêtent et Emmanuel est prévenu ». Il ne dit ni ce qu'est l'empreinte, ni ce que deviennent les offres en attente, ni comment prévenir avant les notifications de l'étape 6.

## Options étudiées

### A. Une passerelle commune aux deux pilotes (retenue)

`AiGateway` :

1. **Cache** : l'empreinte est le SHA-256 de tout ce qui fait la réponse (tâche, modèle, effort, version du prompt, consignes et profil, texte, schéma), sans le pilote. Une requête déjà réussie n'est pas renvoyée ; « Relancer l'analyse » la renvoie exprès. Une offre analysée n'est pas réanalysée quand un autre texte arrive.
2. **Avant l'appel** : pilote configuré ; aucune pause demandée par Claude ; limite non atteinte. Sinon rien ne part et le travail attend (`AiUnavailable`).
3. **Journal** : l'appel est écrit avant l'envoi (« en cours »), sous un verrou, pour qu'un second processus ne passe pas la dernière unité du plafond. Puis : statut (réussi, invalide, échec), réponse telle que reçue, erreur, jetons (dont cache), coût en dollars et en euros, durée.
4. **Limites** : abonnement, nombre d'appels depuis minuit, tous statuts confondus (40 par défaut) ; API, somme des coûts estimés depuis le premier du mois (20 € par défaut). Le coût est calculé sur les prix publics (décision 0053) au taux de `AI_USD_TO_EUR` (0,93 par défaut ; Banque de France, 04/12/2026 : 1 € = 1,0801 $). Avec l'abonnement, il dit ce que l'appel aurait coûté avec l'API.
5. **Pause** : quand Claude demande d'attendre (limite d'usage de l'abonnement, 429, 529), aucun appel pendant 30 minutes.
6. **Prévenir** : la liste des offres et « Paramètres » disent pourquoi rien ne part ; la fiche d'une offre en attente en donne la raison. La notification par e-mail viendra avec le webhook `notify` (étape 6).
7. **Reprise** : `ai:process-pending`, tous les quarts d'heure, remet en file les offres et e-mails en attente quand plus rien ne bloque.

- Avantages : mêmes règles pour les deux pilotes ; aucun appel perdu à attendre une limite ; tout appel est retrouvable avec sa réponse.
- Inconvénients : deux tables de prix et un taux de change à tenir à jour ; le coût de l'abonnement reste une estimation.

### B. Journaliser après l'appel seulement

- Avantages : plus simple.
- Inconvénients : deux tâches simultanées peuvent dépasser le plafond ; un appel interrompu ne laisse aucune trace.

### C. Empreinte = celle de l'offre (entreprise, intitulé, ville)

- Avantages : la notion du dédoublonnage.
- Inconvénients : une offre sans entreprise n'a pas d'empreinte (décision 0040) ; un profil modifié ou un autre modèle donneraient la même clé qu'avant.

## Décision

Option A. Les réglages du pilote, du modèle, de l'effort, du budget et du plafond sont dans la table `settings`, modifiables dans « Paramètres ».

## Conséquences

- Colonnes ajoutées à `ai_calls` (statut, essai, version du prompt, effort, empreinte, jetons du cache, coût en dollars, réponse, erreur, fin) et à `offers` (état de l'analyse, erreur, appel, date).
- Les tests ne joignent jamais Claude : `phpunit.xml` vide le jeton et la clé, et `tests/TestCase.php` met deux faux pilotes non configurés en place.
- Retour en arrière facile ; les valeurs par défaut se changent sans code.
