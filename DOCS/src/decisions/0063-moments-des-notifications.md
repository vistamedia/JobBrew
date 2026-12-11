# 0063 — Quand notifier : alerte, résumé, relances, limites, plage silencieuse

- **Date** : 2026-12-11
- **Étape** : 6 — Notifications
- **Statut** : proposée

## Contexte

Le cahier fixe : une **alerte immédiate** « pour chaque nouvelle offre Oui » (intitulé, entreprise, lieu, contrat, salaire, deux lignes sur le verdict, lien vers l'offre d'origine) ; un **résumé de passage** « seulement s'il y a du nouveau en Oui, Peut-être ou À compléter » ; les **relances** « chaque matin au premier passage » ; une **plage silencieuse** de 21 h à 7 h où « les alertes attendent le premier passage du matin » ; Emmanuel « prévenu » quand une limite de l'IA est atteinte. Critère d'acceptation : « une offre Oui déclenche une alerte dans les 5 minutes qui suivent le passage ».

Mais le verdict vient de l'analyse, faite en file après l'ingestion, souvent après la fin du passage ; une offre peut aussi devenir « Oui » hors passage (texte collé, « Relancer l'analyse », offre d'alerte complétée par le robot).

## Options étudiées

### A. Chaque notification à l'instant où son contenu est connu (retenue)

- **Alerte** : à la fin de la tâche `AnalyzeOffer`, la première fois qu'une offre reçoit le verdict « Oui », quel que soit ce qui a lancé l'analyse (passage, offre d'alerte complétée, texte collé, « Relancer l'analyse »). Jamais deux fois pour la même offre, même si elle repasse par « Peut-être » ; jamais pour une offre écartée ; jamais pour un doublon ou une republication, qui ne sont pas réanalysés.
- **Résumé** : quand le passage est terminé et que tout ce qu'il a apporté est traité (pages et e-mails lus, offres analysées ou en échec), vérifié à chaque recalcul des compteurs du passage. Si une analyse attend encore 30 minutes après la fin (limite de l'IA, pause demandée par Claude), le résumé part quand même et dit combien d'offres attendent, et pourquoi. Il n'est envoyé que si les offres créées par le passage comptent au moins un « Oui », un « Peut-être » ou un « À compléter », et une seule fois par passage (`runs.summarized_at`) ; les passages d'avant l'étape 6 sont marqués comme déjà résumés. Contenu : les nombres par verdict, puis les offres concernées, « Oui » d'abord, chacune avec son lien.
- **Relances** : au début du premier passage du jour hors de la plage silencieuse, s'il y a des candidatures « Envoyée » dont la date de relance est atteinte ; une fois par jour au plus. Tant qu'une candidature reste « Envoyée », elle revient chaque matin : la passer en « Relancée » (étape 7) l'arrête.
- **Limites de l'IA** : quand la passerelle refuse un appel, une notification par jour pour le plafond d'appels, par mois pour le budget, par jour quand Claude demande d'attendre. Pas pour un pilote sans jeton : c'est un état de l'installation, affiché dans « Paramètres » et la liste des offres, et le résumé de passage dit que les offres attendent.
- **Plage silencieuse** (21:00 à 07:00 par défaut, réglable ; même heure de début et de fin : aucune plage) : une notification créée pendant la plage est « En attente », puis envoyée au début du premier passage qui démarre hors de la plage, planifié, manuel ou de rattrapage, comme le dit le cahier. Un jour sans passage (le dimanche par défaut), elle attend le premier passage suivant, ou un « Lancer un passage ». L'essai des notifications n'attend jamais.

- Avantages : une alerte part dès que le verdict est connu, souvent avant la fin du passage (l'analyse commence dès qu'une offre arrive) ; le résumé contient les vrais verdicts ; aucune offre « Oui » sans alerte, quel que soit son chemin.
- Inconvénients : l'alerte d'une analyse qu'Emmanuel lance lui-même lui arrive aussi, alors qu'il est devant l'écran ; le délai de l'alerte dépend de la durée des analyses en file.

### B. Tout envoyer avec le bilan du passage (`runs/{id}/finish`)

- Avantages : un seul moment, un seul message.
- Inconvénients : au bilan, la plupart des analyses ne sont pas finies : le résumé n'aurait aucun « Oui » et les alertes manqueraient.

### C. Pas d'alerte pour une analyse lancée à la main (texte collé, « Relancer l'analyse »)

- Avantages : pas de message sur une offre qu'Emmanuel regarde déjà.
- Inconvénients : le verdict arrive après coup, Emmanuel peut avoir changé d'écran ; une offre « Oui » n'aurait alors aucune alerte.

### D. Plage silencieuse levée à 7 h par le planificateur, sans attendre un passage

- Avantages : ne dépend pas des passages ; le dimanche, l'alerte part à 7 h.
- Inconvénients : s'écarte du texte du cahier (« attendent le premier passage du matin ») ; une seconde horloge à tenir.

## Décision

Option A.

## Conséquences

- `AnalyzeOffer` appelle `OfferAlert` ; `RunCounts` appelle `RunSummaries` après chaque recalcul ; `should-run` libère les notifications en attente et prépare les relances quand il crée un passage ; `AiGateway` signale les limites par l'événement `AiLimitReached`.
- `notifications:process`, toutes les 5 minutes : résumés des passages finis depuis 30 minutes, réessais des envois que n8n n'a pas pris.
- Délai mesuré pour le critère d'acceptation : voir le document 02 (section « Notifications ») et le résumé de l'étape 6.
- Retour en arrière facile : chaque moment est un appel isolé.
