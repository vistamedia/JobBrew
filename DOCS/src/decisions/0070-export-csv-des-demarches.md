# 0070 — Export CSV des démarches

- **Date** : 2026-12-11
- **Étape** : 7 — Dossier de réponse et suivi
- **Statut** : proposée

## Contexte

Le cahier : « L'export CSV des démarches contient : date, entreprise, poste, lien, source, statut. Il sert de justificatif pour France Travail. » Critère d'acceptation : « l'export liste toutes les démarches ». Il ne dit ni ce qu'est une démarche, ni le format du fichier.

## Options étudiées

### A. Une ligne par démarche faite, fichier pour Excel en français (retenue)

- Une démarche est un événement de l'historique (décision 0069) d'une candidature envoyée : l'envoi, chaque relance, chaque entretien, le refus, l'abandon. « À valider » et « Validée » sont de la préparation, pas des démarches ; une candidature abandonnée avant l'envoi n'apparaît pas.
- Colonnes, dans l'ordre du cahier : Date (JJ/MM/AAAA), Entreprise, Poste, Lien (lien d'origine de l'offre), Source (où l'offre a été trouvée), Statut (« Envoyée », « Relancée »…).
- Lignes de la plus ancienne à la plus récente. Période facultative (du… au…), pour l'actualisation mensuelle ; par défaut, tout.
- Fichier `demarches-AAAA-MM-JJ.csv` : UTF-8 avec BOM, séparateur point-virgule, fins de ligne CRLF, pour qu'Excel l'ouvre avec les accents et les colonnes.

- Avantages : toutes les démarches datées, relances et entretiens compris ; un fichier qui s'ouvre tel quel.
- Inconvénients : une candidature peut avoir plusieurs lignes.

### B. Une ligne par candidature envoyée, à la date d'envoi, avec son statut actuel

- Avantages : simple, une ligne par entreprise.
- Inconvénients : les relances et les entretiens n'ont pas de date ; le statut change d'un export à l'autre pour la même ligne.

### C. Format CSV « standard » (virgule, sans BOM)

- Avantages : norme RFC 4180.
- Inconvénients : Excel en français l'ouvre en une seule colonne, accents cassés.

## Décision

Option A.

## Conséquences

- `DemarchesExport` produit le fichier ; l'action « Exporter les démarches » est en haut de la liste et du tableau des candidatures.
- Retour en arrière facile.
