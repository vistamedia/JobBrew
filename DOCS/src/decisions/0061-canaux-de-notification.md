# 0061 — Canaux de notification et workflow n8n

- **Date** : 2026-12-11
- **Étape** : 6 — Notifications
- **Statut** : proposée

## Contexte

Le cahier fixe : « e-mail à Emmanuel par défaut, plus une notification sur téléphone (Telegram ou ntfy) si Emmanuel le choisit. n8n gère les canaux ; Laravel ne fait qu'appeler le webhook `notify` ». Il limite aussi l'accès à Gmail « à la lecture et au libellé des e-mails du libellé « Offres » » (section « Sécurité »), et PRIVACY.md, page de l'écran de consentement Google, affirme que JobBrew n'envoie aucun e-mail par Gmail. Restaient à choisir : le moyen d'envoyer l'e-mail, l'endroit des réglages (adresses, sujet ntfy), la forme du webhook et ce qu'il répond.

## Options étudiées

### A. SMTP, Telegram par un robot, ntfy sans compte ; textes rédigés par Laravel, secrets dans n8n (retenue)

- **E-mail** : nœud « Send Email » de n8n, avec l'identifiant « SMTP (JobBrew) ». `docker/n8n/init.sh` le crée une fois, pointé sur Mailpit (`mailpit:1025`) : les notifications sont visibles sur `127.0.0.1:8462` dès l'installation, sans rien envoyer dehors. Emmanuel y met ensuite le serveur SMTP de son choix (celui de son fournisseur de messagerie, d'un hébergeur ou d'un service d'envoi) ; l'identifiant n'est plus jamais écrasé. Le guide déconseille le SMTP de Gmail : il demande un mot de passe d'application, qui ouvre tout le compte, au-delà de l'accès « lecture et libellé » que le cahier accorde à JobBrew.
- **Telegram** : nœud Telegram de n8n, avec l'identifiant « Telegram (JobBrew) » créé vide une fois ; Emmanuel y colle le jeton du robot créé avec @BotFather. Le numéro de la conversation (chat id) se règle dans « Paramètres ».
- **ntfy** : requête HTTP de n8n vers le serveur ntfy (`https://ntfy.sh` par défaut), publication en JSON, sans compte. Le sujet, tiré au hasard à l'installation (`jobbrew-` et 20 caractères), sert de mot de passe ; il se lit et se change dans « Paramètres ».
- **Réglages** : canaux choisis, adresse e-mail (par défaut celle du compte JobBrew), chat id, serveur et sujet ntfy dans la table `settings`, modifiables dans « Paramètres » ; mots de passe et jetons dans les identifiants chiffrés de n8n.
- **Textes** : Laravel rédige chaque message pour chaque canal (e-mail en texte et en HTML ; Telegram en HTML ; ntfy en texte avec titre, priorité, étiquettes et lien au clic), testés avec Pest. Le lien vers la fiche JobBrew n'apparaît que dans l'e-mail : sur téléphone, seul le lien vers l'offre d'origine sert (cahier). Telegram et ntfy acceptent 4 096 caractères : un résumé trop long s'arrête sur « … et N autres offres », la liste complète restant dans l'e-mail et dans JobBrew.
- **Workflow** « JobBrew — Notifications » (`n8n/workflows/notifications.json`), séparé du passage : webhook `notify` protégé par l'en-tête `X-JobBrew-Secret`, une branche par canal exécutée seulement si le canal est demandé, chaque envoi en « continuer en cas d'erreur », puis une dernière branche qui répond à Laravel le résultat de chaque canal (`{"results": {"email": {"ok": true}, "ntfy": {"ok": false, "error": "…"}}}`). La réponse arrive quand tous les canaux ont été essayés.

- Avantages : aucune portée Gmail de plus, la règle du cahier et PRIVACY.md restent vraies ; fonctionne dès l'installation (Mailpit) ; aucun secret en base ni dans le dépôt ; Laravel sait canal par canal ce qui est parti.
- Inconvénients : pour recevoir les e-mails ailleurs que dans Mailpit, Emmanuel doit régler un serveur SMTP ; le sujet ntfy public ne protège que par sa longueur ; la requête de Laravel attend la fin des envois (quelques secondes).

### B. Envoyer l'e-mail par le nœud Gmail, avec l'identifiant déjà connecté

- Avantages : rien à régler, la portée `gmail.modify` permet l'envoi.
- Inconvénients : contraire au cahier (« Accès Gmail limité à la lecture et au libellé ») et à PRIVACY.md, qui sert à l'écran de consentement Google.

### C. Laravel envoie l'e-mail lui-même (Mailer), n8n seulement Telegram et ntfy

- Avantages : le Mailer de Laravel se teste sans n8n.
- Inconvénients : contraire au cahier (« n8n gère les canaux ») et deux chemins d'envoi.

### D. n8n rédige les messages à partir de données brutes

- Avantages : textes modifiables dans l'éditeur de n8n.
- Inconvénients : logique de présentation dans du JSON, sans tests ; trois rédactions à tenir.

## Décision

Option A. ntfy sans jeton d'accès en V1 ; un serveur ntfy privé avec contrôle d'accès demanderait un identifiant de plus dans n8n.

## Conséquences

- Deux identifiants de plus créés par `init.sh`, une fois : « SMTP (JobBrew) » et « Telegram (JobBrew) ». Les tests vérifient que le workflow ne contient aucun secret et ne référence que ces identifiants.
- PRIVACY.md cite les nouveaux destinataires possibles des notifications : le serveur SMTP choisi, Telegram, ntfy.
- Le guide d'installation explique les trois canaux.
- Retour en arrière facile : un canal est une branche du workflow et une case des paramètres.
