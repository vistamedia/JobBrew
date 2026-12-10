# 0045 — Lecture du site de France Travail par un robot transparent

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : validée par Emmanuel (le principe) ; modalités proposées

## Contexte

Le cahier prévoit l'API France Travail « Offres d'emploi » comme source principale. Au début de l'étape 4 :

- l'API n'est plus au catalogue de francetravail.io. La fiche data.gouv.fr de l'API (mise à jour le 20/10/2026) indique : « L'API Offre d'emploi de France Travail n'est actuellement plus exposée sur www.francetravail.io le temps d'une analyse des modalités de distribution et de réutilisation du service ». L'accès se demande au cas par cas ; les particuliers en sont exclus ;
- l'application « JobBrew » créée par Emmanuel n'a donc aucune API autorisée, et la demande de jeton est refusée (`invalid_client`).

Emmanuel veut voir les offres France Travail plusieurs fois par jour pour postuler tout de suite. Les alertes e-mail de France Travail ne partent qu'une fois par jour, à minuit : les offres publiées dans la journée arriveraient trop tard.

Ce que disent les textes de France Travail, relevés le 10/12/2026 :

- conditions générales d'utilisation de francetravail.fr (mise à jour du 19/02/2024) : aucune clause sur les robots, la collecte automatisée ou l'extraction. Article 7 : hors marque et contenus de tiers, les contenus sont « des informations publiques librement réutilisables sous réserve du respect de la licence ouverte ». Article 3.2 : les offres sont mises à disposition des partenaires par une API et « pourront être réutilisées pour tout usage » ;
- `https://candidat.francetravail.fr/robots.txt` ferme aux robots, entre autres, toute adresse contenant `motsCles=` (recherche par mots-clés) et l'espace personnel. Les pages de résultats sans mots-clés, les fiches d'offre et les données qu'elles chargent restent ouvertes.

## Options étudiées

### A. Robot transparent piloté par n8n, sans recherche par mots-clés (retenue)

n8n lit les pages que Laravel lui désigne :

- pages de résultats de `candidat.francetravail.fr/offres/recherche`, par domaine professionnel (M18, « Informatique / Télécommunication »), lieu, rayon et contrats, triées par date, page par page (`range`) ;
- pour une offre retenue, le JSON que la fiche charge pour tout visiteur (`/api-descriptifoffre/offre/{id}`), qui donne le texte intégral, l'entreprise, le lieu, le contrat et le salaire.

Le robot se présente sous son nom (en-tête `User-Agent`, réglable dans `.env`), respecte robots.txt, attend 3 secondes entre deux requêtes et s'arrête à un plafond par passage. Il ne se connecte jamais à l'espace personnel.

- Avantages : offres fraîches à chaque passage ; aucune règle de France Travail enfreinte ; volume d'une personne qui consulte le site (quelques dizaines de requêtes par passage).
- Inconvénients : dépend de la structure des pages, qui peut changer ; la recherche par mots-clés étant fermée, le tri par mots-clés se fait dans Laravel, sur l'intitulé et l'extrait, puis sur le texte intégral.

### B. Robot qui imite un humain (délais aléatoires, navigateur simulé)

- Avantages : passe inaperçu.
- Inconvénients : imiter un humain sert à contourner les protections du site ; Claude Code refuse de le construire. Inutile de toute façon au volume prévu.

### C. Alertes e-mail de France Travail

- Avantages : source autorisée sans discussion, même chemin que LinkedIn et Free-Work.
- Inconvénients : un envoi par jour, à minuit ; extraits seulement.

### D. Attendre la réouverture de l'API

- Avantages : données structurées et documentées.
- Inconvénients : aucune date annoncée, et les particuliers sont exclus de l'accès.

## Décision

Option A. Règles du robot :

- Aucune adresse contenant `motsCles=`, `t:ac=`, `JSESSIONID`, ni aucun chemin de l'espace personnel ; un test vérifie chaque adresse produite contre les règles de robots.txt relevées.
- Pages de résultats lues du plus récent au plus ancien ; arrêt dès qu'une page ne contient aucune offre inconnue, à la fin de la liste, ou au plafond. Une recherche arrêtée avant sa fin (plafond atteint, page refusée ou illisible) retient la date d'où elle repart (`search_queries.resume_since`) : au passage suivant, elle relit les pages, offres connues comprises, jusqu'à cette date. Ainsi, après un long arrêt, tout finit par être lu.
- La période cherchée part du dernier passage réussi ; tant qu'aucun passage n'a réussi (Gmail pas encore connecté, par exemple), elle part du dernier passage où le robot a lu des pages, et des dernières 24 heures au tout premier.
- Une fiche n'est lue que pour une offre inconnue dont l'intitulé ou l'extrait contient un mot-clé de la recherche, ou dont l'intitulé contient un des mots larges de la recherche (« développeur », « full stack », « web »…) sans déclencher de filtre rédhibitoire, ou qui correspond à une offre d'alerte « À compléter » (décision 0049).
- Chaque réponse JSON d'une fiche est gardée octet pour octet dans `offer_payloads` ; chaque offre vue dans une page de résultats a sa ligne dans `search_results`, avec la raison pour laquelle sa fiche a été lue ou non.
- Une fiche lue pour un mot large n'est gardée comme offre que si son texte complet contient un mot-clé ; sinon sa réponse est conservée, marquée « hors recherche ».
- Le code de l'API (étape 3) reste en place, éteint, pour le jour où l'accès reviendrait.
- Premier essai réel, sans filtres de profil : 33 pages de résultats, 653 offres listées, 167 fiches lues, 11 offres gardées, plafond de 200 requêtes atteint. Les mots larges « chef de projet », « lead » et « développement » n'ont rien donné en 70 lectures : ils sont retirés de la liste par défaut.
- Premier passage réel, avec le profil d'Emmanuel : 53 pages de résultats, 1 042 offres listées, 255 écartées par un filtre sans être lues, 84 fiches lues, 13 offres gardées, 137 requêtes en 5 minutes. Les mots-clés ont donné 11 lectures et 10 offres ; le mot large « développeur » 67 lectures et 2 offres. Emmanuel peut le retirer dans « Recherches France Travail » s'il juge ces lectures inutiles.

## Conséquences

- `CLAUDE.md`, la décision 0002 et les documents autorisent désormais le site de France Travail, et lui seul, par ce robot.
- Le cahier des charges reste à mettre à jour par Emmanuel sur ce point.
- Un changement de structure du site fait échouer la lecture : l'erreur apparaît dans le journal des passages et le passage est marqué partiel.
- Retour en arrière facile : désactiver la source ou les recherches.
