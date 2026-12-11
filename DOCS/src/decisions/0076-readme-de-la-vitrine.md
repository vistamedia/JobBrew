# 0076 — README de la vitrine

- **Date** : 2026-12-11
- **Étape** : 8 — Vitrine
- **Statut** : proposée

## Contexte

Le cahier : « README en français avec un résumé en anglais : le problème, le schéma d'architecture, les captures, l'installation en trois commandes, le partage des rôles entre n8n et Laravel, la validation humaine. » Le README est aussi la page d'accueil déclarée sur l'écran de consentement Google (décision 0051) : il ne change pas de nom et garde sa section « Gmail et confidentialité ». Il ne dit ni l'ordre des sections, ni quelles captures montrer.

## Options étudiées

### A. Une page qui raconte l'outil, du problème à l'installation (retenue)

Dans l'ordre :

1. logo et badge de l'intégration continue, phrase d'accroche, résumé en anglais (tout l'outil en un paragraphe), état « V1 livrée » ;
2. capture de la liste des offres ;
3. le problème ; ce que fait JobBrew, en cinq temps (veille, tri, alerte, rédaction, suivi), avec la capture du tableau des écarts ;
4. la validation humaine : aucun envoi, profil maître qui fait foi et réponses de Claude vérifiées, sources autorisées, tout en local ; capture des versions de lettre ;
5. « Gmail et confidentialité », inchangée ;
6. l'architecture : le schéma Mermaid, puis un tableau qui met face à face le rôle de n8n et celui de Laravel ;
7. l'installation en trois commandes (clone, `make up`, `make user`), puis la démonstration, le vrai profil, l'IA et les notifications ; capture du tableau Kanban ;
8. la documentation, les tests et l'intégration continue, les technologies, le contact.

Captures : quatre, prises par les tests du groupe `docs` sur la démonstration fictive. La capture « dossier-versions » du guide d'utilisation fait 5 242 pixels de haut ; le README en reçoit une à lui, `readme-dossier.png` : l'écran tel qu'on le voit, ouvert sur les deux premières versions de lettre.

- Avantages : le lecteur comprend l'outil avant les détails techniques ; chaque point du cahier a sa section ; aucune capture ne montre de donnée réelle.
- Inconvénients : un README plus long qu'avant ; une capture de plus à tenir à jour (elle l'est par `make docs`).

### B. README court, renvoi aux PDF pour le reste

- Avantages : rien à maintenir en double.
- Inconvénients : sur GitHub, un PDF ne se lit pas aussi facilement que la page d'accueil ; le cahier demande les captures et le partage des rôles dans le README.

### C. README en anglais, résumé en français

- Avantages : public plus large.
- Inconvénients : contraire au cahier (« README en français avec un résumé en anglais ») ; l'application est en français.

## Décision

Option A. Dans le PDF 04, le badge devient le lien « Intégration continue » (décision 0074).

## Conséquences

- La licence reste `proprietary` dans `composer.json`, sans fichier `LICENSE`, tant qu'Emmanuel ne l'a pas choisie : le cahier la range dans « Ce qu'Emmanuel fournit ». Sans licence, le code est lisible mais aucun droit de réutilisation n'est accordé. Emmanuel l'a choisie ensuite : la GPL v3 (décision 0077).
- Retour en arrière facile.
