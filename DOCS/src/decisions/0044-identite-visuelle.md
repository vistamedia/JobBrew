# 0044 — Intégration de l'identité visuelle

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion (ajout demandé par Emmanuel)
- **Statut** : proposée

## Contexte

Emmanuel a fourni l'identité visuelle de JobBrew : logo pour fond clair et pour fond sombre, version d'une seule couleur, emblème, icône d'application, favicons et aperçu pour GitHub. Couleurs : bleu nuit #121A3A, bleu #2A45B0, ambre #F5A524. Son guide indique où ranger chaque fichier (`public/`, `public/brand/`, `DOCS/assets/`) et à quoi sert chacun :

- logos clair et sombre dans le panneau Filament ;
- `favicon.svg` comme favicon ;
- `jobbrew-logo.png` en tête du README et des PDF.

Restaient quelques choix.

## Options étudiées

### A. Suivre le guide, garder l'ambre comme couleur principale de Filament (retenue)

- Le panneau prend les deux logos (hauteur 2,25 rem) et le favicon SVG. Un ajout dans l'en-tête des pages déclare aussi `favicon.ico`, `favicon-32.png`, l'icône Apple et un manifeste web (`public/site.webmanifest`, icônes 192 et 512, couleur #121A3A).
- Le README porte le logo comme titre. Chaque PDF le reprend en en-tête de page, intégré à la page : un en-tête de Chromium ne peut pas charger de fichier.
- La couleur principale de Filament reste l'ambre, proche de l'ambre du logo : boutons, liens et onglets actifs ne changent pas.

- Avantages : aucun écran à reprendre ; l'ambre du logo répond à celui de l'interface.
- Inconvénients : le bleu du logo n'apparaît pas dans l'interface.

### B. Passer la couleur principale de Filament au bleu du logo (#2A45B0)

- Avantages : interface aux couleurs du logo.
- Inconvénients : choix esthétique qui revient à Emmanuel ; toutes les captures changent.

## Décision

Option A. Passer au bleu se fait en une ligne (`->colors(['primary' => Color::hex('#2A45B0')])` dans `AdminPanelProvider`).

## Conséquences

- Le logo pour fond sombre a son propre fond bleu nuit : en mode sombre, il apparaît comme un bandeau dans la barre du haut.
- L'aperçu GitHub (`DOCS/assets/jobbrew-social-preview.png`) se téléverse à la main : dépôt > Settings > General > Social preview.
- Retour en arrière facile.
