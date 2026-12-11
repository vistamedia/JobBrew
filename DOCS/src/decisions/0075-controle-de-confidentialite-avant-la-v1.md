# 0075 — Contrôle de confidentialité avant la V1, historique Git gardé

- **Date** : 2026-12-11
- **Étape** : 8 — Vitrine
- **Statut** : proposée

## Contexte

Critère d'acceptation de l'étape 8 : « le dépôt ne contient aucune donnée réelle ». Le dépôt est public : ce qui a été poussé un jour reste lisible dans l'historique, même retiré depuis. `tests/Unit/PrivacyTest.php` ne vérifie que les fichiers actuels, et seulement les textes longs du profil (40 caractères et plus).

## Contrôle fait le 11/12/2026

Sur les 15 commits de l'historique, avec les données réelles de l'ordinateur d'Emmanuel (les listes extraites pour la recherche sont restées dans un dossier temporaire, hors du dépôt, effacé ensuite) :

- **Fichiers** : aucun fichier privé n'a jamais été versionné ; le seul fichier supprimé de l'historique est `n8n/workflows/.gitkeep`.
- **Profil maître** : aucun de ses textes longs (règle de `PrivacyTest`), aucun nom de la liste des termes interdits. Les autres termes de la liste sont des expressions génériques que le cahier publie lui-même (« passionné », « je me permets »…) ou des mots que le filtre de contrat emploie (« freelance », « portage salarial »…). Le nom complet d'Emmanuel ne figure que là où il l'a publié lui-même (PRIVACY.md, adresse de contact du README) ou dans la règle de signature du cahier (document 01, décision 0066).
- **Base réelle** : entreprises, intitulés et numéros des offres gardées, et des 2 519 entrées vues par le robot ; identifiants des e-mails d'alerte ; phrases des lettres réelles. Trois traces trouvées :
  - le nom d'une entreprise réelle dans un commentaire de `SearchResultsPage.php`, remplacé par « Taranis Data », l'entreprise fictive de la démonstration ;
  - le numéro d'une offre réelle de France Travail dans `tests/Unit/Robot/RobotsTxtTest.php`, remplacé par `DEMOW001`, le numéro des copies fictives ;
  - l'identifiant Gmail d'un vrai e-mail d'alerte, cité en exemple dans le document 02 de deux commits (étape 3 et identité visuelle) et remplacé dès l'étape 4. Cet identifiant n'ouvre rien sans accès à la boîte d'Emmanuel et ne contient ni l'expéditeur, ni l'objet, ni le contenu de l'e-mail ; ses premiers chiffres codent seulement son heure d'arrivée.
- **Secrets** : aucune valeur de `.env` (clés, mots de passe, secrets de n8n, jeton de l'abonnement Claude), aucun jeton aux formats connus (Anthropic, GitHub, Google, Telegram, clés privées).
- **Captures et PDF** : prises et produits sur la démonstration fictive seulement (décision 0017).

## Options étudiées

### A. Corriger les fichiers actuels, garder l'historique tel quel (retenue)

- Avantages : aucun push forcé ; les numéros de commit et les liens déjà partagés restent valables ; la seule trace de l'historique ne donne accès à rien.
- Inconvénients : l'identifiant Gmail reste lisible dans deux anciens commits.

### B. Réécrire l'historique (`git filter-repo`) et forcer le push

- Avantages : plus aucune trace, même ancienne.
- Inconvénients : tous les numéros de commit changent ; un push forcé sur le dépôt public, qui demande l'accord d'Emmanuel ; les copies déjà faites du dépôt gardent l'ancien historique ; gain négligeable au vu de la trace.

### C. Étendre `PrivacyTest` aux termes interdits courts

- Avantages : un nom de la liste écrit un jour dans un fichier versionné ferait échouer les tests.
- Inconvénients : la liste mêle des noms et des mots que le code emploie légitimement (filtre de contrat), et rien ne permet de les distinguer sûrement ; un test qui devine se tromperait dans un sens ou dans l'autre. Les noms ont été vérifiés un par un pour ce contrôle.

## Décision

Option A. Si Emmanuel préfère effacer aussi l'ancienne trace, l'option B reste possible à tout moment, avec son accord pour le push forcé.

## Conséquences

- Les deux corrections sont dans le commit de l'étape 8.
- Ce contrôle est à refaire avant toute publication de données nouvelles (V2) ; `PrivacyTest` continue de vérifier les textes longs du profil à chaque `make test`.
- Retour en arrière : sans objet.
