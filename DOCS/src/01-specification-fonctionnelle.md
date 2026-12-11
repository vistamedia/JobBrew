# Spécification fonctionnelle

JobBrew assiste Emmanuel dans sa recherche d'emploi, sur deux volets. La **veille** récupère plusieurs fois par jour les offres ciblées, les conserve en entier et les trie. La **rédaction** prépare, pour chaque offre retenue, un dossier de réponse : lecture de l'offre, arguments, plusieurs versions de lettre avec leurs avantages et inconvénients. L'application n'envoie jamais rien.

Ce document reprend le cahier des charges du 9 décembre 2026 et suit ses évolutions. La dernière section indique ce qui est livré à chaque étape.

## Principes

Ces règles priment sur tout le reste.

- **Validation humaine obligatoire.** Le système n'envoie aucune candidature, aucun message, et ne remplit aucun formulaire. Emmanuel lit, corrige, valide et envoie lui-même.
- **Sources autorisées uniquement.** Site de France Travail, lu par un robot transparent qui respecte son fichier robots.txt (l'API « Offres d'emploi » n'est plus proposée, décision 0045), alertes e-mail des sites d'emploi, saisie manuelle. Aucune lecture automatique des pages de LinkedIn, Welcome to the Jungle, Free-Work ou d'autres sites : leurs conditions d'utilisation l'interdisent.
- **Conservation intégrale.** Chaque offre récupérée est gardée en entier, avec la réponse brute de France Travail ou l'e-mail d'origine. Elle n'est jamais supprimée : Emmanuel peut la relire après son retrait du site.
- **Le profil maître fait foi.** Compétences, niveaux, expériences, critères et interdits viennent du profil maître d'Emmanuel, chargé en base. Aucun texte généré ne contient un fait absent du profil maître.
- **Tout tourne en local**, dans Docker, sur l'ordinateur d'Emmanuel. Seules sortent les requêtes vers les sources, l'API d'IA et les notifications.
- **Projet vitrine.** Le code est publié sur GitHub ; les captures et la démonstration utilisent des données fictives.

## Périmètre de la V1

La V1 couvre la veille, la rédaction et le suivi des candidatures.

**Inclus**

- Collecte : site de France Travail (robot), alertes e-mail lues dans Gmail, saisie manuelle d'une offre (lien et texte collé) ; conservation intégrale de chaque offre et de chaque e-mail reçu.
- Dédoublonnage, filtres rédhibitoires, analyse et verdict par IA.
- Alerte immédiate pour chaque nouvelle offre « Oui », résumé à chaque passage.
- Back-office Filament : offres, fiche offre avec tableau des écarts, suivi des candidatures, relances, profil maître, journal des passages, paramètres.
- Dossier de réponse à la demande : lecture de l'offre, arguments et preuves, deux ou trois versions de lettre avec leurs avantages et inconvénients, version de CV recommandée.
- Export CSV des démarches, qui sert de journal pour France Travail.

**Exclu de la V1**

- L'envoi de candidatures, quelle que soit la version.
- La génération d'un CV PDF adapté à chaque offre (prévue en V2).
- La lecture des pages web des offres ailleurs que sur le site de France Travail.
- La prospection d'agences et d'entreprises pour la niche Joomla.
- Le multi-utilisateur et l'hébergement sur un serveur distant.

## Sources des offres

Trois sources alimentent l'outil. Le site de France Travail donne des offres complètes, les alertes e-mail donnent des extraits, et la saisie manuelle complète le reste.

### Site de France Travail

L'API « Offres d'emploi » de France Travail n'est plus proposée depuis l'automne 2026 (« le temps d'une analyse des modalités de distribution et de réutilisation du service »). Un robot lit donc le site public, à chaque passage (décision 0045).

- Les recherches sont définies dans l'application (« Réglages > Recherches France Travail ») et lues à chaque passage :
  - lieux : Paris et 10 km, Bouches-du-Rhône ;
  - domaine : Informatique / Télécommunication ;
  - contrats : CDI et CDD ;
  - mots-clés : PHP, Laravel, Joomla, Symfony, développeur web, chef de projet technique, lead developer ;
  - période : offres publiées depuis le dernier passage réussi.
- Le site ferme aux robots la recherche par mots-clés : le robot lit les pages de résultats par domaine, lieu et contrat, triées par date, et s'arrête dès qu'une page ne contient plus d'offre inconnue.
- Il lit la fiche complète d'une offre seulement si son intitulé ou son extrait contient un mot-clé, si son intitulé contient un mot large (« développeur », « full stack », « web »…), ou si elle correspond à une offre d'alerte qui attend son texte. Une offre lue pour un mot large n'est gardée que si son texte complet contient un mot-clé.
- Les offres écartées d'office par un filtre rédhibitoire, d'après leur intitulé, leur contrat et leur lieu, ne sont pas lues.
- Le robot se présente sous le nom JobBrew, attend 3 secondes entre deux requêtes, ne lit que des pages ouvertes aux robots et s'arrête à 200 requêtes par passage ; une recherche interrompue par ce plafond ou par une page illisible reprend au passage suivant là où elle s'était arrêtée. Pour chaque offre vue, l'écran du passage dit pourquoi sa fiche a été lue ou non.
- Les offres APEC, Indeed, HelloWork ou Cadremploi relayées par France Travail arrivent par ce canal.
- L'offre arrive complète (description, entreprise, contrat, salaire, compétences) : elle est analysée automatiquement.
- Si une page ne peut être lue, l'erreur est notée et le passage est marqué « partiel ».

### Alertes e-mail lues dans Gmail

Les alertes des sites d'emploi arrivent dans la boîte Gmail d'Emmanuel. Un filtre Gmail les garde hors du spam et leur applique le libellé « Offres ».

| Plateforme | Recherches | Fréquence |
| --- | --- | --- |
| LinkedIn | PHP en Île-de-France, à Aix-Marseille et en full remote ; Joomla et n8n dans toute la France ; l'alerte tirée des préférences du profil. Filtre « temps plein » | Quotidienne |
| Free-Work | PHP, Joomla et n8n, en CDI, toute la France | Chaque matin |
| Welcome to the Jungle | Alertes fermées par le site pendant sa refonte | Aucune pour l'instant |

- À chaque passage, n8n lit les e-mails du libellé « Offres » qui n'ont pas « Offres/traité », lus ou non, les transmet à l'application, puis leur applique le libellé « Offres/traité » une fois l'e-mail accepté. Un e-mail refusé reste sans ce libellé et sera relu au passage suivant.
- L'application extrait les offres de chaque alerte (souvent plusieurs par e-mail) : intitulé, entreprise, lieu, lien, extrait. La plateforme se reconnaît au domaine de l'expéditeur. Un e-mail sans offre, comme une newsletter, est marqué traité avec zéro offre, même s'il cite des offres sans rapport avec une alerte.
- LinkedIn donne l'intitulé, l'entreprise et le lieu ; Free-Work donne l'intitulé, les contrats, le salaire et le lieu, mais pas l'entreprise.
- Un e-mail d'une plateforme sans analyseur (Welcome to the Jungle, ou un autre site) passe par le repli IA : Claude liste les offres qu'il présente, et chacune n'est gardée que si son intitulé est écrit dans l'e-mail et son lien, s'il en a un, y figure tel quel (décision 0059). Les offres de Welcome to the Jungle ont leur source ; celles d'un autre site, la source « Autres alertes e-mail ».
- Une alerte ne contient qu'un extrait : l'offre reçoit le verdict provisoire « À compléter ». L'analyse complète se lance dès que le texte intégral est connu, soit retrouvé sur France Travail, soit collé par Emmanuel.
- Le système n'ouvre jamais les liens des alertes ; il les garde tels quels pour Emmanuel.

### Saisie manuelle

Un formulaire permet de saisir une offre : lien, intitulé, entreprise, lieu, texte de l'offre. Elle suit ensuite le même traitement que les autres.

### Conservation intégrale

- Rien de ce qui arrive n'est tronqué ni résumé : réponse brute de France Travail, octet pour octet, e-mail d'alerte complet (en-têtes, HTML, texte), texte collé tel quel.
- Chaque texte intégral d'une offre est conservé avec sa source et sa date. Un nouveau texte s'ajoute sans jamais remplacer l'ancien ; la fiche affiche le plus complet.
- Une offre n'est jamais supprimée : « Écarter » l'archive. Une offre retirée de France Travail reste consultable.

## Passages et notifications

Le robot passe cinq fois par jour, du lundi au samedi, et prévient Emmanuel dans les minutes qui suivent chaque nouvelle offre « Oui ».

**Passages**

- Horaires par défaut : 7 h 30, 10 h 30, 13 h 30, 16 h 30 et 19 h 30, modifiables dans les paramètres.
- Un bouton « Lancer un passage » déclenche un passage immédiat.
- n8n se réveille toutes les 30 minutes et demande à l'application s'il doit passer : oui si un horaire est atteint depuis le dernier passage réussi et n'a pas encore été tenté. Un passage en échec est retenté à l'horaire suivant, ou tout de suite par « Relancer ».
- Jamais deux passages à la fois. Un passage resté « en cours » plus d'une heure (n8n arrêté, ordinateur en veille) est marqué en échec.
- Un passage traite toutes les sources, puis enregistre son bilan : compteurs par source (reçues, nouvelles, filtrées, déjà connues, hors recherche), erreurs, statut (réussi, partiel, échec).
- Si l'ordinateur était éteint, le passage suivant reprend depuis le dernier passage réussi : rien n'est perdu. Au démarrage, si le dernier passage réussi date de plus de deux heures, un passage de rattrapage est lancé aussitôt.

**Notifications** (décisions 0061 à 0064)

- **Alerte immédiate** pour chaque nouvelle offre « Oui » : intitulé, entreprise, lieu, contrat, salaire, score, les deux phrases du verdict, lien vers l'offre d'origine. Elle part dès que l'analyse donne « Oui », souvent avant la fin du passage, car l'analyse commence dès qu'une offre arrive. Une offre n'a qu'une alerte, la première fois qu'elle devient « Oui », quel que soit ce qui a lancé l'analyse (passage, offre d'alerte complétée, texte collé, « Relancer l'analyse ») ; jamais pour un doublon, une republication ou une offre écartée.
- **Résumé de passage**, envoyé seulement s'il y a du nouveau en « Oui », « Peut-être » ou « À compléter » : quand le passage est terminé et que ses offres sont analysées, ou 30 minutes après sa fin si des analyses attendent encore (limite de l'IA), en le disant. Il donne les nombres par verdict, puis chaque offre, « Oui » d'abord, avec la raison du verdict et son lien.
- **Relances**, chaque matin au premier passage : les candidatures « Envoyée » dont la date de relance (10 jours après l'envoi) est atteinte. Elles reviennent chaque matin tant que la candidature reste « Envoyée ».
- **Limites de l'IA** : quand le plafond d'appels du jour, le budget du mois ou une pause demandée par Claude arrête les analyses, une notification le dit, une fois par jour (une fois par mois pour le budget).
- **Plage silencieuse** de 21 h à 7 h, réglable : ce qui arrive pendant la plage attend le premier passage qui la suit (le dimanche, sans passage, jusqu'au lundi matin ou à un « Lancer un passage »).
- **Canaux** : e-mail par défaut, et notification sur téléphone par Telegram ou ntfy si Emmanuel le choisit, dans « Paramètres ». n8n envoie ; l'application rédige les messages et ne fait qu'appeler n8n. Le lien vers la fiche JobBrew n'est que dans l'e-mail : il ne s'ouvre que sur l'ordinateur d'Emmanuel ; sur téléphone, seul le lien vers l'offre d'origine sert.
- Chaque notification est gardée avec la réponse de chaque canal : écran « Notifications ». « Envoyer un essai », dans « Paramètres », vérifie les réglages.

## Traitement d'une offre

Chaque offre passe par des étapes sans IA avant l'analyse : seules les offres complètes qui franchissent les filtres coûtent un appel d'analyse.

```mermaid
flowchart TD
    A[Offre reçue] --> B[Conservation intégrale]
    B --> C[Normalisation]
    C --> D{Déjà connue ?}
    D -- oui --> E[Nouvelle apparition : doublon ou republication]
    D -- non --> F{Filtre rédhibitoire ?}
    F -- oui --> G[Verdict « Non », règle en cause]
    F -- non --> H{Texte complet ?}
    H -- non --> I[« À compléter » : attend le texte]
    H -- oui --> J[Analyse par IA]
    J --> K[Oui]
    J --> L[Peut-être]
    J --> M[Non]
    K --> N[Alerte immédiate]
```

### Normalisation et dédoublonnage

- Chaque offre est ramenée aux mêmes champs : intitulé, entreprise, lieu, contrat, télétravail, salaire (texte brut, minimum et maximum annuels bruts quand ils sont lisibles), date de publication, source, lien d'origine sans paramètres de suivi. Un tarif journalier n'est pas un salaire.
- Deux offres sont la même si elles ont le même identifiant source, le même lien, ou la même empreinte (entreprise, intitulé et ville normalisés). Sans entreprise, il n'y a pas d'empreinte : trop d'offres la partageraient.
- Une offre vue sur une autre source est un doublon : elle s'ajoute comme nouvelle apparition de l'offre existante, sans nouvelle analyse ni notification. L'offre existante reçoit ce qui lui manquait (entreprise, salaire, texte complet), sans rien perdre.
- Une offre d'alerte retrouvée sur France Travail (même entreprise, même intitulé, même ville) reçoit le texte du site et devient complète.

### Republications

- Chaque apparition d'une offre est datée. Une offre déjà connue qui revient avec un nouvel identifiant ou une nouvelle date de publication compte comme une republication.
- Une republication est aussi reconnue quand le texte intégral est presque identique (similarité au-dessus de 90 %, seuil réglable dans « Paramètres »).
- La même offre revue avec le même identifiant et la même date n'est ni un doublon ni une republication : seule sa date de dernière vue change.
- Pour chaque offre : première vue, dernière vue, nombre de republications, durée en ligne.
- Signal « Offre ancienne ou recyclée » : en ligne depuis plus de 60 jours, ou republiée 3 fois ou plus (seuils réglables). Il s'affiche en badge sans changer le verdict : Emmanuel décide.

### Filtres rédhibitoires

Ces filtres, sans IA, sont lus dans le profil maître : chaque règle a ses mots-clés et ses exceptions, modifiables dans « Critères et textes ». Une offre filtrée reçoit le verdict « Non » avec la règle en cause et ce qui l'a déclenchée ; elle reste visible mais n'est ni analysée ni notifiée.

- Poste centré sur l'infrastructure, le réseau, les systèmes ou le DevOps.
- Stack principale autre que PHP : Java, .NET, Python, Go, etc.
- Framework non maîtrisé exigé à un niveau confirmé : Symfony, React, Vue, Angular.
- Contrat freelance, portage, stage ou alternance.
- Lieu hors de Paris et 10 km et de la région Marseille / Aix-en-Provence, sans télétravail complet.
- Salaire maximum affiché sous le plancher de 40 000 € brut par an.

Précisions :

- L'infrastructure, la stack et le framework se lisent dans l'intitulé, qui dit sur quoi le poste est centré.
- Le contrat se lit dans le champ contrat ou, s'il manque (LinkedIn), dans l'intitulé. Une offre « CDI, Freelance » passe.
- Le lieu se mesure à vol d'oiseau, d'après une table des communes de France. Un lieu trop vague (« Île-de-France », « France ») ne déclenche pas le filtre.
- Un extrait d'alerte passe par les mêmes filtres, sur son intitulé, son contrat et son lieu. S'il les franchit, il reçoit « À compléter ».

### Verdict

| Verdict | Condition |
| --- | --- |
| Oui | Toutes les exigences couvertes au niveau demandé, au plus un petit écart, critères respectés |
| Peut-être | Un écart net, ou un critère à négocier (salaire absent, télétravail partiel) |
| Non | Un critère rédhibitoire, ou deux écarts nets |
| À compléter | Extrait d'alerte seulement, en attente du texte complet |

L'analyse produit aussi un score de 0 à 100 pour trier les offres d'un même verdict. Les offres « Oui » et « Peut-être » entrent dans le suivi avec le statut « À valider ».

### Analyse par IA

Claude analyse chaque offre complète qui franchit les filtres, à partir du profil maître lu en base au moment de l'appel (décisions 0053 à 0058).

- **Pilotes.** Au choix dans « Paramètres » : « Claude Code (abonnement) », la CLI officielle avec le jeton de l'abonnement d'Emmanuel, ou « API Anthropic », une clé d'API facturée à l'usage. Modèle par défaut : Claude Opus 5.5, effort moyen.
- **Données envoyées.** Le texte de l'offre et le profil maître : disponibilité, langues, compétences et niveaux, compétences non revendiquées, expériences et réalisations, formation, critères de recherche, règles de verdict, règles « Ce qui ne doit jamais être écrit ». Jamais le nom, le téléphone, l'adresse, l'e-mail ni les termes interdits.
- **Tableau des écarts.** Pour chaque exigence de l'offre : le niveau demandé, le niveau du profil maître, les preuves (chacune est une ligne citée du profil) et l'écart : aucun, petit écart, écart net. Le niveau du profil vient toujours de la base : il n'est jamais surestimé. Puis les critères : lieu, contrat, salaire, télétravail, poste et technologies, chacun conforme, à négocier ou rédhibitoire.
- **Contrôles.** La réponse doit suivre son schéma JSON et les règles du verdict ci-dessus ; un écart n'est jamais plus petit que la différence des niveaux ; chaque preuve citée existe. Une réponse invalide a droit à une seconde demande, qui lui dit ce qui n'allait pas ; une seconde réponse invalide, ou trois erreurs d'appel, donnent le statut « Analyse en échec ».
- **Une seule analyse par offre.** Une requête déjà répondue n'est pas renvoyée ; une offre déjà analysée ne l'est pas de nouveau quand un autre texte arrive. « Relancer l'analyse » en demande une nouvelle.
- **Coûts.** Chaque appel est gardé dans le journal `ai_calls`, avec sa réponse, ses jetons, son coût estimé et sa durée. Avec l'abonnement, un plafond d'appels par jour (40 par défaut) ; avec l'API, un budget mensuel (20 € par défaut). Une limite atteinte arrête les appels : les offres restent « À analyser », la liste des offres et « Paramètres » en donnent la raison, une notification prévient Emmanuel, et l'analyse reprend seule dès que la limite est levée.

## Écrans

Filament est le poste de travail d'Emmanuel, en français, avec un seul compte.

| Écran | Contenu | Actions |
| --- | --- | --- |
| Connexion | Adresse e-mail et mot de passe ; ni inscription ni « mot de passe oublié » | Se connecter |
| Tableau de bord | Dernier passage (heure, statut, nouvelles offres) et prochain horaire ; nouvelles offres depuis la veille par verdict ; candidatures par statut ; relances dues | Lancer un passage ; chaque nombre ouvre la liste filtrée |
| Candidatures | Suivi par statut, en liste et en tableau Kanban ; offre, verdict, lettre choisie, CV, dates d'envoi et de relance (relance due en rouge), notes ; juste sous le tableau de bord dans le menu, avec le nombre de relances dues | Changer de statut (date et note), marquer envoyée, notes, glisser une carte d'une colonne à l'autre, ouvrir le dossier de l'offre, exporter les démarches en CSV |
| Offres | Liste triée par date puis score ; filtres verdict, statut, source, période, offres recyclées, écartées | Ouvrir l'offre, saisir une offre, coller l'offre complète, relancer l'analyse, écarter, restaurer |
| Fiche offre | Onglet « Offre et analyse » : verdict et raison, tableau exigence / niveau demandé / niveau d'Emmanuel / preuve / écart, critères, texte intégral et ses versions, e-mail ou réponse API d'origine, sources où l'offre apparaît. Onglet « Dossier de réponse » : candidature et son historique, lecture de l'offre, arguments et preuves, points faibles, versions de lettre côte à côte, recommandation | Coller l'offre complète, relancer l'analyse, préparer le dossier, régénérer une version avec une consigne, choisir, modifier, copier une version, télécharger le CV recommandé, valider, marquer envoyée, changer de statut |
| E-mails d'alerte | E-mails reçus, comment chacun a été lu, offres extraites, texte, code HTML et en-têtes (jamais rendus) | Ouvrir |
| Profil maître | Compétences et niveaux, expériences, critères, filtres, termes interdits, versions du CV ; historique des modifications | Modifier ; chaque modification garde la version précédente, qui peut être comparée et restaurée |
| Passages | Journal des passages, compteurs par source, verdicts des nouvelles offres, robot France Travail, e-mails, erreurs, offres vues par le robot avec la raison de leur lecture | Lancer un passage, relancer un passage en échec ou partiel |
| Notifications | Alertes, résumés, relances et limites de l'IA envoyés, avec leur texte et la réponse de chaque canal ; filtres par type et statut | Envoyer un essai, envoyer maintenant (notification en attente), renvoyer sur les canaux en échec |
| Recherches France Travail | Lieu, rayon, domaine, contrats, mots-clés et mots larges de chaque recherche | Créer, modifier, désactiver |
| Paramètres | Horaires et jours de passage, canaux de notification et leurs adresses, plage silencieuse, pilote et modèle d'IA, budget mensuel, plafond d'appels par jour, seuils d'offre recyclée, consommation du mois | Modifier, envoyer une notification d'essai |

- « Marquer envoyée » enregistre la date d'envoi et calcule la relance à 10 jours (délai lu dans le profil maître), deux dates modifiables. Rien n'est envoyé par l'application.
- L'export CSV des démarches contient : date, entreprise, poste, lien, source, statut. Il sert de justificatif pour France Travail.

## Dossier de réponse

Le dossier, préparé à la demande pour une offre « Oui » ou « Peut-être », sert à réfléchir avant d'écrire. Il contient, dans cet ordre :

1. **Lecture de l'offre** : ce que le recruteur cherche (attentes écrites et sous-entendues), le lecteur probable (RH, responsable technique, dirigeant de PME) et ce qui compte le plus pour lui.
2. **Arguments** : quatre à six, chacun relié à une exigence de l'offre et à une preuve citée du profil maître, avec sa force.
3. **Points faibles** : les écarts de l'analyse, avec la parade possible ou le conseil de ne pas l'aborder. Ce qu'Emmanuel ne sait pas faire est signalé clairement.
4. **Versions de lettre** : deux ou trois, chacune construite sur un angle différent (par exemple expertise PHP et Joomla, conduite de projet et relation client, polyvalence et IA pour une PME), avec les arguments mis en avant, les avantages, les inconvénients et le lecteur visé.
5. **Recommandation** : la version conseillée et pourquoi, et la version de CV recommandée (développeur, PME ou ATS).

Règles de chaque lettre : 150 à 200 mots, vouvoiement, ton direct et sobre, signée Emmanuel DANAN ; une phrase précise sur le poste ou l'entreprise, tirée de l'offre ; disponibilité immédiate et proposition d'échange. Sont interdits les formules toutes faites (« passionné », « dynamique et motivé », « je me permets »), la répétition du CV et toute affirmation sur l'entreprise absente de l'offre.

Après chaque génération, l'application cherche les termes interdits du profil maître. S'il en trouve, la fiche affiche un avertissement et la lettre n'est pas proposée à la copie avant correction.

**Préparation** (décisions 0066 et 0067)

- « Préparer le dossier » n'existe que pour une offre « Oui » ou « Peut-être », analysée et non écartée. Claude reçoit l'offre, son analyse (exigences numérotées R1, R2…, critères, verdict) et le profil maître numéroté, avec en plus l'accroche, les règles d'écriture des lettres et les versions du CV ; jamais le nom, les coordonnées ni les termes interdits. La signature des lettres, lue dans le profil, est ajoutée par l'application.
- La préparation prend une à deux minutes, en file d'attente : l'onglet « Dossier de réponse » le dit et se met à jour seul. Si aucun appel à Claude ne peut partir (pilote non configuré, plafond du jour, budget du mois, pause demandée par Claude), rien n'est demandé et la raison s'affiche.
- La réponse est vérifiée avant d'être gardée : 4 à 6 arguments, chacun sur une exigence de l'offre et prouvé par des lignes du profil qui existent ; un point faible pour chaque écart de l'analyse ; 2 ou 3 lettres aux angles différents, chacune de 150 à 200 mots signature comprise (longueur lue dans le profil), avec ses arguments, ses avantages, ses inconvénients et son lecteur ; une lettre et une version du CV recommandées qui existent. Une réponse qui ne respecte pas ces règles est redemandée une fois, avec la liste des erreurs ; une seconde réponse invalide fait échouer la préparation, avec la raison.
- Un point faible sur une exigence à écart net est marqué « À vérifier : pouvez-vous tenir le poste sur ce point ? ».
- Un nouveau dossier ne remplace jamais le précédent : un sélecteur permet de relire les anciens.

**Versions de lettre** (décision 0068)

- **Choisir** : une seule version choisie par offre ; son texte final est copié dans la candidature.
- **Modifier** : le texte modifié remplace celui de Claude pour la copie et la candidature ; le texte de Claude reste gardé, et vider le champ le rétablit. Le nombre de mots s'affiche, en rouge hors des bornes du profil.
- **Régénérer** : Claude réécrit la version, telle qu'Emmanuel la voit, selon une consigne (« plus court », « insiste sur la relation client ») ; la nouvelle version s'ajoute au dossier avec sa consigne, sa date et la version d'origine.
- **Copier** : le texte final, signature comprise, va dans le presse-papiers.
- **Termes interdits** : cherchés sans majuscules ni accents, par mots entiers, à chaque affichage, avec la liste du moment. Une version qui en contient affiche l'avertissement ; ni « Copier » ni « Choisir » ne sont proposés avant correction, et « Valider » refuse une lettre choisie qui en contient.

## Suivi des candidatures

Les offres « Oui » et « Peut-être » entrent dans le suivi au statut « À valider » dès leur analyse ; une lettre choisie pour une autre offre l'y fait entrer aussi (décisions 0069 à 0071).

| Statut | Comment on y arrive |
| --- | --- |
| À valider | Analyse « Oui » ou « Peut-être », ou lettre choisie |
| Validée | « Valider » : Emmanuel approuve la lettre choisie et le CV qu'il enverra (le CV recommandé par défaut) |
| Envoyée | « Marquer envoyée » : date d'envoi, et date de relance calculée, toutes deux modifiables ; rien n'est envoyé |
| Relancée, Entretien, Refus, Abandonnée | « Changer de statut », ou carte glissée dans le tableau Kanban |

- Chaque changement de statut est gardé avec sa date (réglable) et une note facultative : c'est l'historique de la candidature, affiché dans l'onglet « Dossier de réponse ». Un retour en arrière est permis ; l'historique garde tout.
- Les relances du matin listent les candidatures « Envoyée » dont la date de relance est atteinte, tant qu'elles restent « Envoyée » ; « Relancée » ou tout autre statut les arrête.
- **Export des démarches** : un fichier CSV pour Excel en français (point-virgule, accents gardés), une ligne par démarche faite sur une candidature envoyée (envoi, relance, entretien, refus, abandon), de la plus ancienne à la plus récente, sur une période au choix ; colonnes date, entreprise, poste, lien, source, statut.

## Confidentialité et vitrine

Le code est publié sur GitHub (dépôt public `vistamedia/JobBrew`), sous licence GPL v3 (décision 0077) ; les données réelles restent sur l'ordinateur d'Emmanuel.

- **Hors du dépôt** : le profil maître et les CV (`storage/app/private/`), les sauvegardes (`backups/`), le fichier `.env` et ses secrets, les e-mails d'alerte réels, la liste des termes interdits, qui contient des noms à ne pas publier. Les offres, dossiers et lettres réels ne quittent jamais la base. Le prénom d'Emmanuel et ses critères de recherche (lieux, contrats, salaire, mots-clés) peuvent être publiés (décision 0020).
- **Démonstration** : `make seed-demo` charge un profil fictif (Camille Laurent, développeuse PHP à Lyon), des entreprises, des offres, des alertes, des passages, des candidatures et un dossier de réponse fictifs. Toutes les captures de la documentation et du README sont prises sur ces données, par les tests navigateur.
- **Qualité** : chaque écran et chaque parcours a son test dans un vrai navigateur ; à chaque push, l'intégration continue de GitHub construit l'image Docker et y lance Laravel Pint, le contrôle du schéma documenté et des PDF, puis tous les tests (décisions 0073 et 0074). Quand le profil réel est présent sur l'ordinateur, un test vérifie qu'aucun de ses textes n'est dans un fichier versionné.

## Parcours d'Emmanuel

- **Chaque jour** : il reçoit une alerte pour chaque offre « Oui », ouvre le tableau de bord, parcourt les nouvelles offres par verdict et écarte celles qui ne l'intéressent pas.
- **Offre d'alerte « À compléter »** : il ouvre le lien d'origine dans son navigateur, copie le texte et le colle dans la fiche ; l'analyse se lance.
- **Candidature** : il prépare le dossier de réponse, lit les points faibles, compare les versions, en choisit une, la modifie ou la régénère avec une consigne, la copie, télécharge le CV recommandé, valide, envoie lui-même sa candidature, puis la marque envoyée.
- **Suivi** : chaque matin, les relances dues arrivent ; il relance lui-même, passe la candidature en « Relancée », note les entretiens et les réponses, et exporte ses démarches pour France Travail au moment de son actualisation.

## État de réalisation

| Étape | Livrable | État |
| --- | --- | --- |
| 1. Socle Docker | Conteneurs, Laravel et Filament, connexion, `Makefile`, documentation et `make docs` | Livrée |
| 2. Données et profil maître | Modèle de données, profil maître dans Filament avec son historique, données de démonstration | Livrée |
| 3. Ingestion | API d'ingestion, conservation intégrale, normalisation, dédoublonnage, filtres, analyseurs d'alertes, écrans des offres | Livrée |
| 4. Workflows n8n | Passages planifiés et manuels, robot France Travail, Gmail, rattrapage, journal des passages | Livrée |
| 5. Analyse IA | Pilotes `claude_code` et `anthropic_api`, analyse et tableau des écarts, verdicts, scores, journal, budget et plafond, repli IA des e-mails | Livrée |
| 6. Notifications | Alertes, résumés, relances, limites de l'IA, plage silencieuse, canaux e-mail, Telegram et ntfy | Livrée |
| 7. Dossier de réponse et suivi | Dossiers, versions de lettre, termes interdits, candidatures en liste et en Kanban, historique, export CSV, tableau de bord complet | Livrée |
| 8. Vitrine | README, captures, relecture des documents, intégration continue | Livrée |

La V1 livrée comprend :

- la connexion, et un tableau de bord avec le dernier passage, les nouvelles offres par verdict, les candidatures par statut et les relances dues ;
- les écrans du profil maître et leur historique ;
- les passages : planifiés cinq fois par jour, manuels, de rattrapage ; le robot du site de France Travail ; la lecture des alertes Gmail ; le journal des passages, avec les verdicts des nouvelles offres ;
- la conservation intégrale, la normalisation, le dédoublonnage, les republications, les six filtres rédhibitoires, les analyseurs LinkedIn et Free-Work, et le repli IA pour les autres plateformes ;
- l'analyse par Claude des offres complètes, par l'abonnement ou par l'API : tableau des écarts, verdict, raison, score, entrée dans le suivi « À valider » des offres « Oui » et « Peut-être » ; le journal des appels, le plafond par jour et le budget par mois ;
- les notifications : alerte pour chaque nouvelle offre « Oui », résumé de passage, relances du matin, limites de l'IA, plage silencieuse ; par e-mail, Telegram ou ntfy, envoyées par n8n ; leur journal et l'essai des réglages ;
- le dossier de réponse, préparé par Claude à la demande : lecture de l'offre, arguments prouvés, points faibles, deux ou trois versions de lettre côte à côte à choisir, modifier, copier ou régénérer avec une consigne, contrôle des termes interdits, lettre et CV recommandés ;
- le suivi des candidatures : valider, marquer envoyée (relance calculée), changer de statut, historique daté, liste et tableau Kanban, export CSV des démarches ;
- les écrans « Candidatures » (liste et tableau), « Offres » (liste, fiche en deux onglets : offre et analyse, dossier de réponse ; saisie, collage du texte complet, relance de l'analyse), « E-mails d'alerte », « Passages », « Notifications », « Recherches France Travail » et « Paramètres » (dont l'IA, la consommation du mois et les notifications) ;
- la vitrine : README en français avec un résumé en anglais, captures prises par les tests sur la démonstration fictive, 7 documents PDF, intégration continue GitHub Actions à chaque push.

Les e-mails partent par le serveur SMTP réglé dans n8n : Mailpit (`127.0.0.1:8462`) tant qu'Emmanuel n'y a pas mis le sien.
