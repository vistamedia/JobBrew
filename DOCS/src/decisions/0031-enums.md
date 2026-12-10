# 0031 — Enums : valeurs en anglais, libellés en français

- **Date** : 2026-12-10
- **Étape** : 2 — Données et profil maître
- **Statut** : proposée

## Contexte

Le cahier des charges demande des enums PHP pour les statuts et les verdicts. L'interface est en français, le code et la base en anglais.

## Options étudiées

### A. Valeurs anglaises en base, libellés et couleurs français pour Filament (retenue)

Enums `SourceType`, `Verdict`, `OfferCompleteness`, `SightingKind`, `OfferTextSource`, `ApplicationStatus`, `SkillLevel`, `RunTrigger`, `RunStatus`, `AiDriver`, `RevisionEvent`. Les niveaux de compétence ont un rang, pour comparer un niveau demandé au niveau du profil (étape 5).

- Avantages : base et code cohérents avec la convention ; libellés changés sans migration.
- Inconvénients : une table de correspondance par enum.

### B. Valeurs en français en base

- Avantages : lisibles directement en SQL.
- Inconvénients : contraire à la convention ; accents et espaces dans les valeurs.

## Décision

Option A. Les sept statuts de candidature sont ceux du cahier des charges : à valider, validée, envoyée, relancée, entretien, refus, abandonnée.

## Conséquences

- Le profil réel liste six statuts dans son réglage `tracking` (sans « abandonnée », avec « relance ») : c'est un texte du profil, conservé tel quel ; l'application suit le cahier des charges.
- Retour en arrière facile.
