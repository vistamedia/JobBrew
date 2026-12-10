# 0052 — Écrans des passages et des recherches

- **Date** : 2026-12-10
- **Étape** : 4 — Workflows n8n
- **Statut** : proposée

## Contexte

Le cahier prévoit l'écran « Passages » (journal, compteurs par source, erreurs, relancer un passage en échec), le bouton « Lancer un passage » et, au tableau de bord, le dernier passage avec ce bouton. Les recherches France Travail sont définies dans Laravel, sans écran prévu.

## Options étudiées

### A. « Passages » dans « Veille », bouton à deux endroits, recherches dans « Réglages » (retenue)

- « Veille > Passages » : liste rafraîchie toutes les 10 secondes (numéro, début, déclencheur, statut, durée, nouvelles offres par source, erreurs), filtre par statut, « Lancer un passage » en haut, « Relancer » sur un passage en échec ou partiel.
- Fiche d'un passage : compteurs par source, robot France Travail, e-mails, erreurs, lien vers l'exécution n8n, et l'onglet « Offres vues par le robot » avec la décision et sa raison pour chaque offre listée.
- Tableau de bord : encart « Dernier passage » avec « Lancer un passage » et le prochain horaire.
- « Réglages > Paramètres » : horaires et jours.
- « Réglages > Recherches France Travail » : lieu, code, rayon, domaine, contrats, mots-clés, mots larges, activation. Une recherche se désactive, jamais ne se supprime.

- Avantages : le suivi au quotidien reste dans « Veille » ; Emmanuel voit pourquoi une offre a été lue ou laissée.
- Inconvénients : un écran de plus que le cahier.

### B. « Passages » dans « Réglages »

- Avantages : regroupe tout ce qui touche au robot.
- Inconvénients : le journal se consulte chaque jour, les réglages rarement.

### C. Recherches modifiables seulement par migration

- Avantages : pas d'écran.
- Inconvénients : changer un mot-clé demanderait du code.

## Décision

Option A.

## Conséquences

- Tests navigateur pour chaque écran et captures pour le guide d'utilisation.
- Retour en arrière facile.
