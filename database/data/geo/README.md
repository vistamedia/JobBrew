# Communes et régions de France

Données publiques de l'État, sous [Licence Ouverte 2.0](https://www.etalab.gouv.fr/licence-ouverte-open-licence/), téléchargées le 10 décembre 2026 depuis l'API Découpage administratif (`https://geo.api.gouv.fr`). Le filtre de lieu les lit sans aucun appel réseau (décision 0039).

| Fichier | Contenu |
| --- | --- |
| `communes.csv.gz` | Une ligne par commune : code INSEE, nom, codes postaux (séparés par des espaces), département, région, latitude et longitude du centre, population. Séparateur `;`. |
| `arrondissements.csv` | Les 45 arrondissements de Paris, Lyon et Marseille, mêmes colonnes : centre d'un lieu du profil donné avec un code postal d'arrondissement (« Paris », 75016). |
| `regions.csv` | Code et nom de chaque région. |

Pour les mettre à jour :

```bash
curl -s 'https://geo.api.gouv.fr/communes?fields=nom,code,codesPostaux,centre,codeDepartement,codeRegion,population&format=json&geometry=centre'
curl -s 'https://geo.api.gouv.fr/communes?type=arrondissement-municipal&fields=nom,code,codesPostaux,centre,codeDepartement,codeRegion,population&format=json&geometry=centre'
curl -s 'https://geo.api.gouv.fr/regions'
```

puis convertir au même format (colonnes ci-dessus, coordonnées à quatre décimales).
