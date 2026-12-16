<?php
// Opmaak van de campagnemails. De tekst komt uit de editor van WordPress (TinyMCE): HTML, opgeschoond bij het
// opslaan en opnieuw bij het renderen (alleen toegelaten tags). Voor de verzending krijgt hij inline stijlen
// (mailprogramma's negeren stijlbladen), absolute adressen, opvolgingslinks en de variabelen {{voornaam}}…
// De links worden genummerd in de volgorde van de tekst (inhoud, dan handtekening): het nummer volstaat voor de
// opvolgingslink (?lwt-mail=k&t=<token>&n=<n>) om het echte adres terug te vinden, zonder het op te slaan.

if (!defined('ABSPATH')) {
    exit;
}

function lwt_mc_variabelen()
{
    return array(
        'voornaam'   => 'Voornaam',
        'achternaam' => 'Achternaam',
        'naam'       => 'Voornaam en achternaam',
        'email'      => 'E-mailadres van de ontvanger',
        'site'       => 'Adres van de website',
        'site_naam'  => 'Naam van de website',
    );
}

define('LWT_MC_RE_VARIABELE', '/\{\{\s*([a-z_]+)\s*\}\}/');

/** Vervangt de variabelen (platte tekst: onderwerp, adressen). */
function lwt_mc_vervangen($tekst, array $vars)
{
    return preg_replace_callback(LWT_MC_RE_VARIABELE, function ($m) use ($vars) {
        return isset($vars[$m[1]]) ? $vars[$m[1]] : '';
    }, (string) $tekst);
}

/** Onbekende variabelen in een tekst (om de invoer te weigeren). */
function lwt_mc_onbekende_variabelen($tekst)
{
    preg_match_all(LWT_MC_RE_VARIABELE, (string) $tekst, $m);
    return array_values(array_diff(array_unique($m[1]), array_keys(lwt_mc_variabelen())));
}

// ---------- Opschonen ----------

/** Toegelaten HTML in een e-mail: eenvoudige opmaak, links, afbeeldingen. Op alle ingevoerde HTML toepassen. */
function lwt_mc_opschonen($html)
{
    $html = (string) $html;
    // Zoals in de editor: <b> → <strong>, <i> → <em>, <h1> → <h2>.
    $html = preg_replace(array('#<(/?)b(\s|>)#i', '#<(/?)i(\s|>)#i', '#<(/?)h1(\s|>)#i'), array('<$1strong$2', '<$1em$2', '<$1h2$2'), $html);
    $stijl = array('style' => true);
    $toegelaten = array(
        'p' => $stijl, 'div' => $stijl, 'span' => $stijl, 'br' => array(),
        'strong' => $stijl, 'em' => $stijl, 'u' => $stijl, 's' => $stijl, 'del' => $stijl, 'sup' => array(),
        'h2' => $stijl, 'h3' => $stijl, 'h4' => $stijl,
        'ul' => $stijl, 'ol' => $stijl, 'li' => $stijl, 'blockquote' => $stijl, 'hr' => array(),
        'a' => array('href' => true, 'style' => true),
        'img' => array('src' => true, 'alt' => true, 'width' => true, 'height' => true, 'style' => true),
        'table' => array('style' => true, 'width' => true), 'tbody' => array(), 'tr' => array(), 'td' => array('style' => true, 'width' => true, 'valign' => true),
    );
    $html = wp_kses($html, $toegelaten, array('http', 'https', 'mailto'));
    // Afbeeldingen zonder volledig adres (de mailprogramma's moeten ze kunnen ophalen).
    $html = preg_replace('#<img\b(?![^>]*\bsrc="(?:https?:)?//)[^>]*>#i', '', $html);
    // Lege paragraaf achteraan, achtergelaten door de editor.
    $html = preg_replace('#(<p>(\s|&nbsp;|<br\s*/?>)*</p>\s*)+$#', '', $html);
    return trim($html);
}

/** Waar als de HTML geen tekst en geen afbeelding bevat. */
function lwt_mc_is_leeg($html)
{
    if (preg_match('/<img\b/i', (string) $html)) {
        return false;
    }
    return trim(str_replace(array('&nbsp;', "\xC2\xA0"), ' ', wp_strip_all_tags((string) $html))) === '';
}

// ---------- DOM ----------

/** Laadt een HTML-fragment; geeft [document, wortel-element]. */
function lwt_mc_dom($html)
{
    $doc = new DOMDocument('1.0', 'UTF-8');
    $vorige = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><html><body><div id="lwt-mc-wortel">' . $html . '</div></body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($vorige);
    return array($doc, $doc->getElementById('lwt-mc-wortel'));
}

function lwt_mc_dom_html(DOMDocument $doc, DOMNode $wortel)
{
    $uit = '';
    foreach ($wortel->childNodes as $kind) {
        $uit .= $doc->saveHTML($kind);
    }
    return $uit;
}

/** Ruwe adressen (variabelen niet vervangen) van de links, in volgorde. */
function lwt_mc_links($html)
{
    list($doc, $wortel) = lwt_mc_dom(lwt_mc_opschonen($html));
    $links = array();
    foreach ($wortel->getElementsByTagName('a') as $a) {
        if ($a->getAttribute('href') !== '') {
            $links[] = $a->getAttribute('href');
        }
    }
    return $links;
}

/** Inhoud en handtekening samen (één nummering van de links). */
function lwt_mc_samenvoegen($inhoud, $handtekening)
{
    return ($handtekening && !lwt_mc_is_leeg($handtekening)) ? $inhoud . '<div>' . $handtekening . '</div>' : $inhoud;
}

function lwt_mc_absoluut($adres, $basis)
{
    return ($basis && strpos($adres, '/') === 0 && strpos($adres, '//') !== 0) ? rtrim($basis, '/') . $adres : $adres;
}

// ---------- Renderen voor de verzending ----------

function lwt_mc_stijlen($grootte, $kleur)
{
    $donker = LWT_MC_DONKER;
    $p = "margin:0 0 {$grootte}px;font-size:{$grootte}px;line-height:1.6;color:#3a3a3a";
    return array(
        'p'          => $p,
        'div'        => $p,
        'h2'         => "margin:28px 0 10px;font-weight:800;font-size:21px;line-height:1.3;color:$donker",
        'h3'         => "margin:22px 0 8px;font-size:17px;font-weight:800;color:$kleur",
        'h4'         => "margin:18px 0 6px;font-size:15px;font-weight:800;color:$donker;text-transform:uppercase;letter-spacing:.5px",
        'ul'         => "$p;padding-left:22px",
        'ol'         => "$p;padding-left:22px",
        'li'         => 'margin:0 0 6px',
        'a'          => "color:$kleur;font-weight:700;text-decoration:underline",
        'strong'     => "color:$donker",
        'blockquote' => "margin:0 0 18px;padding:16px 18px 2px;border-left:4px solid $kleur;background:#fdf2f4;color:$donker;border-radius:0 8px 8px 0",
        'hr'         => 'border:0;border-top:1px solid #e7e5e4;margin:28px 0',
        'img'        => 'max-width:100%;height:auto;border:0;border-radius:6px',
        'sup'        => 'font-size:70%;line-height:0',
    );
}

/**
 * HTML klaar voor verzending (inline stijlen, absolute adressen, opvolgingslinks, variabelen) en tekstversie.
 * $opties: vars, basis, link (callable n, adres → adres in de HTML), grootte (16; 14 voor de handtekening).
 */
function lwt_mc_renderen($html, array $opties = array())
{
    $vars    = isset($opties['vars']) ? $opties['vars'] : array();
    $basis   = isset($opties['basis']) ? $opties['basis'] : '';
    $link    = isset($opties['link']) ? $opties['link'] : null;
    $grootte = isset($opties['grootte']) ? (int) $opties['grootte'] : 16;
    $stijlen = lwt_mc_stijlen($grootte, lwt_mc_kleur());

    $proper = lwt_mc_opschonen($html);
    list($doc, $wortel) = lwt_mc_dom($proper);
    $n = 0;
    $elementen = array();
    foreach ($wortel->getElementsByTagName('*') as $el) {
        $elementen[] = $el; // eerst verzamelen: de lijst verandert niet tijdens het wijzigen van attributen
    }
    foreach ($elementen as $el) {
        $tag = strtolower($el->tagName);
        if ($tag === 'a' && $el->getAttribute('href') !== '') {
            $adres = lwt_mc_absoluut(lwt_mc_vervangen($el->getAttribute('href'), $vars), $basis);
            $el->setAttribute('href', $link ? call_user_func($link, $n, $adres) : $adres);
            $n++;
        }
        if ($tag === 'img') {
            $el->setAttribute('src', lwt_mc_absoluut($el->getAttribute('src'), $basis));
            $breedte = (int) $el->getAttribute('width');
            if ($breedte > 0) {
                $el->setAttribute('width', (string) min($breedte, 704));
            }
            $el->removeAttribute('height');
        }
        if (isset($stijlen[$tag])) {
            $el->setAttribute('style', trim($stijlen[$tag] . ';' . $el->getAttribute('style'), ';'));
        }
    }
    $klaar = lwt_mc_dom_html($doc, $wortel);
    // Variabelen: geëscapete waarden, geldig in de tekst en in de attributen.
    $klaar = preg_replace_callback(LWT_MC_RE_VARIABELE, function ($m) use ($vars) {
        return esc_html(isset($vars[$m[1]]) ? $vars[$m[1]] : '');
    }, $klaar);
    return array('html' => $klaar, 'tekst' => lwt_mc_naar_tekst($proper, $vars, $basis));
}

/** Tekstversie van een opgeschoonde HTML. */
function lwt_mc_naar_tekst($html, array $vars = array(), $basis = '')
{
    $t = preg_replace_callback('#<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', function ($m) use ($basis) {
        $adres = lwt_mc_absoluut(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), $basis);
        $label = trim(wp_strip_all_tags($m[2]));
        // Link waarvan de tekst al het adres is (« info@… », « www.… »): maar één keer.
        $naakt = rtrim(preg_replace('#^(mailto:|https?://)#', '', $adres), '/');
        if ($label === '' || $label === $adres || rtrim($label, '/') === $naakt) {
            return strpos($adres, 'mailto:') === 0 ? $naakt : $adres;
        }
        return "$label ($adres)";
    }, $html);
    $t = preg_replace('#<img [^>]*alt="([^"]+)"[^>]*>#i', '[$1]', $t);
    $t = preg_replace('#<br\s*/?>#i', "\n", $t);
    $t = preg_replace('#<li[^>]*>#i', '- ', $t);
    $t = preg_replace('#<hr\s*/?>#i', "\n----\n", $t);
    $t = preg_replace_callback('#</(p|div|h2|h3|h4|li|ul|ol|blockquote|tr)>#i', function ($m) {
        return strtolower($m[1]) === 'li' ? "\n" : "\n\n";
    }, $t);
    // Titels in hoofdletters, behalve de adressen van de links.
    $t = preg_replace_callback('#<h2[^>]*>(.*?)(?=\n\n)#s', function ($m) {
        $delen = preg_split('#(\((?:https?://|mailto:)[^)\s]*\))#', $m[1], -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($delen as $i => $d) {
            if ($i % 2 === 0) {
                $delen[$i] = mb_strtoupper($d, 'UTF-8');
            }
        }
        return implode('', $delen);
    }, $t);
    $t = wp_strip_all_tags($t, false);
    $t = html_entity_decode(str_replace('&nbsp;', ' ', $t), ENT_QUOTES, 'UTF-8');
    $t = str_replace("\xC2\xA0", ' ', $t);
    $t = preg_replace("/[ \t]+\n/", "\n", $t);
    $t = preg_replace("/\n{3,}/", "\n\n", $t);
    return lwt_mc_vervangen(trim($t), $vars);
}

/** Donkere kleur van het logo (tekst, titels, voet). */
define('LWT_MC_DONKER', '#2e2b26');

/** Accentkleur (standaard het rood van het LWT-logo). */
function lwt_mc_kleur()
{
    $k = sanitize_hex_color(lwt_mc_instelling('kleur'));
    return $k ? $k : '#eb0029';
}

/** Adres van het logo bovenaan de e-mail (leeg: de titel in tekst). */
function lwt_mc_logo()
{
    $logo = lwt_mc_instelling('logo');
    $logo = $logo === null ? LWT_MC_URL . 'assets/lwt-logo.png' : (string) $logo;
    // Site in https maar WordPress ingesteld op http: de messageries tonen liever een beveiligde afbeelding.
    return ($logo !== '' && strpos(home_url(), 'https://') === 0) ? set_url_scheme($logo, 'https') : $logo;
}

/**
 * Volledige e-mail in de opmaak van de club.
 * $opties: onderwerp, handtekening, basis, vars, link, afmelden (adres), pixel (adres), bron (lid|sympathisant).
 */
function lwt_mc_email($inhoud, array $opties)
{
    $vars = isset($opties['vars']) ? $opties['vars'] : array();
    $handtekening = isset($opties['handtekening']) ? $opties['handtekening'] : '';
    $link = isset($opties['link']) ? $opties['link'] : null;

    // Inhoud en handtekening apart gerenderd: de links van de handtekening volgen die van de inhoud.
    $c = lwt_mc_renderen($inhoud, $opties);
    $s = null;
    if ($handtekening && !lwt_mc_is_leeg($handtekening)) {
        $aantal = count(lwt_mc_links($inhoud));
        $s = lwt_mc_renderen($handtekening, array_merge($opties, array(
            'grootte' => 15,
            'link'    => $link ? function ($n, $a) use ($link, $aantal) {
                return call_user_func($link, $n + $aantal, $a);
            } : null,
        )));
    }
    $kleur = lwt_mc_kleur();
    $html = $s
        ? $c['html'] . "\n<div style=\"margin:28px 0 0;padding:18px 0 2px;border-top:1px solid #e7e5e4\">" . $s['html'] . '</div>'
        : $c['html'];
    $tekst = $s ? $c['tekst'] . "\n\n" . $s['tekst'] : $c['tekst'];
    $onderwerp = lwt_mc_vervangen(isset($opties['onderwerp']) ? $opties['onderwerp'] : '', $vars);

    $bron = (isset($opties['bron']) && $opties['bron'] === 'sympathisant') ? 'sympathisant' : 'lid';
    $voet = lwt_mc_vervangen(lwt_mc_instelling($bron === 'sympathisant' ? 'voet_sympathisant' : 'voet_lid'), $vars);
    $afmelden = isset($opties['afmelden']) ? $opties['afmelden'] : '';
    $kop = lwt_mc_instelling('kop');
    $site = home_url('/');
    $site_kort = preg_replace('#^https?://(www\.)?#', '', untrailingslashit($site));
    $adres = trim((string) lwt_mc_instelling('voet_adres'));
    $pixel = isset($opties['pixel']) ? $opties['pixel'] : '';
    $logo = lwt_mc_logo();
    $donker = LWT_MC_DONKER;
    $f = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif";

    $kopblok = $logo
        ? '<a href="' . esc_url($site) . '" style="text-decoration:none"><img src="' . esc_url($logo) . '" width="230" alt="' . esc_attr($kop) . '" style="display:block;margin:0 auto;width:230px;max-width:70%;height:auto;border:0"></a>'
        : '<a href="' . esc_url($site) . '" style="color:' . $donker . ';text-decoration:none;font-size:22px;font-weight:800;letter-spacing:.5px">' . esc_html($kop) . '</a>';
    $titel = $onderwerp !== ''
        ? '<h1 style="margin:0 0 22px;font-size:26px;line-height:1.25;font-weight:800;color:' . $donker . ';' . $f . '">' . esc_html($onderwerp) . '</h1>'
        : '';
    $pied = '<p style="margin:0 0 6px;font-weight:700;color:#ffffff;font-size:14px">' . esc_html($kop) . '</p>'
        . ($adres ? '<p style="margin:0 0 6px">' . nl2br(esc_html($adres)) . '</p>' : '')
        . '<p style="margin:0 0 14px"><a href="' . esc_url($site) . '" style="color:#ffffff;text-decoration:underline">' . esc_html($site_kort) . '</a></p>'
        . '<p style="margin:0">' . esc_html($voet)
        . ($afmelden ? ' <a href="' . esc_url($afmelden) . '" style="color:#d6d3d1;text-decoration:underline">Geen e-mails meer ontvangen</a>.' : '') . '</p>';

    $volledig = '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>' . esc_html($onderwerp) . '</title></head>
<body style="margin:0;padding:0;background:#f5f5f4">
<div style="display:none;max-height:0;overflow:hidden">' . esc_html(wp_trim_words($c['tekst'], 24, '…')) . '</div>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f5f5f4"><tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.06);' . $f . '">
<tr><td style="padding:26px 32px 22px;text-align:center;background:#ffffff">' . $kopblok . '</td></tr>
<tr><td style="height:5px;line-height:5px;font-size:0;background:' . $kleur . '">&nbsp;</td></tr>
<tr><td style="padding:32px 36px 12px">
' . $titel . $html . '
</td></tr>
<tr><td style="padding:22px 36px 26px;background:' . $donker . ';color:#d6d3d1;font-size:12px;line-height:1.6;' . $f . '">' . $pied . '</td></tr>
</table></td></tr></table>' . ($pixel ? '<img src="' . esc_url($pixel) . '" width="1" height="1" alt="" style="display:block;border:0">' : '') . '
</body></html>';

    return array(
        'onderwerp' => $onderwerp,
        'html'      => $volledig,
        'tekst'     => $tekst . "\n\n--\n" . $kop . ($adres ? "\n" . $adres : '') . "\n" . $site . "\n" . $voet . ($afmelden ? "\nGeen e-mails meer ontvangen: " . $afmelden : '') . "\n",
    );
}
