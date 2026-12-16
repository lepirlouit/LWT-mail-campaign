<?php
// Beheer in wp-admin: menu « Mailcampagnes ».

if (!defined('ABSPATH')) {
    exit;
}

require_once LWT_MC_PAD . 'includes/admin-campagnes.php';
require_once LWT_MC_PAD . 'includes/admin-sympathisanten.php';
require_once LWT_MC_PAD . 'includes/admin-overige.php';

add_action('admin_menu', function () {
    add_menu_page('Mailcampagnes', 'Mailcampagnes', LWT_MC_RECHT, 'lwt-mc', 'lwt_mc_pagina_campagnes', 'dashicons-email-alt', 26);
    add_submenu_page('lwt-mc', 'Campagnes', 'Campagnes', LWT_MC_RECHT, 'lwt-mc', 'lwt_mc_pagina_campagnes');
    add_submenu_page('lwt-mc', 'Sympathisanten', 'Sympathisanten', LWT_MC_RECHT, 'lwt-mc-sympathisanten', 'lwt_mc_pagina_sympathisanten');
    add_submenu_page('lwt-mc', 'Modellen', 'Modellen', LWT_MC_RECHT, 'lwt-mc-modellen', 'lwt_mc_pagina_modellen');
    add_submenu_page('lwt-mc', 'Handtekeningen', 'Handtekeningen', LWT_MC_RECHT, 'lwt-mc-handtekeningen', 'lwt_mc_pagina_handtekeningen');
    add_submenu_page('lwt-mc', 'Afmeldingen', 'Afmeldingen', LWT_MC_RECHT, 'lwt-mc-afmeldingen', 'lwt_mc_pagina_afmeldingen');
    add_submenu_page('lwt-mc', 'Instellingen', 'Instellingen', 'manage_options', 'lwt-mc-instellingen', 'lwt_mc_pagina_instellingen');
});

add_action('admin_enqueue_scripts', function ($haak) {
    if (strpos($haak, 'lwt-mc') === false) {
        return;
    }
    wp_enqueue_style('lwt-mc-admin', LWT_MC_URL . 'assets/admin.css', array(), LWT_MC_VERSIE);
    wp_enqueue_script('lwt-mc-admin', LWT_MC_URL . 'assets/admin.js', array(), LWT_MC_VERSIE, true);
    wp_localize_script('lwt-mc-admin', 'lwtMc', array(
        'ajax'  => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('lwt_mc_voortgang'),
    ));
});

// ---------- Hulpfuncties ----------

/** Controleert recht en nonce van een formulier (admin-post). */
function lwt_mc_controleer($actie, $recht = LWT_MC_RECHT)
{
    if (!current_user_can($recht)) {
        wp_die('Je hebt geen toegang tot de mailcampagnes.', 403);
    }
    check_admin_referer($actie);
}

/** Melding voor de volgende pagina. $soort: success, error, warning, info. */
function lwt_mc_melding($tekst, $soort = 'success')
{
    $sleutel = 'lwt_mc_melding_' . get_current_user_id();
    $lijst = get_transient($sleutel);
    $lijst = is_array($lijst) ? $lijst : array();
    $lijst[] = array($soort, $tekst);
    set_transient($sleutel, $lijst, 120);
}

function lwt_mc_meldingen_tonen()
{
    $sleutel = 'lwt_mc_melding_' . get_current_user_id();
    $lijst = get_transient($sleutel);
    if (!is_array($lijst)) {
        return;
    }
    delete_transient($sleutel);
    foreach ($lijst as $m) {
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($m[0]), esc_html($m[1]));
    }
}

function lwt_mc_terug($pagina, array $args = array())
{
    wp_safe_redirect(add_query_arg(array_merge(array('page' => $pagina), $args), admin_url('admin.php')));
    exit;
}

function lwt_mc_admin_url($pagina, array $args = array())
{
    return add_query_arg(array_merge(array('page' => $pagina), $args), admin_url('admin.php'));
}

/** Tekstveld uit $_POST. */
function lwt_mc_post($sleutel, $standaard = '')
{
    return isset($_POST[$sleutel]) ? trim(sanitize_text_field(wp_unslash($_POST[$sleutel]))) : $standaard;
}

/** HTML van de editor uit $_POST, opgeschoond; lege string zonder tekst en afbeelding. */
function lwt_mc_post_html($sleutel)
{
    $html = isset($_POST[$sleutel]) ? wp_unslash($_POST[$sleutel]) : '';
    $html = lwt_mc_opschonen(wpautop($html));
    return lwt_mc_is_leeg($html) ? '' : $html;
}

/** Waarschuwt voor onbekende variabelen. Geeft true als alles klopt. */
function lwt_mc_variabelen_controleren($tekst)
{
    $onbekend = lwt_mc_onbekende_variabelen($tekst);
    if ($onbekend) {
        lwt_mc_melding('Onbekende variabele: ' . implode(', ', array_map(function ($v) {
            return '{{' . $v . '}}';
        }, $onbekend)) . '. Ze wordt vervangen door niets.', 'warning');
        return false;
    }
    return true;
}

function lwt_mc_editor($inhoud, $id, $naam, $rijen = 16)
{
    wp_editor($inhoud, $id, array(
        'textarea_name' => $naam,
        'textarea_rows' => $rijen,
        'media_buttons' => true,
        'teeny'         => false,
        'tinymce'       => array(
            'toolbar1' => 'formatselect,bold,italic,underline,strikethrough,forecolor,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,hr,removeformat,undo,redo',
            'toolbar2' => '',
            'block_formats' => 'Paragraaf=p;Titel=h2;Tussentitel=h3',
        ),
    ));
}

function lwt_mc_variabelen_hulp()
{
    echo '<p class="description lwt-mc-variabelen">Variabelen (klik om te kopiëren): ';
    foreach (lwt_mc_variabelen() as $v => $label) {
        printf('<code class="lwt-mc-kopieer" title="%s">{{%s}}</code> ', esc_attr($label), esc_html($v));
    }
    echo '</p>';
}

function lwt_mc_handtekening_select($gekozen)
{
    global $wpdb;
    $lijst = $wpdb->get_results('SELECT id, naam FROM ' . lwt_mc_tabel('handtekeningen') . ' ORDER BY naam');
    echo '<select name="handtekening_id" id="handtekening_id"><option value="0">— geen handtekening —</option>';
    foreach ($lijst as $h) {
        printf('<option value="%d"%s>%s</option>', (int) $h->id, selected((int) $gekozen, (int) $h->id, false), esc_html($h->naam));
    }
    echo '</select> <a href="' . esc_url(lwt_mc_admin_url('lwt-mc-handtekeningen')) . '">Handtekeningen beheren</a>';
}

/** Voorbeeld in een iframe (de e-mail heeft zijn eigen opmaak). */
function lwt_mc_voorbeeld_iframe(array $mail)
{
    printf('<iframe class="lwt-mc-voorbeeld" sandbox="allow-popups allow-popups-to-escape-sandbox" srcdoc="%s"></iframe>', esc_attr($mail['html']));
}

function lwt_mc_datum($mysql)
{
    return $mysql ? esc_html(mysql2date('j M Y H:i', $mysql)) : '';
}

function lwt_mc_duur($minuten)
{
    $minuten = (int) ceil($minuten);
    if ($minuten < 60) {
        return $minuten . ' min';
    }
    $u = intdiv($minuten, 60);
    $m = $minuten % 60;
    return $u . ' u' . ($m ? ' ' . $m . ' min' : '');
}
