# 0030 — Données de démonstration

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

`DemoSeeder` crée un profil, des offres et des entreprises fictifs pour la démonstration et les captures d'écran. Il ne doit jamais se mêler aux données réelles.

## Options étudiées

### A. Fichiers fictifs versionnés, chargés par le même import que le vrai profil (retenue)

- `database/data/demo-profile.json` : profil fictif de Camille Laurent, développeuse PHP à Lyon, avec la même structure que le vrai profil (y compris des éléments incomplets) ;
- `database/data/demo-offers.json` : huit offres d'entreprises fictives, qui couvrent les quatre verdicts, les trois sources, un doublon, une offre republiée trois fois et deux candidatures ;
- `database/data/demo-cv/` : trois PDF de CV fictifs.

Le seeder refuse une base qui contient déjà un profil ou des offres. Les dates sont relatives au jour du chargement ; les captures figent la date.

- Avantages : la démonstration exerce le vrai code d'import ; données stables et lisibles dans les captures ; aucun mélange possible avec les vraies données.
- Inconvénients : fichiers à faire évoluer avec le modèle de données.

### B. Données aléatoires générées par Faker

- Avantages : rien à écrire.
- Inconvénients : captures différentes à chaque fois, textes sans vraisemblance.

### C. Base de démonstration séparée

- Avantages : démonstration et vraies données côte à côte.
- Inconvénients : configuration et bascule entre bases à gérer, pour un usage rare.

## Décision

Option A. `php artisan db:seed` sans classe ne fait rien, pour ne jamais charger par erreur l'un ou l'autre.

## Conséquences

- Les noms de personnes et d'entreprises sont inventés ; les liens pointent vers `example.com`.
- Retour en arrière facile.
