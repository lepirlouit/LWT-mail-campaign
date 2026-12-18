# LWT Mailcampagnes

Plugin WordPress pour envoyer des e-mails aux **leden** actuels et aux **sympathisanten** de LWT.
Interface en néerlandais. Adapté du module « campagnes » du site de la famille de Biolley (sans Who's-Who).

## Fonctions

- **Campagnes** (menu *Mailcampagnes*) : brouillon → proefmail (10 adresses max) → envoi étalé (30 à 600 e-mails/heure),
  pause / reprise / annulation / renvoi des échecs, copie vers un nouveau brouillon.
- **Doelgroep** : *Leden dit jaar* (`lid`), *Leden vorig jaar* (`lid2022`), *Sympathisanten*, ou un rôle WordPress ; plusieurs groupes cumulables,
  une seule e-mail par adresse (un lid passe avant un sympathisant à la même adresse).
- **Sympathisanten** : liste gérée dans le plugin (ajout, modification, actif/inactif, suppression),
  import CSV (`voornaam;achternaam;email;telefoon;notitie`) et export CSV (Excel).
- **Suivi** : ouvertures (pixel), clics (liens redirigés, l'adresse réelle n'est jamais dans l'URL), désinscriptions.
- **Afmelden** : lien en pied de chaque e-mail + en-têtes `List-Unsubscribe` / one-click (RFC 8058, exigé par Gmail/Yahoo).
  Page de confirmation (les antivirus qui suivent les liens ne désinscrivent personne). Liste gérable dans *Afmeldingen*.
- **Modellen** et **Handtekeningen** réutilisables ; la signature est figée au lancement
  (« Het bestuur » créée à l'activation et choisie par défaut).
- **Mise en page** inspirée de la newsletter Mailchimp de LWT : logo en tête, filet rouge `#eb0029`,
  titre = sujet, pied foncé `#2e2b26` avec l'adresse du club. Logo, couleur et adresse réglables.
- **Expéditeur** par défaut : Leeuwse Wielertoeristen <info@leeuwsewielertoeristen.be> (aussi en Reply-To).
- Variables : `{{voornaam}}`, `{{achternaam}}`, `{{naam}}`, `{{email}}`, `{{site}}`, `{{site_naam}}`.

## Qui est lid ? (Instellingen)

- **par défaut** les lignes de la table **`ledenlijst`** : *Leden dit jaar* = `lid` = `ja`, *Leden vorig jaar* = `lid2022` = `ja`
  (colonnes et valeur réglables, casse ignorée) ;
  nom et e-mail viennent de `ledenlijst` même, sans compte WordPress nécessaire ;
- ou par **rôles WordPress** (au choix dans *Instellingen*).

En mode rôles, les utilisateurs non approuvés par Ultimate Member (`account_status` ≠ `approved`) sont exclus (option).

## Envoi

Via `wp_mail()`, donc via **WP Mail SMTP**. Le plugin envoie par WP-Cron et aussi tant que la page de suivi
d'une campagne est ouverte. L'hébergement permet un cron toutes les 5 minutes au plus fréquent : chaque passage
rattrape le retard (jusqu'à 10 minutes, 45 secondes d'envoi max par URL), donc le rythme par heure choisi est
respecté, par petites vagues.

Tâche planifiée Combell (toutes les 5 minutes), URL :

```
https://leeuwsewielertoeristen.be/lwt1/wp-cron.php?doing_wp_cron
```

Ensuite, éventuellement, `define('DISABLE_WP_CRON', true);` dans `wp-config.php`.

Adresse d'expéditeur : une adresse du domaine du site (SPF/DKIM), sinon spam.

## Droits

Recht `lwt_mailcampagnes` : administrateurs par défaut ; d'autres rôles peuvent être ajoutés dans *Instellingen*.

## Tables (`{prefix}mc_…`)

`mc_campagnes`, `mc_ontvangers`, `mc_sympathisanten`, `mc_afmeldingen`, `mc_modellen`, `mc_handtekeningen`.
Désactiver le plugin ne supprime aucune donnée.

## Installation

Copier `lwt-mailcampagnes/` dans `wp-content/plugins/` (ou téléverser le zip), activer, puis régler *Instellingen*.
