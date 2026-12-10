# 0040 — Dédoublonnage, republications et seuils réglables

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : proposée

## Contexte

Le cahier fixe les critères : même identifiant source, même URL canonique ou même empreinte (entreprise, intitulé, ville normalisés) ; une offre revenue avec un nouvel identifiant ou une nouvelle date est une republication ; un texte intégral presque identique (au-dessus de 90 %, réglable) aussi ; signal « Offre ancienne ou recyclée » au-delà de 60 jours ou de 3 republications, seuils réglables. Restaient à préciser : la mesure de similarité, l'empreinte d'une offre sans entreprise, et la frontière entre doublon et republication.

## Options étudiées

### A. Coefficient de Dice sur les paires de mots consécutifs (retenue)

Les deux textes sont ramenés en minuscules sans accents ni ponctuation, puis comparés par leurs paires de mots. 1,0 pour le même texte ; quelques mots changés (intitulé, lieu) dans une offre de 400 mots laissent le score au-dessus de 0,95 ; dans les tests, une autre offre de la même entreprise tombe sous 0,3.

- Avantages : rapide (comparaison avec toutes les offres connues de longueur voisine) ; sensible à l'ordre des mots ; le seuil se lit comme un pourcentage.
- Inconvénients : une mesure parmi d'autres ; le seuil de 90 % devra peut-être bouger à l'usage.

### B. Mots isolés (sac de mots)

- Avantages : très simple.
- Inconvénients : deux offres d'une même entreprise, qui partagent sa présentation, se ressemblent trop.

### C. Plus longue sous-séquence commune ou `similar_text`

- Avantages : mesure classique.
- Inconvénients : coût quadratique, lent sur des textes longs.

## Décision

Option A, avec ces règles :

- Ordre de recherche : identifiant à la même source (offre ou apparition), URL canonique, empreinte, texte (empreinte exacte du texte, puis similarité).
- Empreinte : entreprise sans forme juridique, intitulé sans « H/F » ni contrat ni petits mots, code INSEE de la ville. Sans entreprise (alertes Free-Work), sans intitulé ou sans ville, pas d'empreinte : trop d'offres la partageraient.
- Même source, nouvel identifiant ou nouvelle date de publication, ou texte presque identique : republication. Autre source : doublon. Même identifiant et même date : simple « vue à nouveau », sans nouvelle apparition ; seule la dernière vue avance.
- Une offre connue reçoit ce qui lui manque (entreprise, salaire, réponse brute…) sans rien écraser ; un nouveau texte s'ajoute et `description` reprend le plus long.
- Les trois seuils sont dans la table `settings` (`repost_similarity_threshold` 90, `recycled_offer_days` 60, `recycled_offer_reposts` 3), modifiables dans « Paramètres ». « En ligne depuis » part de la date la plus ancienne entre publication et première vue.

## Conséquences

- Une republication met à jour l'historique sans nouvelle analyse ; une offre écartée le reste.
- La comparaison de textes se fait en binaire : un texte qui ne diffère que par la casse ou les accents est gardé comme nouvelle version.
- Retour en arrière facile : tout est dans `OfferIngestor` et `TextSimilarity`.
