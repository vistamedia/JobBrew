# 0064 — Écrans des notifications

- **Date** : 2026-12-11
- **Étape** : 6 — Notifications
- **Statut** : proposée

## Contexte

Le cahier met « canal de notification » et « plage silencieuse » dans l'écran « Paramètres ». Il ne prévoit pas d'écran pour suivre les envois, mais Emmanuel doit pouvoir vérifier qu'une alerte est partie, comprendre pourquoi un canal a échoué (SMTP, chat id, sujet ntfy) et essayer ses réglages sans attendre une offre « Oui ».

## Options étudiées

### A. Section « Notifications » des paramètres, bouton d'essai, journal dans « Veille » (retenue)

- **Paramètres**, section « Notifications » : canaux (e-mail, Telegram, ntfy), adresse e-mail (vide : celle du compte JobBrew), chat id Telegram, serveur et sujet ntfy, début et fin de la plage silencieuse, état du dernier envoi, et le bouton « Envoyer un essai », qui enregistre les réglages puis envoie aussitôt une notification d'essai et affiche le résultat de chaque canal.
- **Notifications**, dans le groupe « Veille », après « Passages » : liste de toutes les notifications (date, type, titre, canaux, statut), filtres par type et statut, fiche avec le texte envoyé et la réponse de chaque canal ; actions « Envoyer maintenant » (notification en attente de la fin de la plage silencieuse) et « Renvoyer » (canaux en échec seulement) ; « Envoyer un essai » en haut de la liste.

- Avantages : réglage et vérification au même endroit ; chaque échec est lisible ; l'essai rend la configuration de Telegram ou de ntfy immédiate.
- Inconvénients : un écran de plus que le cahier.

### B. Paramètres seulement, avec l'état du dernier envoi

- Avantages : s'en tient aux écrans du cahier.
- Inconvénients : aucune façon de retrouver l'alerte d'une offre ou l'erreur d'un envoi plus ancien, sauf dans l'éditeur de n8n.

## Décision

Option A.

## Conséquences

- `OutgoingNotificationResource` (lecture seule), action partagée `SendTestNotificationAction`.
- Tests navigateur : réglages, essai, journal, renvoi ; captures pour le guide d'utilisation sur les données de démonstration, qui reçoivent quelques notifications fictives.
- Retour en arrière facile.
