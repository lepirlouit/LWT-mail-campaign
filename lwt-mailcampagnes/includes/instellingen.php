<?php
// Instellingen (optie lwt_mc_instellingen), met standaardwaarden.

if (!defined('ABSPATH')) {
    exit;
}

function lwt_mc_standaard_instellingen()
{
    return array(
        // Leeg: de afzender van WordPress / WP Mail SMTP.
        'afzender_naam'  => get_bloginfo('name'),
        'afzender_email' => '',
        'antwoord_email' => '',
        // Opmaak van de e-mail.
        'kop'            => get_bloginfo('name'),
        'kleur'          => '#14315b',
        // Wie is een « huidig lid » ?
        //  rollen     : WordPress-gebruikers met een van de gekozen rollen;
        //  ledenlijst : rijen van de tabel ledenlijst waar kolom ledenlijst_kolom de waarde ledenlijst_waarde heeft
        //               (standaard lid = ja); naam en e-mail uit ledenlijst zelf.
        'leden_modus'      => 'ledenlijst',
        'ledenlijst_kolom'  => 'lid',
        'ledenlijst_waarde' => 'ja',
        'leden_rollen'   => array('subscriber'),
        // Gebruikers die bij Ultimate Member niet « approved » zijn, overslaan.
        'um_goedgekeurd' => 1,
        // Rollen (naast beheerder) die mailcampagnes mogen opstellen en versturen.
        'toegang_rollen' => array(),
        'voet_lid'          => 'Je ontvangt dit bericht als lid van {{site_naam}}.',
        'voet_sympathisant' => 'Je ontvangt dit bericht als sympathisant van {{site_naam}}.',
    );
}

function lwt_mc_instelling($sleutel)
{
    $opgeslagen = get_option('lwt_mc_instellingen', array());
    $alles = array_merge(lwt_mc_standaard_instellingen(), is_array($opgeslagen) ? $opgeslagen : array());
    return isset($alles[$sleutel]) ? $alles[$sleutel] : null;
}

/** Geeft (of ontneemt) het recht LWT_MC_RECHT aan de gekozen rollen. Beheerders houden het altijd. */
function lwt_mc_toegang_toepassen(array $rollen)
{
    foreach (wp_roles()->role_objects as $slug => $rol) {
        if ($slug === 'administrator') {
            $rol->add_cap(LWT_MC_RECHT);
        } elseif (in_array($slug, $rollen, true)) {
            $rol->add_cap(LWT_MC_RECHT);
        } else {
            $rol->remove_cap(LWT_MC_RECHT);
        }
    }
}
