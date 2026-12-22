<?php
// Modellen, handtekeningen, afmeldingen en instellingen.

if (!defined('ABSPATH')) {
    exit;
}

// ---------- Modellen ----------

function lwt_mc_pagina_modellen()
{
    global $wpdb;
    if (!current_user_can(LWT_MC_RECHT)) {
        wp_die('Geen toegang.');
    }
    $tabel = lwt_mc_tabel('modellen');
    $post = esc_url(admin_url('admin-post.php'));
    if (isset($_GET['id']) || isset($_GET['nieuw'])) {
        $m = !empty($_GET['id']) ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $tabel WHERE id = %d", (int) $_GET['id'])) : null;
        ?>
        <div class="wrap lwt-mc">
            <p><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-modellen')); ?>">← Alle modellen</a></p>
            <h1><?php echo $m ? esc_html($m->naam) : 'Nieuw model'; ?></h1>
            <?php lwt_mc_meldingen_tonen(); ?>
            <form method="post" action="<?php echo $post; ?>">
                <?php wp_nonce_field('lwt_mc_model'); ?>
                <input type="hidden" name="action" value="lwt_mc_model">
                <input type="hidden" name="id" value="<?php echo $m ? (int) $m->id : 0; ?>">
                <table class="form-table" role="presentation">
                    <tr><th><label for="naam">Naam van het model</label></th><td><input type="text" id="naam" name="naam" class="regular-text" required value="<?php echo esc_attr($m ? $m->naam : ''); ?>"></td></tr>
                    <tr><th><label for="onderwerp">Onderwerp</label></th><td><input type="text" id="onderwerp" name="onderwerp" class="large-text" maxlength="200" value="<?php echo esc_attr($m ? $m->onderwerp : ''); ?>"></td></tr>
                </table>
                <?php lwt_mc_editor($m ? $m->inhoud : '', 'lwtmcmodel', 'inhoud'); ?>
                <?php lwt_mc_variabelen_hulp(); ?>
                <table class="form-table" role="presentation">
                    <tr><th><label for="handtekening_id">Handtekening</label></th><td><?php lwt_mc_handtekening_select($m ? $m->handtekening_id : 0); ?></td></tr>
                </table>
                <p><button class="button button-primary">Opslaan</button></p>
            </form>
            <?php if ($m) : ?>
                <form method="post" action="<?php echo $post; ?>" class="lwt-mc-gevaar">
                    <?php wp_nonce_field('lwt_mc_model_verwijderen_' . $m->id); ?>
                    <input type="hidden" name="action" value="lwt_mc_model_verwijderen">
                    <input type="hidden" name="id" value="<?php echo (int) $m->id; ?>">
                    <button class="button-link button-link-delete" data-bevestig="Dit model verwijderen? De campagnes die ermee gemaakt zijn, blijven bestaan.">Model verwijderen</button>
                </form>
            <?php endif; ?>
        </div>
        <?php
        return;
    }
    $rijen = $wpdb->get_results("SELECT * FROM $tabel ORDER BY naam");
    ?>
    <div class="wrap lwt-mc">
        <h1 class="wp-heading-inline">Modellen</h1>
        <a class="page-title-action" href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-modellen', array('nieuw' => 1))); ?>">Nieuw model</a>
        <hr class="wp-header-end">
        <?php lwt_mc_meldingen_tonen(); ?>
        <p class="description">Een model is een herbruikbare e-mail (onderwerp, tekst, handtekening). Kies het bij het aanmaken van een campagne.</p>
        <table class="widefat striped">
            <thead><tr><th>Naam</th><th>Onderwerp</th><th>Gewijzigd</th></tr></thead>
            <tbody>
            <?php if (!$rijen) : ?><tr><td colspan="3">Nog geen modellen.</td></tr><?php endif; ?>
            <?php foreach ($rijen as $m) : ?>
                <tr><td><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-modellen', array('id' => $m->id))); ?>"><strong><?php echo esc_html($m->naam); ?></strong></a></td><td><?php echo esc_html($m->onderwerp); ?></td><td><?php echo lwt_mc_datum($m->gewijzigd); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

add_action('admin_post_lwt_mc_model', function () {
    global $wpdb;
    lwt_mc_controleer('lwt_mc_model');
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $data = array(
        'naam'            => lwt_mc_post('naam', 'Model'),
        'onderwerp'       => lwt_mc_post('onderwerp'),
        'inhoud'          => lwt_mc_post_html('inhoud'),
        'handtekening_id' => !empty($_POST['handtekening_id']) ? (int) $_POST['handtekening_id'] : null,
        'gewijzigd'       => lwt_mc_nu(),
    );
    lwt_mc_variabelen_controleren($data['onderwerp'] . ' ' . $data['inhoud']);
    if ($id) {
        $wpdb->update(lwt_mc_tabel('modellen'), $data, array('id' => $id));
    } else {
        $data['aangemaakt'] = lwt_mc_nu();
        $data['aangemaakt_door'] = get_current_user_id();
        $wpdb->insert(lwt_mc_tabel('modellen'), $data);
        $id = $wpdb->insert_id;
    }
    lwt_mc_melding('Model opgeslagen.');
    lwt_mc_terug('lwt-mc-modellen', array('id' => $id));
});

add_action('admin_post_lwt_mc_model_verwijderen', function () {
    global $wpdb;
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    lwt_mc_controleer('lwt_mc_model_verwijderen_' . $id);
    $wpdb->delete(lwt_mc_tabel('modellen'), array('id' => $id));
    lwt_mc_melding('Model verwijderd.');
    lwt_mc_terug('lwt-mc-modellen');
});

// ---------- Handtekeningen ----------

function lwt_mc_pagina_handtekeningen()
{
    global $wpdb;
    if (!current_user_can(LWT_MC_RECHT)) {
        wp_die('Geen toegang.');
    }
    $tabel = lwt_mc_tabel('handtekeningen');
    $post = esc_url(admin_url('admin-post.php'));
    if (isset($_GET['id']) || isset($_GET['nieuw'])) {
        $h = !empty($_GET['id']) ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $tabel WHERE id = %d", (int) $_GET['id'])) : null;
        ?>
        <div class="wrap lwt-mc">
            <p><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-handtekeningen')); ?>">← Alle handtekeningen</a></p>
            <h1><?php echo $h ? esc_html($h->naam) : 'Nieuwe handtekening'; ?></h1>
            <?php lwt_mc_meldingen_tonen(); ?>
            <form method="post" action="<?php echo $post; ?>">
                <?php wp_nonce_field('lwt_mc_handtekening'); ?>
                <input type="hidden" name="action" value="lwt_mc_handtekening">
                <input type="hidden" name="id" value="<?php echo $h ? (int) $h->id : 0; ?>">
                <table class="form-table" role="presentation">
                    <tr><th><label for="naam">Naam</label></th><td><input type="text" id="naam" name="naam" class="regular-text" required value="<?php echo esc_attr($h ? $h->naam : ''); ?>" placeholder="bv. Het bestuur"></td></tr>
                </table>
                <?php lwt_mc_editor($h ? $h->html : '', 'lwtmchandtekening', 'html', 8); ?>
                <p class="description">Verschijnt onder de tekst, in een grijs kader. Een logo kan via « Media toevoegen ». Bij de start van een campagne wordt de handtekening vastgelegd: ze later wijzigen verandert verzonden of lopende campagnes niet.</p>
                <p><button class="button button-primary">Opslaan</button></p>
            </form>
            <?php if ($h) : ?>
                <form method="post" action="<?php echo $post; ?>" class="lwt-mc-gevaar">
                    <?php wp_nonce_field('lwt_mc_handtekening_verwijderen_' . $h->id); ?>
                    <input type="hidden" name="action" value="lwt_mc_handtekening_verwijderen">
                    <input type="hidden" name="id" value="<?php echo (int) $h->id; ?>">
                    <button class="button-link button-link-delete" data-bevestig="Deze handtekening verwijderen?">Handtekening verwijderen</button>
                </form>
            <?php endif; ?>
        </div>
        <?php
        return;
    }
    $rijen = $wpdb->get_results("SELECT * FROM $tabel ORDER BY naam");
    ?>
    <div class="wrap lwt-mc">
        <h1 class="wp-heading-inline">Handtekeningen</h1>
        <a class="page-title-action" href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-handtekeningen', array('nieuw' => 1))); ?>">Nieuwe handtekening</a>
        <hr class="wp-header-end">
        <?php lwt_mc_meldingen_tonen(); ?>
        <table class="widefat striped">
            <thead><tr><th>Naam</th><th>Voorbeeld</th><th>Gewijzigd</th></tr></thead>
            <tbody>
            <?php if (!$rijen) : ?><tr><td colspan="3">Nog geen handtekeningen.</td></tr><?php endif; ?>
            <?php foreach ($rijen as $h) : ?>
                <tr><td><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-handtekeningen', array('id' => $h->id))); ?>"><strong><?php echo esc_html($h->naam); ?></strong></a></td><td><?php echo esc_html(wp_trim_words(wp_strip_all_tags($h->html), 15)); ?></td><td><?php echo lwt_mc_datum($h->gewijzigd); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

add_action('admin_post_lwt_mc_handtekening', function () {
    global $wpdb;
    lwt_mc_controleer('lwt_mc_handtekening');
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $data = array('naam' => lwt_mc_post('naam', 'Handtekening'), 'html' => lwt_mc_post_html('html'), 'gewijzigd' => lwt_mc_nu());
    lwt_mc_variabelen_controleren($data['html']);
    if ($id) {
        $wpdb->update(lwt_mc_tabel('handtekeningen'), $data, array('id' => $id));
    } else {
        $wpdb->insert(lwt_mc_tabel('handtekeningen'), $data);
        $id = $wpdb->insert_id;
    }
    lwt_mc_melding('Handtekening opgeslagen.');
    lwt_mc_terug('lwt-mc-handtekeningen', array('id' => $id));
});

add_action('admin_post_lwt_mc_handtekening_verwijderen', function () {
    global $wpdb;
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    lwt_mc_controleer('lwt_mc_handtekening_verwijderen_' . $id);
    $wpdb->delete(lwt_mc_tabel('handtekeningen'), array('id' => $id));
    // Concepten en modellen die ze gebruikten: zonder handtekening.
    $wpdb->update(lwt_mc_tabel('campagnes'), array('handtekening_id' => null), array('handtekening_id' => $id, 'status' => 'CONCEPT'));
    $wpdb->update(lwt_mc_tabel('modellen'), array('handtekening_id' => null), array('handtekening_id' => $id));
    lwt_mc_melding('Handtekening verwijderd.');
    lwt_mc_terug('lwt-mc-handtekeningen');
});

// ---------- Afmeldingen ----------

function lwt_mc_pagina_afmeldingen()
{
    global $wpdb;
    if (!current_user_can(LWT_MC_RECHT)) {
        wp_die('Geen toegang.');
    }
    $redenen = lwt_mc_afmeldredenen();
    $toon = isset($_GET['toon']) && isset($redenen[$_GET['toon']]) ? $_GET['toon'] : 'alle';
    $tabel = lwt_mc_tabel('afmeldingen');
    $waar = $toon === 'alle' ? '' : $wpdb->prepare(' WHERE a.reden = %s', $toon);
    $rijen = $wpdb->get_results("SELECT a.*, c.naam campagne FROM $tabel a LEFT JOIN " . lwt_mc_tabel('campagnes') . " c ON c.id = a.campagne_id$waar ORDER BY a.aangemaakt DESC");
    $aantallen = array('alle' => 0) + array_fill_keys(array_keys($redenen), 0);
    foreach ($wpdb->get_results("SELECT reden, COUNT(*) n FROM $tabel GROUP BY reden") as $a) {
        $aantallen[$a->reden] = (int) $a->n;
        $aantallen['alle'] += (int) $a->n;
    }
    $badges = array('afgemeld' => array('afgemeld', 'nee'), 'ongeldig' => array('ongeldig adres', 'wacht'));
    $post = esc_url(admin_url('admin-post.php'));
    ?>
    <div class="wrap lwt-mc">
        <h1>Afmeldingen</h1>
        <?php lwt_mc_meldingen_tonen(); ?>
        <p class="description">Deze adressen ontvangen geen campagnes meer (leden én sympathisanten).
            <strong>Afgemeld</strong>: de persoon heeft zich afgemeld via de link onderaan een e-mail, of werd hier met de hand afgemeld.
            <strong>Ongeldig adres</strong>: het adres bestaat niet (meer), de e-mails komen terug.</p>
        <form method="post" action="<?php echo $post; ?>" class="lwt-mc-nieuw">
            <?php wp_nonce_field('lwt_mc_afmelding'); ?>
            <input type="hidden" name="action" value="lwt_mc_afmelding">
            <input type="email" name="email" class="regular-text" placeholder="adres@voorbeeld.be" required>
            <select name="reden">
                <?php foreach ($redenen as $k => $label) : ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?>
            </select>
            <button class="button">Toevoegen</button>
        </form>
        <ul class="subsubsub">
            <?php $eerste = true; foreach (array('alle' => 'Alle') + $redenen as $k => $label) : ?>
                <li><?php echo $eerste ? '' : '| '; $eerste = false; ?><a class="<?php echo $toon === $k ? 'current' : ''; ?>" href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc-afmeldingen', array('toon' => $k))); ?>"><?php echo esc_html($label); ?> <span class="count">(<?php echo (int) $aantallen[$k]; ?>)</span></a></li>
            <?php endforeach; ?>
        </ul>
        <table class="widefat striped">
            <thead><tr><th>Adres</th><th>Reden</th><th>Sinds</th><th>Via campagne</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rijen) : ?><tr><td colspan="5">Geen adressen.</td></tr><?php endif; ?>
            <?php foreach ($rijen as $a) : $ongeldig = $a->reden === 'ongeldig'; ?>
                <tr>
                    <td><?php echo esc_html($a->email); ?></td>
                    <td><?php echo lwt_mc_badge($a->reden, $badges); ?></td>
                    <td><?php echo lwt_mc_datum($a->aangemaakt); ?></td>
                    <td><?php echo $a->campagne_id ? '<a href="' . esc_url(lwt_mc_admin_url('lwt-mc', array('id' => $a->campagne_id))) . '">' . esc_html($a->campagne ? $a->campagne : '#' . $a->campagne_id) . '</a>' : 'met de hand'; ?></td>
                    <td>
                        <form method="post" action="<?php echo $post; ?>" class="lwt-mc-inline">
                            <?php wp_nonce_field('lwt_mc_herinschrijven'); ?>
                            <input type="hidden" name="action" value="lwt_mc_herinschrijven">
                            <input type="hidden" name="email" value="<?php echo esc_attr($a->email); ?>">
                            <button class="button-link" data-bevestig="<?php echo esc_attr($ongeldig ? 'Weer e-mails sturen naar ' . $a->email . '? Alleen als het adres opnieuw werkt.' : 'Weer e-mails sturen naar ' . $a->email . '? Doe dit alleen op vraag van de persoon zelf.'); ?>"><?php echo $ongeldig ? 'Adres werkt weer' : 'Opnieuw inschrijven'; ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

add_action('admin_post_lwt_mc_afmelding', function () {
    lwt_mc_controleer('lwt_mc_afmelding');
    $email = strtolower(sanitize_email(wp_unslash(isset($_POST['email']) ? $_POST['email'] : '')));
    $reden = lwt_mc_post('reden', 'afgemeld');
    if (is_email($email)) {
        lwt_mc_afmelden($email, null, $reden);
        lwt_mc_melding($email . ($reden === 'ongeldig' ? ' staat nu als ongeldig adres op de lijst.' : ' is afgemeld.'));
    } else {
        lwt_mc_melding('Ongeldig e-mailadres.', 'error');
    }
    lwt_mc_terug('lwt-mc-afmeldingen');
});

add_action('admin_post_lwt_mc_herinschrijven', function () {
    global $wpdb;
    lwt_mc_controleer('lwt_mc_herinschrijven');
    $email = strtolower(sanitize_email(wp_unslash(isset($_POST['email']) ? $_POST['email'] : '')));
    $wpdb->delete(lwt_mc_tabel('afmeldingen'), array('email' => $email));
    lwt_mc_melding($email . ' ontvangt opnieuw de campagnes.');
    lwt_mc_terug('lwt-mc-afmeldingen');
});

// ---------- Instellingen ----------

function lwt_mc_pagina_instellingen()
{
    if (!current_user_can('manage_options')) {
        wp_die('Geen toegang.');
    }
    $i = function ($k) {
        return lwt_mc_instelling($k);
    };
    $rollen = wp_roles()->get_names();
    $kolommen = lwt_mc_ledenlijst_kolommen();
    $aantal_leden = count(lwt_mc_ontvangers('leden'));
    $aantal_vorig = lwt_mc_leden_uit_ledenlijst() ? count(lwt_mc_ontvangers('leden_vorig')) : 0;
    $aantal_oud = lwt_mc_leden_uit_ledenlijst() ? count(lwt_mc_ontvangers('oud_leden')) : 0;
    $volgende = wp_next_scheduled('lwt_mc_tik');
    ?>
    <div class="wrap lwt-mc">
        <h1>Instellingen mailcampagnes</h1>
        <?php lwt_mc_meldingen_tonen(); ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('lwt_mc_instellingen'); ?>
            <input type="hidden" name="action" value="lwt_mc_instellingen">

            <h2>Leden</h2>
            <table class="form-table" role="presentation">
                <tr><th>Wie is lid?</th><td>
                    <label><input type="radio" name="leden_modus" value="rollen" <?php checked($i('leden_modus'), 'rollen'); ?>> De gebruikers met een van deze rollen:</label>
                    <div class="lwt-mc-rollen">
                        <?php foreach ($rollen as $slug => $naam) : ?>
                            <label class="lwt-mc-vinkje"><input type="checkbox" name="leden_rollen[]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, (array) $i('leden_rollen'), true)); ?>> <?php echo esc_html(translate_user_role($naam)); ?> <code><?php echo esc_html($slug); ?></code></label>
                        <?php endforeach; ?>
                    </div>
                    <label><input type="radio" name="leden_modus" value="ledenlijst" <?php checked($i('leden_modus'), 'ledenlijst'); ?> <?php disabled(!$kolommen); ?>> De tabel <code>ledenlijst</code> (bij elke campagne kies je « Leden dit jaar », « Leden vorig jaar » en/of « Oud-leden »: lid noch dit jaar noch vorig jaar)</label>
                    <div class="lwt-mc-rollen">
                    Leden dit jaar: kolom <select name="ledenlijst_kolom">
                        <?php foreach ($kolommen as $k) : ?>
                            <option value="<?php echo esc_attr($k); ?>" <?php selected($i('ledenlijst_kolom'), $k); ?>><?php echo esc_html($k); ?></option>
                        <?php endforeach; ?>
                    </select><br>
                    Leden vorig jaar: kolom <select name="ledenlijst_kolom_vorig">
                        <?php foreach ($kolommen as $k) : ?>
                            <option value="<?php echo esc_attr($k); ?>" <?php selected($i('ledenlijst_kolom_vorig'), $k); ?>><?php echo esc_html($k); ?></option>
                        <?php endforeach; ?>
                    </select><br>
                    Waarde voor « lid »: <input type="text" name="ledenlijst_waarde" value="<?php echo esc_attr($i('ledenlijst_waarde')); ?>" size="8">
                    </div>
                    <p class="description">Naam en e-mail komen uit <code>ledenlijst</code> (een lid heeft geen account op de site nodig). Hoofdletters tellen niet: « ja » = « Ja ».
                    <?php if (!$kolommen) : ?><br><strong>Tabel <code>ledenlijst</code> niet gevonden.</strong><?php endif; ?></p>
                    <p><label><input type="checkbox" name="um_goedgekeurd" value="1" <?php checked((int) $i('um_goedgekeurd'), 1); ?>> Bij rollen: gebruikers overslaan die Ultimate Member niet goedgekeurd heeft (in afwachting, afgewezen, gedeactiveerd)</label></p>
                    <p class="description">Met de huidige instellingen: <strong><?php echo (int) $aantal_leden; ?></strong> adressen van leden dit jaar, <strong><?php echo (int) $aantal_vorig; ?></strong> van leden vorig jaar, <strong><?php echo (int) $aantal_oud; ?></strong> van oud-leden (zonder afgemelde adressen).</p>
                    <p class="description">Let op: « Oud-leden » zijn alle vroegere leden in <code>ledenlijst</code> met een e-mailadres, ook wie nooit voor de nieuwsbrief gekozen heeft.</p>
                </td></tr>
            </table>

            <h2>Afzender</h2>
            <table class="form-table" role="presentation">
                <tr><th><label for="afzender_naam">Naam van de afzender</label></th><td><input type="text" id="afzender_naam" name="afzender_naam" class="regular-text" value="<?php echo esc_attr($i('afzender_naam')); ?>"></td></tr>
                <tr><th><label for="afzender_email">Adres van de afzender</label></th><td><input type="email" id="afzender_email" name="afzender_email" class="regular-text" value="<?php echo esc_attr($i('afzender_email')); ?>">
                    <p class="description">Leeg: het adres van WP Mail SMTP / WordPress. WP Mail SMTP kan het afzenderadres afdwingen. Gebruik een adres van het domein van de site (SPF, DKIM), anders belanden de e-mails in de spam.</p></td></tr>
                <tr><th><label for="antwoord_email">Antwoorden naar</label></th><td><input type="email" id="antwoord_email" name="antwoord_email" class="regular-text" value="<?php echo esc_attr($i('antwoord_email')); ?>">
                    <p class="description">Optioneel (Reply-To). Ook getoond op de afmeldpagina.</p></td></tr>
            </table>

            <h2>Opmaak</h2>
            <table class="form-table" role="presentation">
                <tr><th><label for="kop">Titel bovenaan de e-mail</label></th><td><input type="text" id="kop" name="kop" class="regular-text" value="<?php echo esc_attr($i('kop')); ?>"></td></tr>
                <tr><th><label for="logo">Logo bovenaan</label></th><td><input type="url" id="logo" name="logo" class="large-text" value="<?php echo esc_attr(lwt_mc_logo()); ?>">
                    <p class="description">Adres van een afbeelding (bv. uit de mediabibliotheek), ongeveer 500 × 130 px. Leeg: de titel hieronder in tekst.</p></td></tr>
                <tr><th><label for="kleur">Accentkleur</label></th><td><input type="color" id="kleur" name="kleur" value="<?php echo esc_attr(lwt_mc_kleur()); ?>"></td></tr>
                <tr><th><label for="voet_adres">Adres in de voet</label></th><td><textarea id="voet_adres" name="voet_adres" rows="2" class="regular-text"><?php echo esc_textarea($i('voet_adres')); ?></textarea></td></tr>
                <tr><th><label for="voet_lid">Voettekst voor leden</label></th><td><input type="text" id="voet_lid" name="voet_lid" class="large-text" value="<?php echo esc_attr($i('voet_lid')); ?>"></td></tr>
                <tr><th><label for="voet_oud_lid">Voettekst voor oud-leden</label></th><td><input type="text" id="voet_oud_lid" name="voet_oud_lid" class="large-text" value="<?php echo esc_attr($i('voet_oud_lid')); ?>"></td></tr>
                <tr><th><label for="voet_sympathisant">Voettekst voor sympathisanten</label></th><td><input type="text" id="voet_sympathisant" name="voet_sympathisant" class="large-text" value="<?php echo esc_attr($i('voet_sympathisant')); ?>">
                    <p class="description">Gevolgd door de link « Geen e-mails meer ontvangen ». Variabelen toegelaten, bv. {{site_naam}}.</p></td></tr>
            </table>

            <h2>Toegang</h2>
            <table class="form-table" role="presentation">
                <tr><th>Rollen die campagnes mogen versturen</th><td>
                    <p class="description">Beheerders hebben altijd toegang.</p>
                    <?php foreach ($rollen as $slug => $naam) : if ($slug === 'administrator') { continue; } ?>
                        <label class="lwt-mc-vinkje"><input type="checkbox" name="toegang_rollen[]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, (array) $i('toegang_rollen'), true)); ?>> <?php echo esc_html(translate_user_role($naam)); ?></label>
                    <?php endforeach; ?>
                </td></tr>
            </table>
            <p><button class="button button-primary">Opslaan</button></p>
        </form>

        <h2>Verzending</h2>
        <p>De e-mails vertrekken via <code>wp_mail</code> (dus via WP Mail SMTP). Volgende ronde van WP-Cron: <?php echo $volgende ? esc_html(wp_date('j M Y H:i:s', $volgende)) : '<strong>niet gepland</strong>'; ?>.
            <?php echo defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'WP-Cron wordt door een echte cron van de server gestart: goed.' : 'Tip: laat de server om de 5 minuten (of vaker) <code>' . esc_html(site_url('wp-cron.php')) . '</code> oproepen, anders loopt de verzending alleen als iemand de site bezoekt (of de pagina van de campagne openstaat).'; ?></p>
    </div>
    <?php
}

add_action('admin_post_lwt_mc_instellingen', function () {
    lwt_mc_controleer('lwt_mc_instellingen', 'manage_options');
    $alle_rollen = array_keys(wp_roles()->get_names());
    $rollen = function ($sleutel) use ($alle_rollen) {
        return array_values(array_intersect($alle_rollen, isset($_POST[$sleutel]) ? array_map('sanitize_key', (array) $_POST[$sleutel]) : array()));
    };
    $email = function ($sleutel) {
        $e = sanitize_email(wp_unslash(isset($_POST[$sleutel]) ? $_POST[$sleutel] : ''));
        return is_email($e) ? $e : '';
    };
    $kleur = sanitize_hex_color(isset($_POST['kleur']) ? wp_unslash($_POST['kleur']) : '');
    $waarden = array(
        'afzender_naam'     => lwt_mc_post('afzender_naam'),
        'afzender_email'    => $email('afzender_email'),
        'antwoord_email'    => $email('antwoord_email'),
        'kop'               => lwt_mc_post('kop', get_bloginfo('name')),
        'kleur'             => $kleur ? $kleur : '#eb0029',
        'logo'              => esc_url_raw(isset($_POST['logo']) ? trim(wp_unslash($_POST['logo'])) : ''),
        'voet_adres'        => isset($_POST['voet_adres']) ? sanitize_textarea_field(wp_unslash($_POST['voet_adres'])) : '',
        'leden_modus'       => lwt_mc_post('leden_modus') === 'ledenlijst' ? 'ledenlijst' : 'rollen',
        'leden_rollen'      => $rollen('leden_rollen'),
        'ledenlijst_kolom'  => in_array(lwt_mc_post('ledenlijst_kolom'), lwt_mc_ledenlijst_kolommen(), true) ? lwt_mc_post('ledenlijst_kolom') : 'lid',
        'ledenlijst_kolom_vorig' => in_array(lwt_mc_post('ledenlijst_kolom_vorig'), lwt_mc_ledenlijst_kolommen(), true) ? lwt_mc_post('ledenlijst_kolom_vorig') : 'lid2022',
        'ledenlijst_waarde' => lwt_mc_post('ledenlijst_waarde', 'ja'),
        'um_goedgekeurd'    => empty($_POST['um_goedgekeurd']) ? 0 : 1,
        'toegang_rollen'    => $rollen('toegang_rollen'),
        'voet_lid'          => lwt_mc_post('voet_lid'),
        'voet_oud_lid'      => lwt_mc_post('voet_oud_lid'),
        'voet_sympathisant' => lwt_mc_post('voet_sympathisant'),
    );
    update_option('lwt_mc_instellingen', $waarden, false);
    lwt_mc_toegang_toepassen($waarden['toegang_rollen']);
    lwt_mc_melding('Instellingen opgeslagen.');
    lwt_mc_terug('lwt-mc-instellingen');
});
