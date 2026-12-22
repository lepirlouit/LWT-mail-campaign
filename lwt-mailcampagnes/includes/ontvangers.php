<?php
// Doelgroepen en ontvangers van een campagne.
// Een doelgroep is een lijst groepen gescheiden door « | »:
//   leden            de leden van dit jaar (Instellingen: tabel ledenlijst, kolom lid; of WordPress-rollen)
//   leden_vorig      de leden van vorig jaar (tabel ledenlijst, kolom lid2022)
//   oud_leden        de oud-leden: in ledenlijst, maar lid noch dit jaar noch vorig jaar
//   sympathisanten   de actieve sympathisanten (beheerd in de plugin)
//   rol:<slug>       de WordPress-gebruikers met die rol

if (!defined('ABSPATH')) {
    exit;
}

/** Groepen uit een doelgroep, zonder dubbels, in een vaste volgorde. */
function lwt_mc_groepen($doelgroep)
{
    $groepen = array();
    foreach (explode('|', (string) $doelgroep) as $g) {
        $g = trim($g);
        if ($g === 'leden' || $g === 'leden_vorig' || $g === 'oud_leden' || $g === 'sympathisanten') {
            $groepen[$g] = $g;
        } elseif (strpos($g, 'rol:') === 0 && preg_match('/^[a-z0-9_-]+$/i', substr($g, 4))) {
            $groepen[$g] = $g;
        }
    }
    return array_values($groepen);
}

/** Waarde om op te slaan voor de aangevinkte groepen. */
function lwt_mc_doelgroep_schrijven(array $waarden)
{
    return implode('|', lwt_mc_groepen(implode('|', $waarden)));
}

function lwt_mc_groep_label($g)
{
    if ($g === 'leden') {
        return 'Leden dit jaar';
    }
    if ($g === 'leden_vorig') {
        return 'Leden vorig jaar';
    }
    if ($g === 'oud_leden') {
        return 'Oud-leden';
    }
    if ($g === 'sympathisanten') {
        return 'Sympathisanten';
    }
    $slug = substr($g, 4);
    $namen = wp_roles()->get_names();
    return 'Rol « ' . (isset($namen[$slug]) ? translate_user_role($namen[$slug]) : $slug) . ' »';
}

function lwt_mc_doelgroep_label($doelgroep)
{
    $groepen = lwt_mc_groepen($doelgroep);
    return $groepen ? implode(' + ', array_map('lwt_mc_groep_label', $groepen)) : '(geen doelgroep)';
}

/** Alle groepen die in het formulier aangeboden worden: sleutel → label. */
function lwt_mc_beschikbare_groepen()
{
    $groepen = array('leden' => 'Leden dit jaar');
    if (lwt_mc_leden_uit_ledenlijst()) {
        $groepen['leden_vorig'] = 'Leden vorig jaar';
        $groepen['oud_leden'] = 'Oud-leden';
    }
    $groepen['sympathisanten'] = 'Sympathisanten';
    foreach (wp_roles()->get_names() as $slug => $naam) {
        $groepen['rol:' . $slug] = 'Rol « ' . translate_user_role($naam) . ' »';
    }
    return $groepen;
}

// ---------- Gebruikers ----------

/** Waar als de huidige leden uit de tabel ledenlijst komen (en niet uit de WordPress-rollen). */
function lwt_mc_leden_uit_ledenlijst()
{
    return lwt_mc_instelling('leden_modus') === 'ledenlijst';
}

/** Kolommen van de tabel ledenlijst (leeg als de tabel niet bestaat). */
function lwt_mc_ledenlijst_kolommen()
{
    global $wpdb;
    if (!$wpdb->get_var("SHOW TABLES LIKE 'ledenlijst'")) {
        return array();
    }
    return $wpdb->get_col('SHOW COLUMNS FROM ledenlijst');
}

/** Kolom van ledenlijst die aangeeft wie lid is: dit jaar (« leden ») of vorig jaar (« leden_vorig »). */
function lwt_mc_ledenlijst_kolom($groep = 'leden')
{
    return (string) lwt_mc_instelling($groep === 'leden_vorig' ? 'ledenlijst_kolom_vorig' : 'ledenlijst_kolom');
}

/** Waar als de tabel ledenlijst bestaat, met e-mail, voornaam, naam en de kolom(men) die aangeven wie lid is. */
function lwt_mc_ledenlijst_bruikbaar($groep = 'leden')
{
    $kolommen = lwt_mc_ledenlijst_kolommen();
    $nodig = $groep === 'oud_leden'
        ? array(lwt_mc_ledenlijst_kolom('leden'), lwt_mc_ledenlijst_kolom('leden_vorig'))
        : array(lwt_mc_ledenlijst_kolom($groep));
    return !array_diff(array_merge(array('email', 'voornaam', 'naam'), $nodig), $kolommen);
}

/**
 * Huidige leden uit de tabel ledenlijst: de rijen waar de gekozen kolom (standaard « lid ») de gekozen waarde heeft
 * (standaard « ja »; hoofdletters en spaties tellen niet). Naam en e-mail komen uit ledenlijst zelf: een lid hoeft
 * geen account op de site te hebben. Een veld met meerdere adressen (gescheiden door ; , / of spaties) geeft
 * meerdere regels.
 */
function lwt_mc_leden_ledenlijst($groep = 'leden')
{
    global $wpdb;
    if (!lwt_mc_ledenlijst_bruikbaar($groep)) {
        return array();
    }
    $waarde = strtolower(trim((string) lwt_mc_instelling('ledenlijst_waarde')));
    if ($groep === 'oud_leden') {
        // Oud-leden: lid noch dit jaar noch vorig jaar (een lege kolom telt als « niet lid »).
        $dit = esc_sql(lwt_mc_ledenlijst_kolom('leden'));
        $vorig = esc_sql(lwt_mc_ledenlijst_kolom('leden_vorig'));
        $rijen = $wpdb->get_results($wpdb->prepare(
            "SELECT voornaam, naam, email FROM ledenlijst WHERE LOWER(TRIM(IFNULL(`$dit`, ''))) <> %s AND LOWER(TRIM(IFNULL(`$vorig`, ''))) <> %s AND email LIKE %s ORDER BY naam, voornaam",
            $waarde,
            $waarde,
            '%@%'
        ));
    } else {
        $kolom = lwt_mc_ledenlijst_kolom($groep);
        $rijen = $wpdb->get_results($wpdb->prepare(
            "SELECT voornaam, naam, email FROM ledenlijst WHERE LOWER(TRIM(`" . esc_sql($kolom) . "`)) = %s AND email LIKE %s ORDER BY naam, voornaam",
            $waarde,
            '%@%'
        ));
    }
    $bron = $groep === 'oud_leden' ? 'oud_lid' : 'lid';
    $uit = array();
    foreach ($rijen as $r) {
        foreach (preg_split('#[\s,;/]+#', (string) $r->email) as $email) {
            if ($email !== '') {
                $uit[] = array(
                    'bron' => $bron, 'gebruiker_id' => null, 'sympathisant_id' => null,
                    'email' => $email, 'voornaam' => (string) $r->voornaam, 'achternaam' => (string) $r->naam,
                );
            }
        }
    }
    return $uit;
}

/** IDs van de huidige leden als ze uit de WordPress-rollen komen. */
function lwt_mc_leden_ids()
{
    if (lwt_mc_leden_uit_ledenlijst()) {
        return array();
    }
    $rollen = (array) lwt_mc_instelling('leden_rollen');
    if (!$rollen) {
        return array();
    }
    return array_map('intval', get_users(array('role__in' => $rollen, 'fields' => 'ID')));
}

/** Gebruikers van een groep (IDs). */
function lwt_mc_groep_gebruikers($g)
{
    if ($g === 'leden') {
        return lwt_mc_leden_ids();
    }
    if (strpos($g, 'rol:') === 0) {
        return array_map('intval', get_users(array('role' => substr($g, 4), 'fields' => 'ID')));
    }
    return array();
}

/** Gebruikers die Ultimate Member niet goedgekeurd heeft (in afwachting, afgewezen, gedeactiveerd). */
function lwt_mc_niet_goedgekeurd()
{
    global $wpdb;
    if (!lwt_mc_instelling('um_goedgekeurd')) {
        return array();
    }
    return array_flip(array_map('intval', $wpdb->get_col(
        "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'account_status' AND meta_value <> 'approved'"
    )));
}

/**
 * Sleutel om dubbels te herkennen: het adres in kleine letters; voor Gmail (gmail.com, googlemail.com) ook zonder
 * punten en zonder « +… » in het deel voor de @, want a.b+x@gmail.com en ab@gmail.com komen in dezelfde mailbox.
 */
function lwt_mc_adres_sleutel($email)
{
    $email = strtolower(trim((string) $email));
    $at = strrpos($email, '@');
    if ($at === false) {
        return $email;
    }
    $lokaal = substr($email, 0, $at);
    $domein = substr($email, $at + 1);
    if ($domein === 'gmail.com' || $domein === 'googlemail.com') {
        $plus = strpos($lokaal, '+');
        if ($plus !== false) {
            $lokaal = substr($lokaal, 0, $plus);
        }
        return str_replace('.', '', $lokaal) . '@gmail.com';
    }
    return $email;
}

/** Afgemelde adressen, als sleutels van lwt_mc_adres_sleutel() (een Gmail-variant van een afgemeld adres telt ook). */
function lwt_mc_afgemelde_adressen()
{
    global $wpdb;
    return array_flip(array_map('lwt_mc_adres_sleutel', $wpdb->get_col('SELECT email FROM ' . lwt_mc_tabel('afmeldingen'))));
}

// ---------- Ontvangers ----------

/**
 * Ontvangers van een doelgroep: één regel per adres (een gedeeld adres krijgt maar één e-mail; een lid gaat voor
 * op een oud-lid en een oud-lid op een sympathisant met hetzelfde adres; Gmail-varianten zoals a.b@gmail.com en ab@gmail.com tellen als één adres,
 * het eerste wordt gebruikt), zonder afgemelde of ongeldige adressen.
 * Elke regel: bron (lid, oud_lid of sympathisant), gebruiker_id, sympathisant_id, email, voornaam, achternaam.
 */
function lwt_mc_ontvangers($doelgroep)
{
    global $wpdb;
    $groepen = lwt_mc_groepen($doelgroep);
    $afgemeld = lwt_mc_afgemelde_adressen();
    $gezien = array();

    $voeg_toe = function (array $r) use (&$gezien, $afgemeld) {
        $email = strtolower(trim($r['email']));
        $sleutel = lwt_mc_adres_sleutel($email);
        if (!is_email($email) || isset($afgemeld[$sleutel]) || isset($gezien[$sleutel])) {
            return;
        }
        $r['email'] = $email;
        $gezien[$sleutel] = $r;
    };

    if (lwt_mc_leden_uit_ledenlijst()) {
        // Volgorde = voorrang bij een gedeeld adres: leden dit jaar, vorig jaar, dan oud-leden.
        foreach (array('leden', 'leden_vorig', 'oud_leden') as $groep) {
            if (in_array($groep, $groepen, true)) {
                foreach (lwt_mc_leden_ledenlijst($groep) as $r) {
                    $voeg_toe($r);
                }
            }
        }
    }

    $ids = array();
    foreach ($groepen as $g) {
        foreach (lwt_mc_groep_gebruikers($g) as $id) {
            $ids[$id] = true;
        }
    }
    if ($ids) {
        $uitgesloten = lwt_mc_niet_goedgekeurd();
        $ids = array_diff(array_keys($ids), array_keys($uitgesloten));
        foreach (array_chunk($ids, 500) as $stuk) {
            $gebruikers = get_users(array('include' => $stuk, 'orderby' => 'display_name', 'fields' => 'all'));
            update_meta_cache('user', $stuk);
            foreach ($gebruikers as $u) {
                $voornaam = (string) get_user_meta($u->ID, 'first_name', true);
                $achternaam = (string) get_user_meta($u->ID, 'last_name', true);
                if ($voornaam === '' && $achternaam === '') {
                    $voornaam = $u->display_name;
                }
                $voeg_toe(array(
                    'bron' => 'lid', 'gebruiker_id' => (int) $u->ID, 'sympathisant_id' => null,
                    'email' => $u->user_email, 'voornaam' => $voornaam, 'achternaam' => $achternaam,
                ));
            }
        }
    }

    if (in_array('sympathisanten', $groepen, true)) {
        $rijen = $wpdb->get_results('SELECT id, voornaam, achternaam, email FROM ' . lwt_mc_tabel('sympathisanten') . ' WHERE actief = 1 ORDER BY achternaam, voornaam');
        foreach ($rijen as $s) {
            $voeg_toe(array(
                'bron' => 'sympathisant', 'gebruiker_id' => null, 'sympathisant_id' => (int) $s->id,
                'email' => $s->email, 'voornaam' => $s->voornaam, 'achternaam' => $s->achternaam,
            ));
        }
    }

    /** Filter om de lijst aan te passen (bv. een extra groep of uitzondering). */
    return array_values(apply_filters('lwt_mc_ontvangers', array_values($gezien), $groepen));
}

/** Variabelen voor een ontvanger. */
function lwt_mc_vars($r)
{
    $r = (array) $r;
    $voornaam = isset($r['voornaam']) ? (string) $r['voornaam'] : '';
    $achternaam = isset($r['achternaam']) ? (string) $r['achternaam'] : '';
    return array(
        'voornaam'   => $voornaam,
        'achternaam' => $achternaam,
        'naam'       => trim($voornaam . ' ' . $achternaam),
        'email'      => isset($r['email']) ? (string) $r['email'] : '',
        'site'       => home_url('/'),
        'site_naam'  => get_bloginfo('name'),
    );
}
