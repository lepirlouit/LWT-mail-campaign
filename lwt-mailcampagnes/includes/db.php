<?php
// Tabellen van de plugin. Namen: {prefix}mc_… (op de LWT-site dus lwt_mc_campagnes, lwt_mc_ontvangers…).

if (!defined('ABSPATH')) {
    exit;
}

/** Naam van een tabel van de plugin. */
function lwt_mc_tabel($naam)
{
    global $wpdb;
    return $wpdb->prefix . 'mc_' . $naam;
}

function lwt_mc_db_installeren()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();

    // Herbruikbare modellen: onderwerp en inhoud (opgeschoonde HTML, variabelen {{voornaam}}…).
    dbDelta("CREATE TABLE " . lwt_mc_tabel('modellen') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  naam varchar(120) NOT NULL,
  onderwerp varchar(200) NOT NULL DEFAULT '',
  inhoud mediumtext NOT NULL,
  handtekening_id bigint(20) unsigned DEFAULT NULL,
  aangemaakt_door bigint(20) unsigned DEFAULT NULL,
  aangemaakt datetime NOT NULL,
  gewijzigd datetime NOT NULL,
  PRIMARY KEY  (id)
) $c;");

    // Handtekening onder de tekst (bv. « Het bestuur »).
    dbDelta("CREATE TABLE " . lwt_mc_tabel('handtekeningen') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  naam varchar(120) NOT NULL,
  html mediumtext NOT NULL,
  gewijzigd datetime NOT NULL,
  PRIMARY KEY  (id)
) $c;");

    // Status: CONCEPT, BEZIG (gespreide verzending), GEPAUZEERD, KLAAR, GEANNULEERD.
    // doelgroep: groepen gescheiden door « | » : leden | leden_vorig | oud_leden | sympathisanten | rol:<slug>.
    dbDelta("CREATE TABLE " . lwt_mc_tabel('campagnes') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  naam varchar(160) NOT NULL,
  onderwerp varchar(200) NOT NULL DEFAULT '',
  inhoud mediumtext NOT NULL,
  handtekening_id bigint(20) unsigned DEFAULT NULL,
  handtekening_html mediumtext NULL,
  doelgroep varchar(1000) NOT NULL DEFAULT 'leden',
  per_uur int(11) NOT NULL DEFAULT 60,
  opvolging tinyint(1) NOT NULL DEFAULT 1,
  status varchar(20) NOT NULL DEFAULT 'CONCEPT',
  basis_url varchar(200) DEFAULT NULL,
  aangemaakt_door bigint(20) unsigned DEFAULT NULL,
  aangemaakt datetime NOT NULL,
  gewijzigd datetime NOT NULL,
  gestart datetime DEFAULT NULL,
  beeindigd datetime DEFAULT NULL,
  volgende_verzending datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY status_volgende (status,volgende_verzending)
) $c;");

    // Ontvangers, vastgelegd bij de start. Status: WACHT, BEZIG, VERZONDEN, MISLUKT, OVERGESLAGEN.
    // bron: lid, oud_lid of sympathisant. Geen vreemde sleutels: de geschiedenis blijft als een gebruiker verdwijnt.
    dbDelta("CREATE TABLE " . lwt_mc_tabel('ontvangers') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campagne_id bigint(20) unsigned NOT NULL,
  bron varchar(20) NOT NULL DEFAULT 'lid',
  gebruiker_id bigint(20) unsigned DEFAULT NULL,
  sympathisant_id bigint(20) unsigned DEFAULT NULL,
  email varchar(200) NOT NULL,
  voornaam varchar(120) DEFAULT NULL,
  achternaam varchar(160) DEFAULT NULL,
  token varchar(43) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'WACHT',
  fout varchar(500) DEFAULT NULL,
  gereserveerd datetime DEFAULT NULL,
  verzonden datetime DEFAULT NULL,
  geopend datetime DEFAULT NULL,
  openingen int(11) NOT NULL DEFAULT 0,
  geklikt datetime DEFAULT NULL,
  kliks int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  UNIQUE KEY campagne_email (campagne_id,email),
  KEY campagne_status (campagne_id,status)
) $c;");

    // Adressen die geen campagnes meer willen ontvangen.
    // reden: afgemeld (de persoon zelf, via de link of met de hand) of ongeldig (het adres bestaat niet, mails komen terug).
    dbDelta("CREATE TABLE " . lwt_mc_tabel('afmeldingen') . " (
  email varchar(200) NOT NULL,
  campagne_id bigint(20) unsigned DEFAULT NULL,
  reden varchar(20) NOT NULL DEFAULT 'afgemeld',
  aangemaakt datetime NOT NULL,
  PRIMARY KEY  (email)
) $c;");

    // Sympathisanten: geen leden, wel geïnteresseerd in de berichten van de club. Beheerd in de plugin.
    dbDelta("CREATE TABLE " . lwt_mc_tabel('sympathisanten') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  voornaam varchar(120) NOT NULL DEFAULT '',
  achternaam varchar(160) NOT NULL DEFAULT '',
  email varchar(200) NOT NULL,
  telefoon varchar(40) NOT NULL DEFAULT '',
  notitie text NULL,
  actief tinyint(1) NOT NULL DEFAULT 1,
  aangemaakt datetime NOT NULL,
  gewijzigd datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email)
) $c;");

    update_option('lwt_mc_db_versie', LWT_MC_DB_VERSIE);
}

/** Huidige tijd in de tijdzone van de site (MySQL-formaat). */
function lwt_mc_nu($verschuiving = 0)
{
    return wp_date('Y-m-d H:i:s', time() + $verschuiving);
}
