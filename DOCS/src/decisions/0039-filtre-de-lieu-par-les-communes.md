# 0039 — Filtre de lieu par une table des communes versionnée

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : proposée

## Contexte

Le filtre écarte une offre hors de Paris et 10 km et de la région Marseille / Aix-en-Provence, sans télétravail complet. France Travail donne la commune et ses coordonnées ; une alerte ne donne qu'un texte (« Montreuil, Île-de-France, France », « 38100, Grenoble, Auvergne-Rhône-Alpes »). La méthode doit se tester sans réseau.

## Options étudiées

### A. Table des communes de France, avec leur centre, versionnée dans le dépôt (retenue)

`database/data/geo/communes.csv.gz` (35 000 communes, 650 Ko, Licence Ouverte de l'État, tirée de geo.api.gouv.fr) donne le centre, le département et les codes postaux de chaque commune. Le lieu d'une alerte est retrouvé par son nom, son code postal et sa région ; la distance se calcule à vol d'oiseau. Un lieu du profil est une ville et son rayon, un département entier, ou le télétravail complet.

- Avantages : précis (Montreuil est à 7 km du centre de Paris) ; aucun appel réseau ; le même calcul sert à l'empreinte (code INSEE de la ville).
- Inconvénients : un fichier de données à mettre à jour de temps en temps ; 150 ms de chargement au premier usage d'un processus.

### B. Liste de noms de villes par zone, saisie dans le profil

- Avantages : aucune donnée externe.
- Inconvénients : il faudrait lister à la main les dizaines de communes à moins de 10 km de Paris ; une ville oubliée écarte une bonne offre.

### C. Géocodage en ligne de chaque lieu

- Avantages : toujours à jour.
- Inconvénients : appel réseau à chaque offre, tests dépendants du réseau, donnée envoyée à un service tiers.

## Décision

Option A. Un lieu trop vague (« Île-de-France, France », « France ») ou inconnu ne déclenche pas le filtre : l'offre passe et l'analyse décidera. Les mots du télétravail complet (« full remote », « télétravail complet »…) sont des paramètres du filtre (décision 0038), cherchés dans le télétravail, le lieu, l'intitulé et le texte.

## Conséquences

- Le rayon se mesure depuis le centre de la commune du profil, avec une marge d'un kilomètre. Un lieu du profil donné avec le code postal d'un arrondissement de Paris, Lyon ou Marseille est centré sur cet arrondissement (`arrondissements.csv`, même source) : le centre d'un arrondissement périphérique est à plusieurs kilomètres de celui de la ville. Les offres gardent la commune : « Paris 15e » et « Paris » ont la même empreinte.
- Parmi des homonymes, la région ou le code postal tranchent ; à défaut, la commune la plus peuplée.
- Retour en arrière facile : le fichier et la classe `Communes` sont isolés.
