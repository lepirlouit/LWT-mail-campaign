<?php
// Openbare adressen van de e-mails, op de startpagina van de site:
//   ?lwt-mail=o&t=<token>              pixel (opening)
//   ?lwt-mail=k&t=<token>&n=<n>        klik op link n → doorverwijzing naar het echte adres
//   ?lwt-mail=afmelden&t=<token>       afmelden. GET: bevestigingspagina (virusscanners van mailprogramma's
//                                      volgen de links: niet afmelden bij een loutere bezoek). POST: afmelden,
//                                      via de knop of in één klik door het mailprogramma (RFC 8058).

if (!defined('ABSPATH')) {
    exit;
}

add_action('init', 'lwt_mc_openbaar', 1);

function lwt_mc_openbaar()
{
    if (empty($_GET['lwt-mail'])) {
        return;
    }
    $soort = sanitize_key(wp_unslash($_GET['lwt-mail']));
    $token = isset($_GET['t']) ? preg_replace('/[^A-Za-z0-9_-]/', '', wp_unslash($_GET['t'])) : '';
    nocache_headers();
    if ($soort === 'o') {
        lwt_mc_opening($token);
        header('Content-Type: image/gif');
        // GIF van 1×1, doorzichtig.
        echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        exit;
    }
    if ($soort === 'k') {
        $adres = lwt_mc_klik($token, isset($_GET['n']) ? (int) $_GET['n'] : -1);
        // Het adres komt uit de tekst van de campagne, niet uit de link: geen open doorverwijzing.
        wp_redirect($adres ? $adres : home_url('/'), 302, 'LWT Mailcampagnes');
        exit;
    }
    if ($soort === 'afmelden') {
        lwt_mc_afmeldpagina($token);
        exit;
    }
}

function lwt_mc_ontvanger_van($token)
{
    global $wpdb;
    if (strlen($token) < 20) {
        return null;
    }
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . lwt_mc_tabel('ontvangers') . ' WHERE token = %s', $token));
}

function lwt_mc_opening($token)
{
    global $wpdb;
    $r = lwt_mc_ontvanger_van($token);
    if (!$r) {
        return;
    }
    $wpdb->query($wpdb->prepare(
        'UPDATE ' . lwt_mc_tabel('ontvangers') . ' SET openingen = openingen + 1, geopend = COALESCE(geopend, %s) WHERE id = %d',
        lwt_mc_nu(),
        $r->id
    ));
}

/** Registreert de klik en geeft het echte adres van link n, of null. */
function lwt_mc_klik($token, $n)
{
    global $wpdb;
    $r = lwt_mc_ontvanger_van($token);
    if (!$r || $n < 0) {
        return null;
    }
    $c = lwt_mc_campagne($r->campagne_id);
    if (!$c) {
        return null;
    }
    $links = lwt_mc_links(lwt_mc_samenvoegen($c->inhoud, $c->handtekening_html));
    if (!isset($links[$n])) {
        return null;
    }
    $nu = lwt_mc_nu();
    // Een klik bewijst ook de opening (afbeeldingen geblokkeerd door het mailprogramma).
    $wpdb->query($wpdb->prepare(
        'UPDATE ' . lwt_mc_tabel('ontvangers') . ' SET kliks = kliks + 1, geklikt = COALESCE(geklikt, %s), geopend = COALESCE(geopend, %s) WHERE id = %d',
        $nu,
        $nu,
        $r->id
    ));
    $adres = lwt_mc_absoluut(lwt_mc_vervangen($links[$n], lwt_mc_vars($r)), lwt_mc_basis($c));
    return preg_match('#^(https?://|mailto:)#i', $adres) ? $adres : null;
}

/** Redenen waarom een adres geen campagnes meer krijgt: sleutel → label. */
function lwt_mc_afmeldredenen()
{
    return array('afgemeld' => 'Afgemeld', 'ongeldig' => 'Ongeldig adres');
}

/**
 * Zet een adres op de lijst Afmeldingen. Reden « afgemeld » (de persoon zelf) of « ongeldig » (het adres bestaat niet).
 * Een adres dat al op de lijst staat, blijft ongewijzigd; behalve een ongeldig adres waarvan de persoon zich nu zelf
 * afmeldt: dat wordt « afgemeld », want die keuze moet blijven gelden als het adres later weer werkt.
 */
function lwt_mc_afmelden($email, $campagne_id = null, $reden = 'afgemeld')
{
    global $wpdb;
    $email = strtolower(trim($email));
    $reden = array_key_exists($reden, lwt_mc_afmeldredenen()) ? $reden : 'afgemeld';
    $wpdb->query($wpdb->prepare(
        'INSERT INTO ' . lwt_mc_tabel('afmeldingen') . ' (email, campagne_id, reden, aangemaakt) VALUES (%s, ' . ($campagne_id ? (int) $campagne_id : 'NULL') . ', %s, %s)'
        . " ON DUPLICATE KEY UPDATE campagne_id = IF(reden = 'ongeldig' AND VALUES(reden) = 'afgemeld', VALUES(campagne_id), campagne_id),"
        . " aangemaakt = IF(reden = 'ongeldig' AND VALUES(reden) = 'afgemeld', VALUES(aangemaakt), aangemaakt),"
        . " reden = IF(reden = 'ongeldig' AND VALUES(reden) = 'afgemeld', 'afgemeld', reden)",
        $email,
        $reden,
        lwt_mc_nu()
    ));
}

function lwt_mc_afmeldpagina($token)
{
    $proef = $token === 'proef';
    $r = $proef ? null : lwt_mc_ontvanger_van($token);
    $gedaan = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $r) {
        lwt_mc_afmelden($r->email, $r->campagne_id);
        $gedaan = true;
        // Afmelden in één klik: het mailprogramma toont de pagina niet.
        if (isset($_POST['List-Unsubscribe']) && $_POST['List-Unsubscribe'] === 'One-Click') {
            status_header(200);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'OK';
            return;
        }
    }
    $contact = lwt_mc_instelling('antwoord_email');
    if (!$contact) {
        $contact = get_option('admin_email');
    }
    $schrijf = 'Schrijf ons op <a href="mailto:' . esc_attr($contact) . '">' . esc_html($contact) . '</a>';

    if ($proef) {
        $titel = 'Proefmail';
        $tekst = '<p>Dit is een proefmail: de afmeldlink werkt in de e-mails die naar de leden en sympathisanten vertrekken.</p>';
    } elseif (!$r) {
        status_header(404);
        $titel = 'Ongeldige link';
        $tekst = '<p>Deze link is niet geldig. ' . $schrijf . ' om geen e-mails meer te ontvangen.</p>';
    } elseif ($gedaan) {
        $titel = 'Je bent afgemeld';
        $tekst = '<p>Het adres <strong>' . esc_html($r->email) . '</strong> ontvangt geen e-mails van de club meer. Een vergissing? ' . $schrijf . '.</p>';
    } else {
        $titel = 'Geen e-mails meer ontvangen?';
        $tekst = '<p>Het adres <strong>' . esc_html($r->email) . '</strong> zal geen berichten van ' . esc_html(get_bloginfo('name')) . ' meer ontvangen (nieuws, uitnodigingen, ritten…).</p>'
            . '<form method="post"><button type="submit">Afmelden</button></form>';
    }
    $kleur = lwt_mc_kleur();
    status_header(isset($titel) && !$r && !$proef ? 404 : 200);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    ?><!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html($titel . ' · ' . get_bloginfo('name')); ?></title>
<style>
  body { margin: 0; background: #f3f4f6; font: 16px/1.55 -apple-system, 'Segoe UI', Helvetica, Arial, sans-serif; color: #1d2433; }
  .kop { background: #fff; padding: 20px 24px; text-align: center; border-bottom: 5px solid <?php echo esc_html($kleur); ?>; }
  .kop a { color: #2e2b26; text-decoration: none; font-size: 20px; font-weight: 800; }
  .kop img { width: 230px; max-width: 70%; height: auto; }
  .kaart { max-width: 560px; margin: 40px auto; background: #fff; border-radius: 14px; padding: 28px 32px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
  h1 { margin: 0 0 12px; font-size: 24px; color: #2e2b26; }
  a { color: <?php echo esc_html($kleur); ?>; }
  button { background: #b91c1c; color: #fff; border: 0; border-radius: 8px; padding: 12px 22px; font-size: 16px; font-weight: 600; cursor: pointer; }
</style>
</head>
<body>
<div class="kop"><a href="<?php echo esc_url(home_url('/')); ?>"><?php echo lwt_mc_logo() ? '<img src="' . esc_url(lwt_mc_logo()) . '" alt="' . esc_attr(lwt_mc_instelling('kop')) . '">' : esc_html(lwt_mc_instelling('kop')); ?></a></div>
<div class="kaart">
<h1><?php echo esc_html($titel); ?></h1>
<?php echo $tekst; // phpcs:ignore WordPress.Security.EscapeOutput -- hierboven opgebouwd en geëscapet ?>
</div>
</body>
</html>
    <?php
}
