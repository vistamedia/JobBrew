# 0038 — Paramètres des filtres rédhibitoires rangés dans le profil maître

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : proposée

## Contexte

Les filtres rédhibitoires tournent sans IA et lisent le profil maître, jamais des valeurs écrites dans le code. Or le profil ne contient que des règles en texte (`exclusion_filters` : `infrastructure`, `non_php_stack`, `unmastered_framework`, `contract`, `location`, `salary`), plus `salary.floor`, `locations` et `contracts`. Un filtre sans IA a besoin de mots-clés exploitables.

## Options étudiées

### A. Mots-clés et exceptions à côté de chaque règle, dans `exclusion_filters` (retenue)

Chaque filtre du profil reçoit `keywords` et `exceptions`, modifiables dans « Critères et textes » > « Filtres et verdicts ». Les valeurs par défaut viennent de `database/data/exclusion-filter-defaults.json`, tirées du cahier. Elles sont copiées une fois : par une migration pour le profil déjà en base, par l'import pour un nouveau profil, et seulement pour un filtre qui n'en a pas. Le lieu lit `locations` (ville et rayon, département, télétravail complet) ; le salaire lit `salary.floor`.

- Avantages : la règle et ses paramètres sont au même endroit ; l'historique du profil garde chaque changement ; un filtre retiré du profil ne s'applique plus.
- Inconvénients : la migration écrit dans le profil réel sans passer par l'historique (c'est un ajout de structure, pas une modification d'Emmanuel).

### B. Table `settings`

- Avantages : séparé du profil.
- Inconvénients : la règle et ses mots-clés seraient dans deux écrans ; le cahier place les filtres dans le profil.

### C. Valeurs par défaut lues dans le fichier à chaque passage, sans copie en base

- Avantages : rien à migrer.
- Inconvénients : Filament montrerait des champs vides alors que les filtres utilisent d'autres valeurs.

## Décision

Option A. Les filtres à mots-clés (infrastructure, stack, framework) ne lisent que l'intitulé : il dit sur quoi le poste est centré, alors qu'une description cite beaucoup d'outils. Le filtre de contrat lit le contrat ou, s'il manque (LinkedIn), l'intitulé ; une offre « CDI, Freelance » passe. Comparaison sans majuscules ni accents, par mots entiers (« Java » ne prend pas « JavaScript »).

## Conséquences

- Un faux négatif coûte une analyse IA (étape 5), un faux positif ferait perdre une offre : les filtres restent prudents.
- Le cahier mentionne que LinkedIn ne filtrant pas le CDI, « les filtres écartent les CDD » ; le profil accepte le CDD, et c'est le profil qui fait foi. Pour écarter les CDD, il suffit d'ajouter « CDD » aux mots-clés du filtre de contrat.
- Retour en arrière facile : la migration a sa méthode `down`.
