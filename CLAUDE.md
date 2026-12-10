# JobBrew — instructions pour Claude Code

## Source de vérité
- Le cahier des charges est `DOCS/private/cahier-des-charges.md` (ignoré par Git). Le relire au début de chaque étape. Il fait foi ; en cas de doute ou de contradiction, poser la question plutôt que deviner.
- Le profil maître réel est `storage/app/private/profile.json` (ignoré par Git), chargé par `ProfileSeeder`. Ne jamais recopier son contenu ailleurs.

## Règles absolues
- Aucune fonction d'envoi : ni candidature, ni e-mail à un recruteur, ni formulaire rempli. L'application prépare, Emmanuel envoie lui-même.
- Aucune lecture automatique des pages de LinkedIn, Welcome to the Jungle, Free-Work ou d'autres sites. Seule exception : le site de France Travail, lu par son robot transparent (décision 0045) qui se nomme, respecte robots.txt (jamais de recherche par mots-clés), espace ses requêtes et ne se connecte jamais. Sources autorisées : site et API France Travail, e-mails du libellé Gmail « Offres », saisie manuelle.
- Rien n'est tronqué ni supprimé : offres, e-mails et textes sont conservés en entier.
- Aucune donnée privée dans le dépôt public : ni le fichier du profil maître, ni les CV, ni les offres réelles, ni la liste des termes interdits, ni les secrets. Le prénom d'Emmanuel et ses critères de recherche (salaire, lieux, mots-clés) peuvent être publiés (décision 0020). Les captures utilisent les données de `DemoSeeder`.
- Aucun bouton « Se connecter avec Claude », aucun identifiant claude.ai stocké en base.

## Façon de travailler
- Une étape du plan de livraison à la fois, dans l'ordre. Commencer par un plan court, s'arrêter à la fin de l'étape et attendre la validation d'Emmanuel.
- Journal des décisions : une entrée `DOCS/src/decisions/NNNN-titre.md` par décision que le cahier des charges ne dicte pas, écrite au moment de décider, avec au moins une alternative.
  - Décision facile à défaire : continuer, statut « proposée ».
  - Décision qui contredit le cahier des charges, touche une règle absolue ou coûterait cher à défaire : s'arrêter et demander.
- Tests écrits avec le code : Pest pour la logique, Pest et son plugin navigateur (Playwright) pour chaque écran et chaque parcours. Aucun appel réseau réel dans les tests.
- Fin d'étape : tous les tests verts, `make docs` relancé, les 7 PDF de `DOCS/` à jour, les décisions consignées. Puis un résumé : ce qui est livré, comment le vérifier, les décisions « proposées » à relire.

## Conventions
- Interface en français ; code, noms de tables et commentaires en anglais.
- Tout tourne dans Docker ; passer par les commandes du `Makefile`.
- Ne jamais versionner `.env`, `storage/app/private/`, `backups/`, `DOCS/private/`.
- Jamais de `git push` sans l'accord d'Emmanuel.
