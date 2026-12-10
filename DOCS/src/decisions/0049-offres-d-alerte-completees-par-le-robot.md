# 0049 — Offres d'alerte complétées par le robot, à la place de la recherche ciblée

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : proposée

## Contexte

Le cahier prévoit qu'une offre d'alerte « À compléter » déclenche, au passage suivant, une recherche ciblée sur France Travail par intitulé et entreprise, et que le texte soit rattaché quand l'empreinte correspond. Sans l'API (décision 0045), la recherche par mots-clés du site est fermée aux robots par robots.txt. Les alertes Free-Work n'ont pas d'entreprise, donc pas d'empreinte (décision 0040).

## Options étudiées

### A. Rapprocher les offres listées par le robot des offres d'alerte (retenue)

Chaque offre vue dans une page de résultats a une empreinte calculée sur son entreprise, son intitulé et sa ville, comme pour l'ingestion. Si elle correspond à une offre d'alerte qui attend son texte, sa fiche est lue quels que soient les mots-clés, et le texte s'ajoute à l'offre d'alerte par le dédoublonnage habituel : l'offre passe « complète » et ses filtres sont réévalués.

- Avantages : aucune requête de plus ; aucune adresse fermée par robots.txt ; même règle de rattachement qu'à l'étape 3.
- Inconvénients : seules les offres publiées dans les domaines, lieux et contrats des recherches sont retrouvées ; les offres Free-Work restent à compléter à la main.

### B. Recherche par mots-clés de l'intitulé et de l'entreprise

- Avantages : ce que prévoit le cahier.
- Inconvénients : fermée aux robots par robots.txt.

### C. Rattachement par intitulé et ville seuls, à confirmer par Emmanuel

- Avantages : couvrirait Free-Work.
- Inconvénients : plus risqué (deux offres proches dans une même ville) ; demande un écran de confirmation.

## Décision

Option A. L'option C reste possible plus tard.

## Conséquences

- La raison « Même entreprise, intitulé et ville que l'offre d'alerte n° … » apparaît dans l'onglet « Offres vues par le robot » du passage.
- Retour en arrière facile : une règle dans `FranceTravailRobot::decide`.
