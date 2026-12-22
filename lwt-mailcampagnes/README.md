# LWT Mailcampagnes

Plugin WordPress pour envoyer des e-mails aux **leden** actuels et aux **sympathisanten** de LWT.
Interface en néerlandais. Adapté du module « campagnes » du site de la famille de Biolley (sans Who's-Who).

## Fonctions

- **Campagnes** (menu *Mailcampagnes*) : brouillon → proefmail (10 adresses max) → envoi étalé (30 à 600 e-mails/heure),
  pause / reprise / annulation / renvoi des échecs, copie vers un nouveau brouillon.
- **Doelgroep** : *Leden dit jaar* (`lid`), *Leden vorig jaar* (`lid2022`), *Oud-leden*, *Sympathisanten*, ou un rôle WordPress ;
  plusieurs groupes cumulables, une seule e-mail par adresse (lid > oud-lid > sympathisant à la même adresse).
- **Sympathisanten** : liste gérée dans le plugin (ajout, modification, actif/inactif, suppression),
  import CSV (`voornaam;achternaam;email;telefoon;notitie`) et export CSV (Excel).
- **Suivi** : ouvertures (pixel), clics (liens redirigés, l'adresse réelle n'est jamais dans l'URL), désinscriptions.
- **Afmelden** : lien en pied de chaque e-mail + en-têtes `List-Unsubscribe` / one-click (RFC 8058, exigé par Gmail/Yahoo).
  Page de confirmation (les antivirus qui suivent les liens ne désinscrivent personne). Liste gérable dans *Afmeldingen*,
  avec une **raison** (colonne `reden`) : *Afgemeld* (la personne elle-même) ou *Ongeldig adres* (l'adresse n'existe
  pas, les mails reviennent). Les deux bloquent l'envoi ; filtre par raison ; une adresse invalide dont la personne se
  désinscrit ensuite passe en *Afgemeld* (son choix reste valable si l'adresse refonctionne). Les statistiques d'une
  campagne ne comptent que les *Afgemeld*.
- **Modellen** et **Handtekeningen** réutilisables ; la signature est figée au lancement
  (« Het bestuur » créée à l'activation et choisie par défaut).
- **Mise en page** inspirée de la newsletter Mailchimp de LWT : logo en tête, filet rouge `#eb0029`,
  titre = sujet, pied foncé `#2e2b26` avec l'adresse du club. Logo, couleur et adresse réglables.
- **Expéditeur** par défaut : Leeuwse Wielertoeristen <info@leeuwsewielertoeristen.be> (aussi en Reply-To).
- Variables : `{{voornaam}}`, `{{achternaam}}`, `{{naam}}`, `{{email}}`, `{{site}}`, `{{site_naam}}`.

## Qui est lid ? (Instellingen)

- **par défaut** les lignes de la table **`ledenlijst`** : *Leden dit jaar* = `lid` = `ja`, *Leden vorig jaar* = `lid2022` = `ja`,
  *Oud-leden* = ni l'un ni l'autre (colonne vide comprise ; tous les anciens membres avec une adresse, abonnés à la
  newsletter ou non ; pied de mail propre « als oud-lid ») (colonnes et valeur réglables, casse ignorée) ;
  nom et e-mail viennent de `ledenlijst` même, sans compte WordPress nécessaire ;
  un membre peut avoir **plusieurs adresses** dans `email`, séparées par `;` (ex. `jan@x.be;jan@werk.be`) :
  chacune reçoit le mail, avec le nom du membre ; doublons envoyés une seule fois, désinscription par adresse ;
  les **variantes Gmail** (`a.b@gmail.com`, `ab@gmail.com`, `ab+x@googlemail.com` : même boîte) comptent comme une
  seule adresse, et la désinscription de l'une vaut pour les autres ;
- ou par **rôles WordPress** (au choix dans *Instellingen*).

En mode rôles, les utilisateurs non approuvés par Ultimate Member (`account_status` ≠ `approved`) sont exclus (option).

## Envoi

Via `wp_mail()`, donc via **WP Mail SMTP**. Le plugin envoie par WP-Cron et aussi tant que la page de suivi
d'une campagne est ouverte. L'hébergement permet un cron toutes les 5 minutes au plus fréquent : chaque passage
rattrape le retard (jusqu'à 10 minutes, 45 secondes d'envoi max par URL), donc le rythme par heure choisi est
respecté, par petites vagues.

### Cron (en place depuis le 21/12/2026)

WP-Cron est lancé par la **crontab SSH** de l'hébergement, toutes les 5 minutes :

```
*/5 * * * * /data/sites/web/leeuwsewielertoeristenbe/bin/lwt-wpcron.sh
```

Le script `~/bin/lwt-wpcron.sh` appelle WP-Cron et écrit une ligne par passage (date + code HTTP) dans
`~/logs/lwt-cron.log` :

```sh
#!/bin/sh
LOG=/data/sites/web/leeuwsewielertoeristenbe/logs/lwt-cron.log
CODE=$(/usr/local/bin/curl -s -m 60 -o /dev/null -w '%{http_code}' 'https://leeuwsewielertoeristen.be/lwt1/wp-cron.php?doing_wp_cron')
echo "$(date '+%F %T') http=$CODE" >> "$LOG"
```

`wp-config.php` contient `define( 'DISABLE_WP_CRON', true );` : les visites ne déclenchent plus WP-Cron, seule
la crontab le fait. Si la crontab est supprimée, enlever cette ligne, sinon plus rien ne part (sauf page de
suivi ouverte).

Pièges du gestionnaire de cron Combell :

- `* * * * *` (toutes les minutes) est accepté (`crontab -T` : valide, rien dans `crontab -s`) mais ne
  tourne **jamais** : 5 minutes est le minimum réel.
- Une commande composée directement dans la crontab (`;`, `$(…)`, redirections) ne s'est jamais exécutée :
  passer par un script.
- `crontab -e` ignore `EDITOR` et ouvre toujours vim ; `crontab -l` pour lire.
- Vérifier : `tail ~/logs/lwt-cron.log` (une ligne toutes les 5 minutes) et
  `wp cron event list --path=www/lwt1 | grep lwt_mc`.

Adresse d'expéditeur : une adresse du domaine du site (SPF/DKIM), sinon spam.

## Droits

Recht `lwt_mailcampagnes` : administrateurs par défaut ; d'autres rôles peuvent être ajoutés dans *Instellingen*.

## Tables (`{prefix}mc_…`)

`mc_campagnes`, `mc_ontvangers`, `mc_sympathisanten`, `mc_afmeldingen`, `mc_modellen`, `mc_handtekeningen`.
Désactiver le plugin ne supprime aucune donnée.

## Installation

Copier `lwt-mailcampagnes/` dans `wp-content/plugins/` (ou téléverser le zip), activer, puis régler *Instellingen*.
