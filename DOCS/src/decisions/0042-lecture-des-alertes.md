# 0042 — Lecture des e-mails d'alerte

- **Date** : 2026-12-10
- **Étape** : 3 — Ingestion
- **Statut** : proposée

## Contexte

Trois e-mails réels sont arrivés dans le libellé « Offres » : une alerte LinkedIn (six offres), une alerte Free-Work (sept offres, deux alertes) et une newsletter Free-Work venue de `contact@free-work.com`. Celle-ci liste trois « dernières offres d'emploi » qui ne correspondent à aucune alerte d'Emmanuel. Le cahier demande un analyseur par plateforme, reconnue au domaine de l'expéditeur, et dit qu'une newsletter est « marquée traitée avec zéro offre ».

## Options étudiées

### A. Lire la partie texte ; une newsletter ne donne aucune offre (retenue)

- LinkedIn : la partie texte sépare chaque offre par une ligne de tirets ; intitulé, entreprise et lieu sur trois lignes, puis les détails et le lien « View job ». L'identifiant est le numéro de `/jobs/view/`.
- Free-Work : chaque section « … correspondant à votre alerte NOM » liste ses offres : intitulé, contrats, puis durée, salaire, tarif journalier et lieu. L'identifiant est la fin du lien. Sans partie texte, la partie HTML est lue (le lien de suivi Mailjet est décodé sur place, jamais ouvert). Free-Work ne donne pas d'entreprise.
- Un e-mail Free-Work sans section d'alerte (newsletter, annonce) est marqué traité avec zéro offre, même s'il cite des offres.
- Une plateforme inconnue (Welcome to the Jungle) n'a pas d'analyseur : l'e-mail est gardé, `parsed_at` reste vide, et le repli IA de l'étape 5 le lira.

- Avantages : la partie texte est plus stable et plus simple que le HTML ; les liens directs y figurent sans redirection de suivi.
- Inconvénients : un changement de mise en page de la partie texte demande de reprendre l'analyseur (les tests le signaleront).

### B. Lire la partie HTML

- Avantages : structure explicite (`data-test-id="job-card"` chez LinkedIn).
- Inconvénients : liens de suivi chez Free-Work, mise en page de messagerie très bruitée.

### C. Extraire aussi les offres des newsletters

- Avantages : rien ne se perd.
- Inconvénients : offres sans rapport avec les recherches d'Emmanuel ; bruit dans la liste. L'e-mail reste de toute façon gardé en entier.

## Décision

Option A. L'extrait de chaque offre garde le texte de sa carte (intitulé, entreprise, lieu, détails, nom de l'alerte), sans le lien.

## Conséquences

- Un test compare, quand le dossier privé existe, le nombre d'offres trouvées dans les e-mails réels et dans leurs copies.
- Retour en arrière facile : un analyseur par classe.
