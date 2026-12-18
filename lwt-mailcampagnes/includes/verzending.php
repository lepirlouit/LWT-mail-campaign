<?php
// Verzending van de campagnes: start, pauze, hervatten, annuleren, en de gespreide verzending.
//
// De verzending loopt via WP-Cron (haak lwt_mc_tik; de cron van de hosting draait om de 5 minuten) en ook via de pagina van een campagne, die de
// voortgang elke 15 seconden ophaalt en daarbij een ronde doet. Elke lopende campagne stuurt e-mails aan het
// gekozen debiet (per_uur): de volgende verzending staat telkens 3600 / per_uur seconden later. Een ronde duurt
// hoogstens 90 seconden (wp-cli; 45 via wp-cron.php, 20 via de pagina) en houdt één slot vast (optie lwt_mc_slot), zodat twee rondes
// nooit samen versturen. Een ronde haalt de achterstand sinds de vorige in (tot 10 minuten): met een cron om de
// 5 minuten blijft het gekozen tempo per uur zo behouden, in kleine golven.

if (!defined('ABSPATH')) {
    exit;
}

function lwt_mc_token()
{
    return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
}

function lwt_mc_campagne($id)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . lwt_mc_tabel('campagnes') . ' WHERE id = %d', $id));
}

function lwt_mc_handtekening($id)
{
    global $wpdb;
    return $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . lwt_mc_tabel('handtekeningen') . ' WHERE id = %d', $id)) : null;
}

/** Adres van de site voor de opvolgingslinks. */
function lwt_mc_basis($c = null)
{
    return untrailingslashit(($c && !empty($c->basis_url)) ? $c->basis_url : home_url());
}

/** Openbaar adres voor opvolging: o (opening), k (klik), afmelden. */
function lwt_mc_url($soort, $token, $basis = null, $n = null)
{
    $args = array('lwt-mail' => $soort, 't' => $token);
    if ($n !== null) {
        $args['n'] = $n;
    }
    return add_query_arg($args, ($basis ? $basis : untrailingslashit(home_url())) . '/');
}

// ---------- Opbouw en verzending van één e-mail ----------

/** E-mail voor een ontvanger van een lopende campagne. */
function lwt_mc_email_voor($c, $r)
{
    $basis = lwt_mc_basis($c);
    $afmelden = lwt_mc_url('afmelden', $r->token, $basis);
    $mail = lwt_mc_email($c->inhoud, array(
        'onderwerp'    => $c->onderwerp,
        'handtekening' => $c->handtekening_html,
        'basis'        => $basis,
        'vars'         => lwt_mc_vars($r),
        'bron'         => $r->bron,
        'afmelden'     => $afmelden,
        'link'         => $c->opvolging ? function ($n) use ($r, $basis) {
            return lwt_mc_url('k', $r->token, $basis, $n);
        } : null,
        'pixel'        => $c->opvolging ? lwt_mc_url('o', $r->token, $basis) : '',
    ));
    $mail['afmelden'] = $afmelden;
    return $mail;
}

/**
 * Verstuurt via wp_mail (dus via WP Mail SMTP als dat actief is). Geeft true of een foutmelding.
 * $extra: bijkomende headers.
 */
function lwt_mc_versturen($naar, array $mail, array $extra = array())
{
    $headers = array('Content-Type: text/html; charset=UTF-8');
    $afzender = lwt_mc_instelling('afzender_email');
    if ($afzender && is_email($afzender)) {
        $naam = str_replace(array('"', "\r", "\n"), '', (string) lwt_mc_instelling('afzender_naam'));
        $headers[] = 'From: ' . ($naam ? "\"$naam\" <$afzender>" : $afzender);
    }
    $antwoord = lwt_mc_instelling('antwoord_email');
    if ($antwoord && is_email($antwoord)) {
        $headers[] = 'Reply-To: ' . $antwoord;
    }
    $headers = array_merge($headers, $extra);

    $fout = null;
    $bij_fout = function ($e) use (&$fout) {
        $fout = is_wp_error($e) ? $e->get_error_message() : 'Onbekende fout';
    };
    // Tekstversie naast de HTML (multipart/alternative): beter voor de spamfilters.
    $tekst = $mail['tekst'];
    $alt = function ($phpmailer) use ($tekst) {
        $phpmailer->AltBody = $tekst;
    };
    add_action('wp_mail_failed', $bij_fout);
    add_action('phpmailer_init', $alt);
    try {
        $ok = wp_mail($naar, $mail['onderwerp'], $mail['html'], $headers);
    } catch (Throwable $e) {
        $ok = false;
        $fout = $e->getMessage();
    }
    remove_action('phpmailer_init', $alt);
    remove_action('wp_mail_failed', $bij_fout);
    return $ok ? true : ($fout ? $fout : 'wp_mail gaf een fout terug');
}

/**
 * Proefmail naar een adres, zonder opvolging en zonder registratie: telt niet mee in de campagne.
 * De variabelen ({{voornaam}}…) zijn die van het lid of de sympathisant met dat adres, anders van de gebruiker.
 * $c: object met onderwerp, inhoud, handtekening_html.
 */
function lwt_mc_proefmail($c, $email, $voorvoegsel = '[Proef]')
{
    global $wpdb;
    $persoon = array('email' => $email, 'voornaam' => '', 'achternaam' => '', 'bron' => 'lid');
    $u = get_user_by('email', $email);
    if (!$u && wp_get_current_user()->user_email === $email) {
        $u = wp_get_current_user();
    }
    if ($u) {
        $persoon['voornaam'] = $u->first_name ? $u->first_name : $u->display_name;
        $persoon['achternaam'] = $u->last_name;
    } else {
        $s = $wpdb->get_row($wpdb->prepare('SELECT voornaam, achternaam FROM ' . lwt_mc_tabel('sympathisanten') . ' WHERE email = %s', $email));
        if ($s) {
            $persoon = array('email' => $email, 'voornaam' => $s->voornaam, 'achternaam' => $s->achternaam, 'bron' => 'sympathisant');
        }
    }
    $mail = lwt_mc_email($c->inhoud, array(
        'onderwerp'    => trim($voorvoegsel . ' ' . $c->onderwerp),
        'handtekening' => $c->handtekening_html,
        'basis'        => lwt_mc_basis(),
        'vars'         => lwt_mc_vars($persoon),
        'bron'         => $persoon['bron'],
        'afmelden'     => lwt_mc_url('afmelden', 'proef'),
    ));
    return lwt_mc_versturen($email, $mail);
}

/** Adressen voor een proefmail (gescheiden door komma's, puntkomma's, spaties of nieuwe regels). */
function lwt_mc_proef_adressen($invoer)
{
    $adressen = array_values(array_unique(array_filter(array_map(function ($a) {
        return strtolower(trim($a));
    }, preg_split('/[\s,;]+/', (string) $invoer)))));
    $ongeldig = array_filter($adressen, function ($a) {
        return !is_email($a);
    });
    if ($ongeldig) {
        return new WP_Error('ongeldig', 'Ongeldig adres: ' . implode(', ', $ongeldig) . '.');
    }
    if (!$adressen) {
        return new WP_Error('leeg', 'Geef minstens één adres op voor de proefmail.');
    }
    if (count($adressen) > LWT_MC_PROEF_MAX) {
        return new WP_Error('teveel', 'Een proefmail gaat naar hoogstens ' . LWT_MC_PROEF_MAX . ' adressen.');
    }
    return $adressen;
}

// ---------- Start, pauze, hervatten ----------

/** Legt de lijst van de ontvangers vast en start de verzending. Geeft het aantal ontvangers of een WP_Error. */
function lwt_mc_starten($id)
{
    global $wpdb;
    $c = lwt_mc_campagne($id);
    if (!$c || $c->status !== 'CONCEPT') {
        return new WP_Error('status', 'Deze campagne is al gestart: herlaad de pagina om de verzending te volgen.');
    }
    if (trim($c->onderwerp) === '' || lwt_mc_is_leeg($c->inhoud)) {
        return new WP_Error('leeg', 'Vul een onderwerp en een tekst in voor je de campagne start.');
    }
    $lijst = lwt_mc_ontvangers($c->doelgroep);
    if (!$lijst) {
        return new WP_Error('niemand', 'Deze doelgroep heeft geen enkel adres om naar te schrijven.');
    }
    $h = lwt_mc_handtekening($c->handtekening_id);
    $tabel = lwt_mc_tabel('campagnes');

    // De overgang CONCEPT → BEZIG dient als slot: komen twee starts tegelijk binnen (dubbelklik, twee
    // bestuursleden), dan lukt alleen de eerste. volgende_verzending blijft leeg tot de lijst volledig is, zodat
    // de verzending niet begint met een halve lijst.
    $gelukt = $wpdb->query($wpdb->prepare(
        "UPDATE $tabel SET status = 'BEZIG', basis_url = %s, handtekening_html = %s, gestart = %s, volgende_verzending = NULL, gewijzigd = %s WHERE id = %d AND status = 'CONCEPT'",
        untrailingslashit(home_url()),
        // Vastgelegde handtekening: ze later wijzigen verandert noch de resterende e-mails, noch de nummering van de links.
        ($h && !lwt_mc_is_leeg($h->html)) ? lwt_mc_opschonen($h->html) : '',
        lwt_mc_nu(),
        lwt_mc_nu(),
        $id
    ));
    if (!$gelukt) {
        return new WP_Error('status', 'Deze campagne is al gestart: herlaad de pagina om de verzending te volgen.');
    }

    $ontvangers = lwt_mc_tabel('ontvangers');
    $wpdb->delete($ontvangers, array('campagne_id' => $id));
    foreach (array_chunk($lijst, 200) as $stuk) {
        $tupels = array();
        foreach ($stuk as $r) {
            $tupels[] = $wpdb->prepare(
                '(%d, %s, ' . ($r['gebruiker_id'] ? (int) $r['gebruiker_id'] : 'NULL') . ', ' . ($r['sympathisant_id'] ? (int) $r['sympathisant_id'] : 'NULL') . ", %s, %s, %s, %s, 'WACHT')",
                $id, $r['bron'], $r['email'], (string) $r['voornaam'], (string) $r['achternaam'], lwt_mc_token()
            );
        }
        $wpdb->query("INSERT INTO $ontvangers (campagne_id, bron, gebruiker_id, sympathisant_id, email, voornaam, achternaam, token, status) VALUES " . implode(',', $tupels));
    }

    $wpdb->update($tabel, array('volgende_verzending' => lwt_mc_nu()), array('id' => $id));
    lwt_mc_cron_plannen();
    return count($lijst);
}

/** $actie: pauze, hervatten, annuleren, opnieuw (mislukte opnieuw versturen). */
function lwt_mc_status_wijzigen($id, $actie)
{
    global $wpdb;
    $c = lwt_mc_campagne($id);
    if (!$c) {
        return;
    }
    $tabel = lwt_mc_tabel('campagnes');
    $ontvangers = lwt_mc_tabel('ontvangers');
    if ($actie === 'pauze' && $c->status === 'BEZIG') {
        $wpdb->query($wpdb->prepare("UPDATE $tabel SET status = 'GEPAUZEERD' WHERE id = %d AND status = 'BEZIG'", $id));
    }
    if ($actie === 'hervatten' && $c->status === 'GEPAUZEERD') {
        $wpdb->query($wpdb->prepare("UPDATE $tabel SET status = 'BEZIG', volgende_verzending = %s WHERE id = %d AND status = 'GEPAUZEERD'", lwt_mc_nu(), $id));
    }
    if ($actie === 'annuleren' && in_array($c->status, array('BEZIG', 'GEPAUZEERD'), true)) {
        $wpdb->query($wpdb->prepare("UPDATE $ontvangers SET status = 'OVERGESLAGEN', fout = 'Campagne geannuleerd' WHERE campagne_id = %d AND status = 'WACHT'", $id));
        $wpdb->query($wpdb->prepare("UPDATE $tabel SET status = 'GEANNULEERD', beeindigd = %s, volgende_verzending = NULL WHERE id = %d", lwt_mc_nu(), $id));
    }
    if ($actie === 'opnieuw' && !in_array($c->status, array('CONCEPT', 'GEANNULEERD'), true)) {
        $n = $wpdb->query($wpdb->prepare("UPDATE $ontvangers SET status = 'WACHT', fout = NULL WHERE campagne_id = %d AND status = 'MISLUKT'", $id));
        if ($n > 0 && $c->status === 'KLAAR') {
            $wpdb->query($wpdb->prepare("UPDATE $tabel SET status = 'BEZIG', beeindigd = NULL, volgende_verzending = %s WHERE id = %d", lwt_mc_nu(), $id));
        }
    }
}

// ---------- Gespreide verzending ----------

add_filter('cron_schedules', function ($schemas) {
    $schemas['lwt_mc_minuut'] = array('interval' => 60, 'display' => 'Elke minuut (mailcampagnes)');
    return $schemas;
});

function lwt_mc_cron_plannen()
{
    if (!wp_next_scheduled('lwt_mc_tik')) {
        wp_schedule_event(time() + 30, 'lwt_mc_minuut', 'lwt_mc_tik');
    }
}

add_action('lwt_mc_tik', 'lwt_mc_tik');
add_action('init', function () {
    if (!wp_next_scheduled('lwt_mc_tik')) {
        lwt_mc_cron_plannen();
    }
});

/** Neemt het slot (true) of niet (er loopt al een ronde). */
function lwt_mc_slot_nemen()
{
    // add_option mislukt als de optie al bestaat: atomair dankzij de unieke sleutel option_name.
    if (add_option('lwt_mc_slot', (string) time(), '', 'no')) {
        return true;
    }
    $sinds = (int) get_option('lwt_mc_slot');
    if ($sinds && $sinds < time() - 300) { // slot van een afgebroken ronde
        delete_option('lwt_mc_slot');
        return add_option('lwt_mc_slot', (string) time(), '', 'no');
    }
    return false;
}

/** Eén ronde: verstuurt wat aan de beurt is, hoogstens 90 s (wp-cli), 45 s (wp-cron.php) of 20 s (pagina). */
function lwt_mc_tik()
{
    global $wpdb;
    if (!lwt_mc_slot_nemen()) {
        return;
    }
    // wp-cli: geen tijdslimiet; wp-cron.php via een URL (geplande taak van de hosting): 45 s, onder de limieten
    // van de webserver; de pagina van een campagne: 20 s.
    $duur = (defined('WP_CLI') && WP_CLI) ? 90 : (wp_doing_cron() ? 45 : 20);
    $einde = microtime(true) + $duur;
    $tabel = lwt_mc_tabel('campagnes');
    $ontvangers = lwt_mc_tabel('ontvangers');
    try {
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        // Een e-mail die al 10 minuten « bezig » is, is misschien vertrokken: als mislukt markeren, met de hand
        // opnieuw te versturen.
        $wpdb->query($wpdb->prepare(
            "UPDATE $ontvangers SET status = 'MISLUKT', fout = 'Verzending onderbroken: controleer voor je opnieuw verstuurt.' WHERE status = 'BEZIG' AND gereserveerd < %s",
            lwt_mc_nu(-600)
        ));
        $verstuurd = 0;
        while (microtime(true) < $einde && $verstuurd < 150) {
            $c = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $tabel WHERE status = 'BEZIG' AND volgende_verzending IS NOT NULL AND volgende_verzending <= %s ORDER BY volgende_verzending ASC LIMIT 1",
                lwt_mc_nu()
            ));
            if (!$c) {
                // Niets aan de beurt: wachten op de volgende e-mail als die binnen deze ronde valt.
                $eerstvolgende = $wpdb->get_var("SELECT MIN(volgende_verzending) FROM $tabel WHERE status = 'BEZIG' AND volgende_verzending IS NOT NULL");
                $wacht = $eerstvolgende ? strtotime($eerstvolgende . ' UTC') - strtotime(lwt_mc_nu() . ' UTC') : -1;
                if ($wacht < 0 || microtime(true) + $wacht > $einde) {
                    break;
                }
                sleep(max(1, $wacht));
                continue;
            }
            if (lwt_mc_volgende_versturen($c)) {
                $verstuurd++;
            }
        }
    } finally {
        delete_option('lwt_mc_slot');
    }
}

/** Verstuurt de volgende e-mail van een campagne. Geeft true als er een e-mail vertrok (of mislukte). */
function lwt_mc_volgende_versturen($c)
{
    global $wpdb;
    $tabel = lwt_mc_tabel('campagnes');
    $ontvangers = lwt_mc_tabel('ontvangers');
    $interval = (int) ceil(3600 / min(max((int) $c->per_uur, 1), LWT_MC_DEBIET_MAX));

    $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $ontvangers WHERE campagne_id = %d AND status = 'WACHT' ORDER BY id ASC LIMIT 1", $c->id));
    if (!$r) {
        $bezig = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $ontvangers WHERE campagne_id = %d AND status = 'BEZIG'", $c->id));
        $wpdb->query($bezig
            ? $wpdb->prepare("UPDATE $tabel SET volgende_verzending = %s WHERE id = %d", lwt_mc_nu(60), $c->id)
            : $wpdb->prepare("UPDATE $tabel SET status = 'KLAAR', beeindigd = %s, volgende_verzending = NULL WHERE id = %d AND status = 'BEZIG'", lwt_mc_nu(), $c->id));
        return false;
    }

    // Volgende verzending: het vorige tijdstip + interval, zodat een cron die wat te laat komt zijn achterstand
    // inhaalt (cron om de 5 minuten); maar nooit meer dan 10 minuten achterstand (na een lange stilte niet alles ineens).
    // Beide tijden in de tijdzone van de site, op dezelfde manier gelezen (WordPress werkt in UTC).
    $vorige = strtotime($c->volgende_verzending . ' UTC');
    $nu = strtotime(lwt_mc_nu() . ' UTC');
    $volgende = max($vorige + $interval, $nu - 600 + $interval);
    $wpdb->query($wpdb->prepare("UPDATE $tabel SET volgende_verzending = %s WHERE id = %d", gmdate('Y-m-d H:i:s', $volgende), $c->id));

    // Reservering: heeft een andere ronde ze al genomen, dan niet versturen.
    $gereserveerd = $wpdb->query($wpdb->prepare("UPDATE $ontvangers SET status = 'BEZIG', gereserveerd = %s WHERE id = %d AND status = 'WACHT'", lwt_mc_nu(), $r->id));
    if (!$gereserveerd) {
        return false;
    }

    // Afgemeld sinds de start?
    $afgemeld = $wpdb->get_var($wpdb->prepare('SELECT email FROM ' . lwt_mc_tabel('afmeldingen') . ' WHERE email = %s', $r->email));
    if ($afgemeld) {
        $wpdb->update($ontvangers, array('status' => 'OVERGESLAGEN', 'fout' => 'Afgemeld'), array('id' => $r->id));
        $wpdb->query($wpdb->prepare("UPDATE $tabel SET volgende_verzending = %s WHERE id = %d", lwt_mc_nu(), $c->id));
        return false;
    }

    $mail = lwt_mc_email_voor($c, $r);
    // wp_mail zet zelf de aanhalingstekens rond de naam; een komma zou het adres in tweeën splitsen.
    $naam = trim(str_replace(array('"', '\\', "\r", "\n", '<', '>', ',', ';'), '', $r->voornaam . ' ' . $r->achternaam));
    $resultaat = lwt_mc_versturen($naam ? "$naam <{$r->email}>" : $r->email, $mail, array(
        // Afmelden in één klik (RFC 8058), verwacht door Gmail en Yahoo voor bulkverzending.
        'List-Unsubscribe: <' . $mail['afmelden'] . '>',
        'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
        'X-LWT-Campagne: ' . (int) $c->id,
    ));
    if ($resultaat === true) {
        $wpdb->update($ontvangers, array('status' => 'VERZONDEN', 'verzonden' => lwt_mc_nu(), 'fout' => null), array('id' => $r->id));
    } else {
        $wpdb->update($ontvangers, array('status' => 'MISLUKT', 'fout' => mb_substr((string) $resultaat, 0, 500)), array('id' => $r->id));
    }
    return true;
}
