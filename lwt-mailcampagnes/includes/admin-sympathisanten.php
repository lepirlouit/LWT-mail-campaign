<?php
// Sympathisanten: lijst, toevoegen, wijzigen, verwijderen, import en export (CSV).

if (!defined('ABSPATH')) {
    exit;
}

function lwt_mc_pagina_sympathisanten()
{
    global $wpdb;
    if (!current_user_can(LWT_MC_RECHT)) {
        wp_die('Geen toegang.');
    }
    $tabel = lwt_mc_tabel('sympathisanten');
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $nieuw = isset($_GET['nieuw']);
    if ($id || $nieuw) {
        $s = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $tabel WHERE id = %d", $id)) : null;
        lwt_mc_sympathisant_formulier($s);
        return;
    }

    $zoek = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $toon = isset($_GET['toon']) && in_array($_GET['toon'], array('actief', 'inactief', 'alle'), true) ? $_GET['toon'] : 'actief';
    $waar = '1=1';
    if ($toon === 'actief') {
        $waar .= ' AND s.actief = 1';
    } elseif ($toon === 'inactief') {
        $waar .= ' AND s.actief = 0';
    }
    if ($zoek !== '') {
        $like = '%' . $wpdb->esc_like($zoek) . '%';
        $waar .= $wpdb->prepare(' AND (s.voornaam LIKE %s OR s.achternaam LIKE %s OR s.email LIKE %s OR s.notitie LIKE %s)', $like, $like, $like, $like);
    }
    $afm = lwt_mc_tabel('afmeldingen');
    $rijen = $wpdb->get_results("SELECT s.*, a.reden afgemeld, u.ID lid_id FROM $tabel s
        LEFT JOIN $afm a ON a.email = s.email
        LEFT JOIN {$wpdb->users} u ON u.user_email = s.email
        WHERE $waar ORDER BY s.achternaam, s.voornaam");
    $aantallen = $wpdb->get_row("SELECT SUM(actief = 1) actief, SUM(actief = 0) inactief, COUNT(*) alle FROM $tabel");
    $post = esc_url(admin_url('admin-post.php'));
    ?>
    <div class="wrap lwt-mc">
        <h1 class="wp-heading-inline">Sympathisanten</h1>
        <a class="page-title-action" href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-sympathisanten', array('nieuw' => 1))); ?>">Toevoegen</a>
        <hr class="wp-header-end">
        <?php lwt_mc_meldingen_tonen(); ?>
        <p class="description">Sympathisanten zijn geen leden, maar ontvangen de berichten van de club als je de groep « Sympathisanten » kiest bij een campagne. Alleen de actieve sympathisanten krijgen e-mails.</p>

        <ul class="subsubsub">
            <?php foreach (array('actief' => 'Actief', 'inactief' => 'Inactief', 'alle' => 'Alle') as $k => $label) : ?>
                <li><?php echo $k !== 'actief' ? '| ' : ''; ?><a class="<?php echo $toon === $k ? 'current' : ''; ?>" href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-sympathisanten', array('toon' => $k))); ?>"><?php echo esc_html($label); ?> <span class="count">(<?php echo (int) ($aantallen ? $aantallen->$k : 0); ?>)</span></a></li>
            <?php endforeach; ?>
        </ul>
        <form method="get" class="search-box">
            <input type="hidden" name="page" value="lwt-mc-sympathisanten"><input type="hidden" name="toon" value="<?php echo esc_attr($toon); ?>">
            <input type="search" name="s" value="<?php echo esc_attr($zoek); ?>" placeholder="Naam, adres of notitie"> <button class="button">Zoeken</button>
        </form>

        <table class="widefat striped">
            <thead><tr><th>Naam</th><th>E-mail</th><th>Telefoon</th><th>Notitie</th><th>Status</th><th>Toegevoegd</th></tr></thead>
            <tbody>
            <?php if (!$rijen) : ?><tr><td colspan="6">Geen sympathisanten.</td></tr><?php endif; ?>
            <?php foreach ($rijen as $s) : ?>
                <tr>
                    <td><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-sympathisanten', array('id' => $s->id))); ?>"><strong><?php echo esc_html(trim($s->achternaam . ' ' . $s->voornaam)); ?></strong></a></td>
                    <td><?php echo esc_html($s->email); ?></td>
                    <td><?php echo esc_html($s->telefoon); ?></td>
                    <td><?php echo esc_html(wp_trim_words((string) $s->notitie, 12)); ?></td>
                    <td>
                        <?php echo $s->actief ? lwt_mc_badge('ok', array('ok' => array('actief', 'ok'))) : lwt_mc_badge('x', array('x' => array('inactief', 'wacht'))); ?>
                        <?php if ($s->afgemeld) : ?><?php echo lwt_mc_badge($s->afgemeld, array('afgemeld' => array('afgemeld', 'nee'), 'ongeldig' => array('ongeldig adres', 'wacht'))); ?><?php endif; ?>
                        <?php if ($s->lid_id) : ?><a href="<?php echo esc_url(get_edit_user_link($s->lid_id)); ?>" title="Dit adres hoort ook bij een gebruiker van de site"><?php echo lwt_mc_badge('x', array('x' => array('ook gebruiker', 'wacht'))); ?></a><?php endif; ?>
                    </td>
                    <td><?php echo lwt_mc_datum($s->aangemaakt); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="lwt-mc-raster lwt-mc-raster--gelijk">
            <div class="postbox"><div class="inside">
                <h2>Importeren (CSV)</h2>
                <p class="description">Eén sympathisant per regel: <code>voornaam;achternaam;email;telefoon;notitie</code> (telefoon en notitie mogen ontbreken; komma's of puntkomma's; een kopregel wordt overgeslagen). Een bestaand adres wordt bijgewerkt en opnieuw actief gezet.</p>
                <form method="post" action="<?php echo $post; ?>" enctype="multipart/form-data">
                    <?php wp_nonce_field('lwt_mc_sympathisanten_import'); ?>
                    <input type="hidden" name="action" value="lwt_mc_sympathisanten_import">
                    <p><input type="file" name="bestand" accept=".csv,text/csv,text/plain"></p>
                    <p>of plakken:<br><textarea name="tekst" rows="5" class="large-text" placeholder="Jan;Peeters;jan.peeters@voorbeeld.be"></textarea></p>
                    <p><button class="button button-primary">Importeren</button></p>
                </form>
            </div></div>
            <div class="postbox"><div class="inside">
                <h2>Exporteren</h2>
                <p>Alle sympathisanten (actief en inactief) als CSV-bestand, te openen in Excel.</p>
                <form method="post" action="<?php echo $post; ?>">
                    <?php wp_nonce_field('lwt_mc_sympathisanten_export'); ?>
                    <input type="hidden" name="action" value="lwt_mc_sympathisanten_export">
                    <button class="button">CSV downloaden</button>
                </form>
            </div></div>
        </div>
    </div>
    <?php
}

function lwt_mc_sympathisant_formulier($s)
{
    global $wpdb;
    $post = esc_url(admin_url('admin-post.php'));
    $afgemeld = $s ? $wpdb->get_row($wpdb->prepare('SELECT aangemaakt, reden FROM ' . lwt_mc_tabel('afmeldingen') . ' WHERE email = %s', $s->email)) : null;
    ?>
    <div class="wrap lwt-mc">
        <p><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-sympathisanten')); ?>">← Alle sympathisanten</a></p>
        <h1><?php echo $s ? esc_html(trim($s->voornaam . ' ' . $s->achternaam)) : 'Sympathisant toevoegen'; ?></h1>
        <?php lwt_mc_meldingen_tonen(); ?>
        <?php if ($afgemeld) : ?>
            <div class="notice notice-warning inline"><p><?php echo $afgemeld->reden === 'ongeldig' ? 'Dit adres is ongeldig sinds ' . lwt_mc_datum($afgemeld->aangemaakt) . ' (de e-mails kwamen terug)' : 'Dit adres heeft zich afgemeld op ' . lwt_mc_datum($afgemeld->aangemaakt); ?>: het krijgt geen campagnes meer. Zie <a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-afmeldingen')); ?>">Afmeldingen</a>.</p></div>
        <?php endif; ?>
        <form method="post" action="<?php echo $post; ?>">
            <?php wp_nonce_field('lwt_mc_sympathisant'); ?>
            <input type="hidden" name="action" value="lwt_mc_sympathisant">
            <input type="hidden" name="id" value="<?php echo $s ? (int) $s->id : 0; ?>">
            <table class="form-table" role="presentation">
                <tr><th><label for="voornaam">Voornaam</label></th><td><input type="text" id="voornaam" name="voornaam" class="regular-text" value="<?php echo esc_attr($s ? $s->voornaam : ''); ?>"></td></tr>
                <tr><th><label for="achternaam">Achternaam</label></th><td><input type="text" id="achternaam" name="achternaam" class="regular-text" value="<?php echo esc_attr($s ? $s->achternaam : ''); ?>"></td></tr>
                <tr><th><label for="email">E-mail</label></th><td><input type="email" id="email" name="email" class="regular-text" required value="<?php echo esc_attr($s ? $s->email : ''); ?>"></td></tr>
                <tr><th><label for="telefoon">Telefoon</label></th><td><input type="text" id="telefoon" name="telefoon" class="regular-text" value="<?php echo esc_attr($s ? $s->telefoon : ''); ?>"></td></tr>
                <tr><th><label for="notitie">Notitie</label></th><td><textarea id="notitie" name="notitie" rows="3" class="large-text"><?php echo esc_textarea($s ? (string) $s->notitie : ''); ?></textarea></td></tr>
                <tr><th>Status</th><td><label><input type="checkbox" name="actief" value="1" <?php checked(!$s || $s->actief); ?>> Actief (ontvangt de campagnes voor sympathisanten)</label></td></tr>
            </table>
            <p><button class="button button-primary">Opslaan</button></p>
        </form>
        <?php if ($s) : ?>
            <form method="post" action="<?php echo $post; ?>" class="lwt-mc-gevaar">
                <?php wp_nonce_field('lwt_mc_sympathisant_verwijderen_' . $s->id); ?>
                <input type="hidden" name="action" value="lwt_mc_sympathisant_verwijderen">
                <input type="hidden" name="id" value="<?php echo (int) $s->id; ?>">
                <button class="button-link button-link-delete" data-bevestig="Deze sympathisant verwijderen?">Verwijderen</button>
                <span class="description">Liever inactief zetten als je de gegevens wil bewaren.</span>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

add_action('admin_post_lwt_mc_sympathisant', function () {
    global $wpdb;
    lwt_mc_controleer('lwt_mc_sympathisant');
    $tabel = lwt_mc_tabel('sympathisanten');
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $email = strtolower(sanitize_email(wp_unslash(isset($_POST['email']) ? $_POST['email'] : '')));
    if (!is_email($email)) {
        lwt_mc_melding('Ongeldig e-mailadres.', 'error');
        lwt_mc_terug('lwt-mc-sympathisanten', $id ? array('id' => $id) : array('nieuw' => 1));
    }
    $bestaand = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $tabel WHERE email = %s", $email));
    if ($bestaand && $bestaand !== $id) {
        lwt_mc_melding('Dit adres staat al in de lijst.', 'error');
        lwt_mc_terug('lwt-mc-sympathisanten', array('id' => $bestaand));
    }
    $data = array(
        'voornaam'   => lwt_mc_post('voornaam'),
        'achternaam' => lwt_mc_post('achternaam'),
        'email'      => $email,
        'telefoon'   => lwt_mc_post('telefoon'),
        'notitie'    => isset($_POST['notitie']) ? sanitize_textarea_field(wp_unslash($_POST['notitie'])) : '',
        'actief'     => empty($_POST['actief']) ? 0 : 1,
        'gewijzigd'  => lwt_mc_nu(),
    );
    if ($id) {
        $wpdb->update($tabel, $data, array('id' => $id));
    } else {
        $data['aangemaakt'] = lwt_mc_nu();
        $wpdb->insert($tabel, $data);
        $id = $wpdb->insert_id;
    }
    lwt_mc_melding('Sympathisant opgeslagen.');
    lwt_mc_terug('lwt-mc-sympathisanten');
});

add_action('admin_post_lwt_mc_sympathisant_verwijderen', function () {
    global $wpdb;
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    lwt_mc_controleer('lwt_mc_sympathisant_verwijderen_' . $id);
    $wpdb->delete(lwt_mc_tabel('sympathisanten'), array('id' => $id));
    lwt_mc_melding('Sympathisant verwijderd.');
    lwt_mc_terug('lwt-mc-sympathisanten');
});

/** Leest CSV-tekst: lijst van [voornaam, achternaam, email, telefoon, notitie]. */
function lwt_mc_csv_lezen($tekst)
{
    $tekst = preg_replace('/^\xEF\xBB\xBF/', '', (string) $tekst); // BOM van Excel
    if (!mb_check_encoding($tekst, 'UTF-8')) {
        $tekst = mb_convert_encoding($tekst, 'UTF-8', 'Windows-1252');
    }
    $regels = preg_split('/\r\n|\r|\n/', $tekst);
    $eerste = '';
    foreach ($regels as $r) {
        if (trim($r) !== '') {
            $eerste = $r;
            break;
        }
    }
    $scheiding = substr_count($eerste, ';') >= substr_count($eerste, ',') ? ';' : ',';
    $uit = array();
    foreach ($regels as $regel) {
        if (trim($regel) === '') {
            continue;
        }
        $v = array_map('trim', str_getcsv($regel, $scheiding));
        $uit[] = array_pad($v, 5, '');
    }
    return $uit;
}

add_action('admin_post_lwt_mc_sympathisanten_import', function () {
    global $wpdb;
    lwt_mc_controleer('lwt_mc_sympathisanten_import');
    $tekst = isset($_POST['tekst']) ? wp_unslash($_POST['tekst']) : '';
    if (!empty($_FILES['bestand']['tmp_name']) && is_uploaded_file($_FILES['bestand']['tmp_name'])) {
        $tekst .= "\n" . file_get_contents($_FILES['bestand']['tmp_name']);
    }
    $tabel = lwt_mc_tabel('sympathisanten');
    $nieuw = $bijgewerkt = 0;
    $fouten = array();
    foreach (lwt_mc_csv_lezen($tekst) as $i => $v) {
        // Het adres mag in eender welke kolom staan (bv. « Naam;E-mail »): zoek het.
        $kolom = null;
        foreach ($v as $k => $waarde) {
            if (is_email($waarde)) {
                $kolom = $k;
                break;
            }
        }
        if ($kolom === null) {
            if ($i > 0) {
                $fouten[] = 'regel ' . ($i + 1);
            }
            continue; // kopregel of ongeldige regel
        }
        $email = strtolower(sanitize_email($v[$kolom]));
        $velden = $kolom === 2
            ? array('voornaam' => $v[0], 'achternaam' => $v[1], 'telefoon' => $v[3], 'notitie' => $v[4])
            : array('voornaam' => $kolom > 0 ? $v[0] : '', 'achternaam' => $kolom > 1 ? $v[1] : '', 'telefoon' => '', 'notitie' => '');
        $velden = array_map('sanitize_text_field', $velden);
        $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $tabel WHERE email = %s", $email));
        if ($id) {
            // Lege velden overschrijven niets.
            $data = array_filter($velden, 'strlen');
            $data['actief'] = 1;
            $data['gewijzigd'] = lwt_mc_nu();
            $wpdb->update($tabel, $data, array('id' => $id));
            $bijgewerkt++;
        } else {
            $wpdb->insert($tabel, array_merge($velden, array('email' => $email, 'actief' => 1, 'aangemaakt' => lwt_mc_nu(), 'gewijzigd' => lwt_mc_nu())));
            $nieuw++;
        }
    }
    lwt_mc_melding(sprintf('Import: %d toegevoegd, %d bijgewerkt.', $nieuw, $bijgewerkt));
    if ($fouten) {
        lwt_mc_melding('Geen geldig adres gevonden op ' . implode(', ', array_slice($fouten, 0, 20)) . (count($fouten) > 20 ? '…' : '') . '.', 'warning');
    }
    lwt_mc_terug('lwt-mc-sympathisanten');
});

add_action('admin_post_lwt_mc_sympathisanten_export', function () {
    global $wpdb;
    lwt_mc_controleer('lwt_mc_sympathisanten_export');
    $rijen = $wpdb->get_results('SELECT s.*, a.reden afgemeld FROM ' . lwt_mc_tabel('sympathisanten') . ' s LEFT JOIN ' . lwt_mc_tabel('afmeldingen') . ' a ON a.email = s.email ORDER BY s.achternaam, s.voornaam');
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sympathisanten-' . wp_date('Y-m-d') . '.csv"');
    $uit = fopen('php://output', 'w');
    fwrite($uit, "\xEF\xBB\xBF"); // BOM: Excel leest dan UTF-8
    fputcsv($uit, array('voornaam', 'achternaam', 'email', 'telefoon', 'notitie', 'actief', 'afgemeld', 'toegevoegd'), ';');
    // Formules onschadelijk maken (een cel die met = + - @ begint, voert Excel anders uit).
    $cel = function ($w) {
        $w = (string) $w;
        return preg_match('/^[=+\-@\t\r]/', $w) ? "'" . $w : $w;
    };
    foreach ($rijen as $s) {
        fputcsv($uit, array_map($cel, array($s->voornaam, $s->achternaam, $s->email, $s->telefoon, $s->notitie, $s->actief ? 'ja' : 'nee', $s->afgemeld === 'ongeldig' ? 'ongeldig adres' : ($s->afgemeld ? 'ja' : 'nee'), $s->aangemaakt)), ';');
    }
    fclose($uit);
    exit;
});
