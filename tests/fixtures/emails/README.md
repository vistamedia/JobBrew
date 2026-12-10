# E-mails d'alerte de test

Copies anonymisées d'e-mails d'alerte réels (décision 0036). La structure MIME et HTML est celle des vrais e-mails ; l'adresse, le nom, les jetons de suivi et toutes les données d'offre sont fictifs.

| Fichier | Expéditeur | Contenu |
| --- | --- | --- |
| `linkedin-job-alert.eml` | `jobalerts-noreply@linkedin.com` | Création d'une alerte, six offres |
| `freework-job-alert.eml` | `jobs@free-work.com` | Deux alertes, sept offres |
| `freework-newsletter.eml` | `contact@free-work.com` | Newsletter : aucune offre d'alerte |

Les e-mails réels restent dans `private/`, ignoré par Git, avec le script qui produit ces copies et vérifie qu'aucune valeur réelle n'y reste :

```bash
python3 -I tests/fixtures/emails/private/anonymize.py
```
