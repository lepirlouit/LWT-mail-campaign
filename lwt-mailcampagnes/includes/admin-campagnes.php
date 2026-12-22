<?php
// Campagnes: lijst, opstellen (concept), proefmail, starten, opvolgen.

if (!defined('ABSPATH')) {
    exit;
}

function lwt_mc_statussen()
{
    return array(
        'CONCEPT'     => array('concept', 'wacht'),
        'BEZIG'       => array('wordt verzonden', 'ok'),
        'GEPAUZEERD'  => array('gepauzeerd', 'wacht'),
        'KLAAR'       => array('verzonden', 'ok'),
        'GEANNULEERD' => array('geannuleerd', 'nee'),
    );
}

function lwt_mc_statussen_ontvanger()
{
    return array(
        'WACHT'        => array('in de wachtrij', 'wacht'),
        'BEZIG'        => array('bezig…', 'wacht'),
        'VERZONDEN'    => array('verzonden', 'ok'),
        'MISLUKT'      => array('mislukt', 'nee'),
        'OVERGESLAGEN' => array('overgeslagen', 'wacht'),
    );
}

function lwt_mc_badge($status, array $lijst)
{
    $s = isset($lijst[$status]) ? $lijst[$status] : array($status, 'wacht');
    return '<span class="lwt-mc-badge lwt-mc-badge--' . esc_attr($s[1]) . '">' . esc_html($s[0]) . '</span>';
}

/** Tellingen van een campagne. */
function lwt_mc_tellingen($id)
{
    global $wpdb;
    $o = lwt_mc_tabel('ontvangers');
    $t = array('totaal' => 0, 'WACHT' => 0, 'BEZIG' => 0, 'VERZONDEN' => 0, 'MISLUKT' => 0, 'OVERGESLAGEN' => 0);
    foreach ($wpdb->get_results($wpdb->prepare("SELECT status, COUNT(*) n FROM $o WHERE campagne_id = %d GROUP BY status", $id)) as $r) {
        $t[$r->status] = (int) $r->n;
        $t['totaal'] += (int) $r->n;
    }
    $t['geopend'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $o WHERE campagne_id = %d AND geopend IS NOT NULL", $id));
    $t['geklikt'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $o WHERE campagne_id = %d AND geklikt IS NOT NULL", $id));
    $t['afgemeld'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . lwt_mc_tabel('afmeldingen') . " WHERE campagne_id = %d AND reden = 'afgemeld'", $id));
    return $t;
}

function lwt_mc_pct($deel, $geheel)
{
    return $geheel ? round(100 * $deel / $geheel) . ' %' : '—';
}

// ---------- Pagina ----------

function lwt_mc_pagina_campagnes()
{
    if (!current_user_can(LWT_MC_RECHT)) {
        wp_die('Geen toegang.');
    }
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($id) {
        $c = lwt_mc_campagne($id);
        if (!$c) {
            echo '<div class="wrap"><h1>Campagne niet gevonden</h1></div>';
            return;
        }
        $c->status === 'CONCEPT' ? lwt_mc_campagne_bewerken($c) : lwt_mc_campagne_volgen($c);
        return;
    }
    lwt_mc_campagnes_lijst();
}

function lwt_mc_campagnes_lijst()
{
    global $wpdb;
    $c = lwt_mc_tabel('campagnes');
    $o = lwt_mc_tabel('ontvangers');
    $rijen = $wpdb->get_results("SELECT c.*, (SELECT COUNT(*) FROM $o WHERE campagne_id = c.id) totaal,
        (SELECT COUNT(*) FROM $o WHERE campagne_id = c.id AND status = 'VERZONDEN') verzonden,
        (SELECT COUNT(*) FROM $o WHERE campagne_id = c.id AND geopend IS NOT NULL) geopend
        FROM $c c ORDER BY c.id DESC");
    $modellen = $wpdb->get_results('SELECT id, naam FROM ' . lwt_mc_tabel('modellen') . ' ORDER BY naam');
    ?>
    <div class="wrap lwt-mc">
        <h1 class="wp-heading-inline">Mailcampagnes</h1>
        <?php lwt_mc_meldingen_tonen(); ?>
        <form class="lwt-mc-nieuw" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('lwt_mc_nieuw'); ?>
            <input type="hidden" name="action" value="lwt_mc_nieuw">
            <strong>Nieuwe campagne</strong>
            <input type="text" name="naam" placeholder="Interne naam (bv. Nieuwsbrief januari)" class="regular-text" required>
            <select name="model_id">
                <option value="0">Lege e-mail</option>
                <?php foreach ($modellen as $m) : ?>
                    <option value="<?php echo (int) $m->id; ?>">Model: <?php echo esc_html($m->naam); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button button-primary">Aanmaken</button>
        </form>

        <table class="widefat striped">
            <thead><tr><th>Campagne</th><th>Onderwerp</th><th>Doelgroep</th><th>Status</th><th class="num">Ontvangers</th><th class="num">Verzonden</th><th class="num">Geopend</th><th>Gestart</th></tr></thead>
            <tbody>
            <?php if (!$rijen) : ?>
                <tr><td colspan="8">Nog geen campagnes.</td></tr>
            <?php endif; ?>
            <?php foreach ($rijen as $r) : ?>
                <tr>
                    <td><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc', array('id' => $r->id))); ?>"><strong><?php echo esc_html($r->naam); ?></strong></a></td>
                    <td><?php echo esc_html($r->onderwerp); ?></td>
                    <td><?php echo esc_html(lwt_mc_doelgroep_label($r->doelgroep)); ?></td>
                    <td><?php echo lwt_mc_badge($r->status, lwt_mc_statussen()); ?></td>
                    <td class="num"><?php echo $r->status === 'CONCEPT' ? '' : (int) $r->totaal; ?></td>
                    <td class="num"><?php echo $r->status === 'CONCEPT' ? '' : (int) $r->verzonden; ?></td>
                    <td class="num"><?php echo $r->status === 'CONCEPT' ? '' : esc_html(lwt_mc_pct($r->geopend, $r->verzonden)); ?></td>
                    <td><?php echo lwt_mc_datum($r->gestart); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function lwt_mc_campagne_bewerken($c)
{
    $per_uur_opties = array(30, 60, 120, 180, 300, 600);
    $gekozen = lwt_mc_groepen($c->doelgroep);
    $ontvangers = lwt_mc_ontvangers($c->doelgroep);
    $per_bron = array_count_values(array_column($ontvangers, 'bron')) + array('lid' => 0, 'oud_lid' => 0, 'sympathisant' => 0);
    $h = lwt_mc_handtekening($c->handtekening_id);
    $gebruiker = wp_get_current_user();
    $voorbeeld = lwt_mc_email($c->inhoud, array(
        'onderwerp'    => $c->onderwerp,
        'handtekening' => $h ? $h->html : '',
        'basis'        => lwt_mc_basis(),
        'vars'         => lwt_mc_vars(array('voornaam' => $gebruiker->first_name ? $gebruiker->first_name : $gebruiker->display_name, 'achternaam' => $gebruiker->last_name, 'email' => $gebruiker->user_email)),
        'afmelden'     => lwt_mc_url('afmelden', 'proef'),
    ));
    $post = esc_url(admin_url('admin-post.php'));
    ?>
    <div class="wrap lwt-mc">
        <p><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc')); ?>">← Alle campagnes</a></p>
        <h1><?php echo esc_html($c->naam); ?> <?php echo lwt_mc_badge($c->status, lwt_mc_statussen()); ?></h1>
        <?php lwt_mc_meldingen_tonen(); ?>

        <form method="post" action="<?php echo $post; ?>" id="lwt-mc-campagne">
            <?php wp_nonce_field('lwt_mc_campagne_' . $c->id); ?>
            <input type="hidden" name="action" value="lwt_mc_campagne">
            <input type="hidden" name="id" value="<?php echo (int) $c->id; ?>">

            <div class="lwt-mc-raster">
                <div class="lwt-mc-hoofd">
                    <table class="form-table" role="presentation">
                        <tr><th><label for="naam">Interne naam</label></th><td><input type="text" id="naam" name="naam" class="regular-text" value="<?php echo esc_attr($c->naam); ?>" required></td></tr>
                        <tr><th><label for="onderwerp">Onderwerp</label></th><td><input type="text" id="onderwerp" name="onderwerp" class="large-text" maxlength="200" value="<?php echo esc_attr($c->onderwerp); ?>"></td></tr>
                    </table>
                    <?php lwt_mc_editor($c->inhoud, 'lwtmcinhoud', 'inhoud', 18); ?>
                    <?php lwt_mc_variabelen_hulp(); ?>
                    <table class="form-table" role="presentation">
                        <tr><th><label for="handtekening_id">Handtekening</label></th><td><?php lwt_mc_handtekening_select($c->handtekening_id); ?></td></tr>
                    </table>
                </div>

                <div class="lwt-mc-zijkant">
                    <div class="postbox"><div class="inside">
                        <h2>Doelgroep</h2>
                        <?php foreach (lwt_mc_beschikbare_groepen() as $sleutel => $label) : ?>
                            <?php if (strpos($sleutel, 'rol:') === 0 && !isset($rollen_kop)) : $rollen_kop = true; ?>
                                <details<?php echo array_filter($gekozen, function ($g) { return strpos($g, 'rol:') === 0; }) ? ' open' : ''; ?>><summary>Per WordPress-rol</summary>
                            <?php endif; ?>
                            <label class="lwt-mc-vinkje"><input type="checkbox" name="doelgroep[]" value="<?php echo esc_attr($sleutel); ?>" <?php checked(in_array($sleutel, $gekozen, true)); ?>> <?php echo esc_html($label); ?></label>
                        <?php endforeach; ?>
                        <?php if (isset($rollen_kop)) : ?></details><?php endif; ?>
                        <p class="lwt-mc-telling">
                            <strong><?php echo count($ontvangers); ?></strong> adressen
                            (<?php echo (int) $per_bron['lid']; ?> leden, <?php echo $per_bron['oud_lid'] ? (int) $per_bron['oud_lid'] . ' oud-leden, ' : ''; ?><?php echo (int) $per_bron['sympathisant']; ?> sympathisanten),
                            zonder dubbels en zonder afgemelde adressen.
                            <br><span class="description">Opslaan om de telling bij te werken.</span>
                        </p>

                        <h2>Verzending</h2>
                        <p><label>Tempo
                            <select name="per_uur">
                                <?php foreach ($per_uur_opties as $n) : ?>
                                    <option value="<?php echo $n; ?>" <?php selected((int) $c->per_uur, $n); ?>><?php echo $n; ?> e-mails per uur</option>
                                <?php endforeach; ?>
                            </select></label>
                            <br><span class="description">Geschatte duur: <?php echo esc_html(lwt_mc_duur(count($ontvangers) * 60 / max(1, (int) $c->per_uur))); ?>. Een laag tempo beschermt tegen de limieten van de mailserver.</span>
                        </p>
                        <p><label><input type="checkbox" name="opvolging" value="1" <?php checked((int) $c->opvolging, 1); ?>> Openingen en kliks opvolgen</label></p>

                        <p class="lwt-mc-knoppen">
                            <button class="button button-primary" name="doe" value="opslaan">Opslaan</button>
                            <button class="button" name="doe" value="model">Opslaan als model</button>
                        </p>

                        <h2>Proefmail</h2>
                        <p><textarea name="proef_adressen" rows="2" class="large-text" placeholder="adres@voorbeeld.be"><?php echo esc_textarea($gebruiker->user_email); ?></textarea>
                            <span class="description">Hoogstens <?php echo LWT_MC_PROEF_MAX; ?> adressen. Het onderwerp krijgt « [Proef] ».</span></p>
                        <p><button class="button" name="doe" value="proef">Opslaan en proefmail versturen</button></p>

                        <h2>Starten</h2>
                        <p class="description">De lijst van de ontvangers wordt vastgelegd bij de start. De e-mails vertrekken één voor één; je kan pauzeren of annuleren.</p>
                        <p><button class="button button-primary lwt-mc-start" name="doe" value="starten"
                                data-bevestig="<?php echo esc_attr(sprintf('De campagne nu naar %d adressen versturen? Dit kan niet ongedaan gemaakt worden.', count($ontvangers))); ?>">Opslaan en versturen naar <?php echo count($ontvangers); ?> adressen</button></p>
                    </div></div>
                </div>
            </div>
        </form>

        <h2>Voorbeeld <span class="description">(opgeslagen versie, met jouw gegevens)</span></h2>
        <p><strong>Onderwerp:</strong> <?php echo esc_html($voorbeeld['onderwerp']); ?></p>
        <?php lwt_mc_voorbeeld_iframe($voorbeeld); ?>

        <form method="post" action="<?php echo $post; ?>" class="lwt-mc-gevaar">
            <?php wp_nonce_field('lwt_mc_campagne_verwijderen_' . $c->id); ?>
            <input type="hidden" name="action" value="lwt_mc_campagne_verwijderen">
            <input type="hidden" name="id" value="<?php echo (int) $c->id; ?>">
            <button class="button-link button-link-delete" data-bevestig="Dit concept verwijderen?">Concept verwijderen</button>
        </form>
    </div>
    <?php
}

function lwt_mc_campagne_volgen($c)
{
    global $wpdb;
    $t = lwt_mc_tellingen($c->id);
    $verzonden = $t['VERZONDEN'];
    $rest = $t['WACHT'] + $t['BEZIG'];
    $klaar = $t['totaal'] ? round(100 * ($t['totaal'] - $rest) / $t['totaal']) : 100;

    $filters = array(
        'alle'         => array('Alle', ''),
        'verzonden'    => array('Verzonden', "status = 'VERZONDEN'"),
        'wacht'        => array('In de wachtrij', "status IN ('WACHT','BEZIG')"),
        'mislukt'      => array('Mislukt', "status = 'MISLUKT'"),
        'overgeslagen' => array('Overgeslagen', "status = 'OVERGESLAGEN'"),
        'geopend'      => array('Geopend', 'geopend IS NOT NULL'),
        'geklikt'      => array('Geklikt', 'geklikt IS NOT NULL'),
        'niet-geopend' => array('Niet geopend', "status = 'VERZONDEN' AND geopend IS NULL"),
    );
    $filter = isset($_GET['filter'], $filters[$_GET['filter']]) ? $_GET['filter'] : 'alle';
    $zoek = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $pagina = max(1, isset($_GET['p']) ? (int) $_GET['p'] : 1);
    $per_pagina = 100;
    $waar = $wpdb->prepare('campagne_id = %d', $c->id) . ($filters[$filter][1] ? ' AND ' . $filters[$filter][1] : '');
    if ($zoek !== '') {
        $like = '%' . $wpdb->esc_like($zoek) . '%';
        $waar .= $wpdb->prepare(' AND (email LIKE %s OR voornaam LIKE %s OR achternaam LIKE %s)', $like, $like, $like);
    }
    $o = lwt_mc_tabel('ontvangers');
    $aantal = (int) $wpdb->get_var("SELECT COUNT(*) FROM $o WHERE $waar");
    $lijst = $wpdb->get_results("SELECT * FROM $o WHERE $waar ORDER BY id LIMIT $per_pagina OFFSET " . (($pagina - 1) * $per_pagina));

    $voorbeeld = lwt_mc_email($c->inhoud, array(
        'onderwerp'    => $c->onderwerp,
        'handtekening' => $c->handtekening_html,
        'basis'        => lwt_mc_basis($c),
        'vars'         => lwt_mc_vars(array('voornaam' => 'Voornaam', 'achternaam' => 'Achternaam', 'email' => 'adres@voorbeeld.be')),
        'afmelden'     => lwt_mc_url('afmelden', 'proef'),
    ));
    $post = esc_url(admin_url('admin-post.php'));
    $knop = function ($actie, $label, $klasse = 'button', $bevestig = '') use ($c, $post) {
        ?>
        <form method="post" action="<?php echo $post; ?>" class="lwt-mc-inline">
            <?php wp_nonce_field('lwt_mc_status_' . $c->id); ?>
            <input type="hidden" name="action" value="lwt_mc_status">
            <input type="hidden" name="id" value="<?php echo (int) $c->id; ?>">
            <input type="hidden" name="actie" value="<?php echo esc_attr($actie); ?>">
            <button class="<?php echo esc_attr($klasse); ?>"<?php echo $bevestig ? ' data-bevestig="' . esc_attr($bevestig) . '"' : ''; ?>><?php echo esc_html($label); ?></button>
        </form>
        <?php
    };
    ?>
    <div class="wrap lwt-mc" data-campagne="<?php echo (int) $c->id; ?>" data-status="<?php echo esc_attr($c->status); ?>">
        <p><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc')); ?>">← Alle campagnes</a></p>
        <h1><?php echo esc_html($c->naam); ?> <span id="lwt-mc-status"><?php echo lwt_mc_badge($c->status, lwt_mc_statussen()); ?></span></h1>
        <?php lwt_mc_meldingen_tonen(); ?>
        <p class="description">
            <?php echo esc_html(lwt_mc_doelgroep_label($c->doelgroep)); ?> · <?php echo (int) $c->per_uur; ?> e-mails per uur
            · gestart <?php echo lwt_mc_datum($c->gestart); ?><?php echo $c->beeindigd ? ' · beëindigd ' . lwt_mc_datum($c->beeindigd) : ''; ?>
            <?php echo $c->opvolging ? '' : ' · zonder opvolging van openingen'; ?>
        </p>

        <div class="lwt-mc-voortgang"><div class="lwt-mc-balk" id="lwt-mc-balk" style="width:<?php echo (int) $klaar; ?>%"></div></div>
        <p id="lwt-mc-rest"><?php
            if ($rest && in_array($c->status, array('BEZIG', 'GEPAUZEERD'), true)) {
                echo esc_html(sprintf('Nog %d e-mails te versturen, ongeveer %s.', $rest, lwt_mc_duur($rest * 60 / max(1, (int) $c->per_uur))));
            }
        ?></p>

        <div class="lwt-mc-cijfers">
            <div><span id="lwt-mc-n-totaal"><?php echo (int) $t['totaal']; ?></span><small>ontvangers</small></div>
            <div><span id="lwt-mc-n-verzonden"><?php echo (int) $verzonden; ?></span><small>verzonden</small></div>
            <div><span id="lwt-mc-n-mislukt"><?php echo (int) $t['MISLUKT']; ?></span><small>mislukt</small></div>
            <div><span id="lwt-mc-n-overgeslagen"><?php echo (int) $t['OVERGESLAGEN']; ?></span><small>overgeslagen</small></div>
            <?php if ($c->opvolging) : ?>
                <div><span id="lwt-mc-n-geopend"><?php echo esc_html(lwt_mc_pct($t['geopend'], $verzonden)); ?></span><small>geopend (<?php echo (int) $t['geopend']; ?>)</small></div>
                <div><span id="lwt-mc-n-geklikt"><?php echo esc_html(lwt_mc_pct($t['geklikt'], $verzonden)); ?></span><small>geklikt (<?php echo (int) $t['geklikt']; ?>)</small></div>
            <?php endif; ?>
            <div><span id="lwt-mc-n-afgemeld"><?php echo (int) $t['afgemeld']; ?></span><small>afgemeld</small></div>
        </div>
        <?php if ($c->opvolging) : ?>
            <p class="description">Openingen zijn een schatting: veel mailprogramma's blokkeren de afbeeldingen (dan telt pas een klik), andere laden ze vooraf.</p>
        <?php endif; ?>

        <div class="lwt-mc-knoppen">
            <?php
            if ($c->status === 'BEZIG') {
                $knop('pauze', 'Pauzeren');
            }
            if ($c->status === 'GEPAUZEERD') {
                $knop('hervatten', 'Hervatten', 'button button-primary');
            }
            if (in_array($c->status, array('BEZIG', 'GEPAUZEERD'), true)) {
                $knop('annuleren', 'Annuleren', 'button', 'De campagne annuleren? De e-mails in de wachtrij vertrekken niet meer.');
            }
            if ($t['MISLUKT'] && !in_array($c->status, array('GEANNULEERD'), true)) {
                $knop('opnieuw', sprintf('Mislukte opnieuw versturen (%d)', $t['MISLUKT']));
            }
            ?>
            <form method="post" action="<?php echo $post; ?>" class="lwt-mc-inline">
                <?php wp_nonce_field('lwt_mc_dupliceren_' . $c->id); ?>
                <input type="hidden" name="action" value="lwt_mc_dupliceren">
                <input type="hidden" name="id" value="<?php echo (int) $c->id; ?>">
                <button class="button">Kopiëren naar een nieuw concept</button>
            </form>
        </div>

        <h2>Ontvangers</h2>
        <ul class="subsubsub">
            <?php $i = 0; foreach ($filters as $sleutel => $f) : ?>
                <li><?php echo $i++ ? '| ' : ''; ?><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc', array('id' => $c->id, 'filter' => $sleutel))); ?>" class="<?php echo $filter === $sleutel ? 'current' : ''; ?>"><?php echo esc_html($f[0]); ?></a></li>
            <?php endforeach; ?>
        </ul>
        <form method="get" class="search-box">
            <input type="hidden" name="page" value="lwt-mc"><input type="hidden" name="id" value="<?php echo (int) $c->id; ?>"><input type="hidden" name="filter" value="<?php echo esc_attr($filter); ?>">
            <input type="search" name="s" value="<?php echo esc_attr($zoek); ?>" placeholder="Naam of adres"> <button class="button">Zoeken</button>
        </form>
        <table class="widefat striped">
            <thead><tr><th>Naam</th><th>Adres</th><th>Soort</th><th>Status</th><th>Verzonden</th><?php if ($c->opvolging) : ?><th>Geopend</th><th class="num">Kliks</th><?php endif; ?><th>Fout</th></tr></thead>
            <tbody>
            <?php if (!$lijst) : ?><tr><td colspan="8">Niemand.</td></tr><?php endif; ?>
            <?php foreach ($lijst as $r) : ?>
                <tr>
                    <td><?php
                        $naam = esc_html(trim($r->voornaam . ' ' . $r->achternaam));
                        if ($r->gebruiker_id) {
                            echo '<a href="' . esc_url(get_edit_user_link($r->gebruiker_id)) . '">' . $naam . '</a>';
                        } elseif ($r->sympathisant_id) {
                            echo '<a href="' . esc_url(lwt_mc_admin_url('lwt-mc-sympathisanten', array('id' => $r->sympathisant_id))) . '">' . $naam . '</a>';
                        } else {
                            echo $naam;
                        }
                    ?></td>
                    <td><?php echo esc_html($r->email); ?></td>
                    <td><?php echo $r->bron === 'sympathisant' ? 'sympathisant' : ($r->bron === 'oud_lid' ? 'oud-lid' : 'lid'); ?></td>
                    <td><?php echo lwt_mc_badge($r->status, lwt_mc_statussen_ontvanger()); ?></td>
                    <td><?php echo lwt_mc_datum($r->verzonden); ?></td>
                    <?php if ($c->opvolging) : ?>
                        <td><?php echo lwt_mc_datum($r->geopend); ?><?php echo $r->openingen > 1 ? ' (' . (int) $r->openingen . '×)' : ''; ?></td>
                        <td class="num"><?php echo $r->kliks ? (int) $r->kliks : ''; ?></td>
                    <?php endif; ?>
                    <td class="lwt-mc-fout"><?php echo esc_html((string) $r->fout); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($aantal > $per_pagina) : ?>
            <p class="lwt-mc-paginering">
                <?php for ($n = 1; $n <= ceil($aantal / $per_pagina); $n++) : ?>
                    <?php if ($n === $pagina) : ?><strong><?php echo $n; ?></strong>
                    <?php else : ?><a href="<?php echo esc_url(lwt_mc_admin_url('lwt-mc', array('id' => $c->id, 'filter' => $filter, 's' => $zoek, 'p' => $n))); ?>"><?php echo $n; ?></a><?php endif; ?>
                <?php endfor; ?>
            </p>
        <?php endif; ?>

        <h2>Verstuurde e-mail</h2>
        <p><strong>Onderwerp:</strong> <?php echo esc_html($voorbeeld['onderwerp']); ?></p>
        <?php lwt_mc_voorbeeld_iframe($voorbeeld); ?>
    </div>
    <?php
}

// ---------- Acties ----------

add_action('admin_post_lwt_mc_nieuw', function () {
    global $wpdb;
    lwt_mc_controleer('lwt_mc_nieuw');
    $naam = lwt_mc_post('naam');
    $data = array(
        'naam' => $naam !== '' ? $naam : 'Nieuwe campagne', 'onderwerp' => '', 'inhoud' => '',
        // Standaard de eerste handtekening (« Het bestuur »).
        'handtekening_id' => $wpdb->get_var('SELECT MIN(id) FROM ' . lwt_mc_tabel('handtekeningen')),
        'doelgroep' => 'leden', 'per_uur' => 60, 'opvolging' => 1, 'status' => 'CONCEPT',
        'aangemaakt_door' => get_current_user_id(), 'aangemaakt' => lwt_mc_nu(), 'gewijzigd' => lwt_mc_nu(),
    );
    $model_id = isset($_POST['model_id']) ? (int) $_POST['model_id'] : 0;
    if ($model_id) {
        $m = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . lwt_mc_tabel('modellen') . ' WHERE id = %d', $model_id));
        if ($m) {
            $data['onderwerp'] = $m->onderwerp;
            $data['inhoud'] = $m->inhoud;
            $data['handtekening_id'] = $m->handtekening_id;
        }
    }
    $wpdb->insert(lwt_mc_tabel('campagnes'), $data);
    lwt_mc_terug('lwt-mc', array('id' => $wpdb->insert_id));
});

add_action('admin_post_lwt_mc_campagne', function () {
    global $wpdb;
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    lwt_mc_controleer('lwt_mc_campagne_' . $id);
    $c = lwt_mc_campagne($id);
    if (!$c || $c->status !== 'CONCEPT') {
        lwt_mc_melding('Deze campagne is al gestart en kan niet meer gewijzigd worden.', 'error');
        lwt_mc_terug('lwt-mc', array('id' => $id));
    }
    $doe = isset($_POST['doe']) ? sanitize_key($_POST['doe']) : 'opslaan';
    $data = array(
        'naam'            => lwt_mc_post('naam', $c->naam),
        'onderwerp'       => lwt_mc_post('onderwerp'),
        'inhoud'          => lwt_mc_post_html('inhoud'),
        'handtekening_id' => !empty($_POST['handtekening_id']) ? (int) $_POST['handtekening_id'] : null,
        'doelgroep'       => lwt_mc_doelgroep_schrijven(isset($_POST['doelgroep']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['doelgroep'])) : array()),
        'per_uur'         => min(max((int) lwt_mc_post('per_uur', '60'), 1), LWT_MC_DEBIET_MAX),
        'opvolging'       => empty($_POST['opvolging']) ? 0 : 1,
        'gewijzigd'       => lwt_mc_nu(),
    );
    if ($data['naam'] === '') {
        $data['naam'] = $c->naam;
    }
    $wpdb->update(lwt_mc_tabel('campagnes'), $data, array('id' => $id));
    $variabelen_ok = lwt_mc_variabelen_controleren($data['onderwerp'] . ' ' . $data['inhoud']);

    if ($doe === 'model') {
        $wpdb->insert(lwt_mc_tabel('modellen'), array(
            'naam' => $data['naam'], 'onderwerp' => $data['onderwerp'], 'inhoud' => $data['inhoud'], 'handtekening_id' => $data['handtekening_id'],
            'aangemaakt_door' => get_current_user_id(), 'aangemaakt' => lwt_mc_nu(), 'gewijzigd' => lwt_mc_nu(),
        ));
        lwt_mc_melding('Opgeslagen, en bewaard als model « ' . $data['naam'] . ' ».');
    } elseif ($doe === 'proef') {
        $adressen = lwt_mc_proef_adressen(isset($_POST['proef_adressen']) ? wp_unslash($_POST['proef_adressen']) : '');
        if (is_wp_error($adressen)) {
            lwt_mc_melding($adressen->get_error_message(), 'error');
        } elseif (trim($data['onderwerp']) === '' || $data['inhoud'] === '') {
            lwt_mc_melding('Vul een onderwerp en een tekst in voor de proefmail.', 'error');
        } else {
            $h = lwt_mc_handtekening($data['handtekening_id']);
            $proef = (object) array('onderwerp' => $data['onderwerp'], 'inhoud' => $data['inhoud'], 'handtekening_html' => $h ? $h->html : '');
            $fouten = array();
            foreach ($adressen as $a) {
                $r = lwt_mc_proefmail($proef, $a);
                if ($r !== true) {
                    $fouten[] = "$a: $r";
                }
            }
            $fouten
                ? lwt_mc_melding('Proefmail mislukt — ' . implode(' ; ', $fouten), 'error')
                : lwt_mc_melding('Proefmail verstuurd naar ' . implode(', ', $adressen) . '.');
        }
    } elseif ($doe === 'starten') {
        if (!$variabelen_ok) {
            lwt_mc_melding('Niet gestart: verbeter eerst de onbekende variabelen.', 'error');
        } elseif (!lwt_mc_groepen($data['doelgroep'])) {
            lwt_mc_melding('Niet gestart: kies een doelgroep.', 'error');
        } else {
            $n = lwt_mc_starten($id);
            if (is_wp_error($n)) {
                lwt_mc_melding($n->get_error_message(), 'error');
            } else {
                lwt_mc_melding(sprintf('Campagne gestart: %d e-mails worden verstuurd.', $n));
                lwt_mc_tik();
            }
        }
    } else {
        lwt_mc_melding('Opgeslagen.');
    }
    lwt_mc_terug('lwt-mc', array('id' => $id));
});

add_action('admin_post_lwt_mc_campagne_verwijderen', function () {
    global $wpdb;
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    lwt_mc_controleer('lwt_mc_campagne_verwijderen_' . $id);
    $wpdb->delete(lwt_mc_tabel('campagnes'), array('id' => $id, 'status' => 'CONCEPT'));
    lwt_mc_melding('Concept verwijderd.');
    lwt_mc_terug('lwt-mc');
});

add_action('admin_post_lwt_mc_status', function () {
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    lwt_mc_controleer('lwt_mc_status_' . $id);
    $actie = isset($_POST['actie']) ? sanitize_key($_POST['actie']) : '';
    lwt_mc_status_wijzigen($id, $actie);
    $berichten = array('pauze' => 'Campagne gepauzeerd.', 'hervatten' => 'Verzending hervat.', 'annuleren' => 'Campagne geannuleerd.', 'opnieuw' => 'De mislukte e-mails staan opnieuw in de wachtrij.');
    if (isset($berichten[$actie])) {
        lwt_mc_melding($berichten[$actie]);
    }
    lwt_mc_terug('lwt-mc', array('id' => $id));
});

add_action('admin_post_lwt_mc_dupliceren', function () {
    global $wpdb;
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    lwt_mc_controleer('lwt_mc_dupliceren_' . $id);
    $c = lwt_mc_campagne($id);
    if (!$c) {
        lwt_mc_terug('lwt-mc');
    }
    $wpdb->insert(lwt_mc_tabel('campagnes'), array(
        'naam' => $c->naam . ' (kopie)', 'onderwerp' => $c->onderwerp, 'inhoud' => $c->inhoud, 'handtekening_id' => $c->handtekening_id,
        'doelgroep' => $c->doelgroep, 'per_uur' => $c->per_uur, 'opvolging' => $c->opvolging, 'status' => 'CONCEPT',
        'aangemaakt_door' => get_current_user_id(), 'aangemaakt' => lwt_mc_nu(), 'gewijzigd' => lwt_mc_nu(),
    ));
    lwt_mc_melding('Kopie aangemaakt.');
    lwt_mc_terug('lwt-mc', array('id' => $wpdb->insert_id));
});

// Voortgang (pagina van een campagne, elke 15 s). Doet ook een verzendronde: zo loopt de verzending door zolang de
// pagina openstaat, ook als WP-Cron op een stille site weinig draait.
add_action('wp_ajax_lwt_mc_voortgang', function () {
    check_ajax_referer('lwt_mc_voortgang');
    if (!current_user_can(LWT_MC_RECHT)) {
        wp_send_json_error(null, 403);
    }
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $c = lwt_mc_campagne($id);
    if (!$c) {
        wp_send_json_error(null, 404);
    }
    if ($c->status === 'BEZIG') {
        lwt_mc_tik();
        $c = lwt_mc_campagne($id);
    }
    $t = lwt_mc_tellingen($id);
    $rest = $t['WACHT'] + $t['BEZIG'];
    wp_send_json_success(array(
        'status'       => $c->status,
        'totaal'       => $t['totaal'],
        'verzonden'    => $t['VERZONDEN'],
        'mislukt'      => $t['MISLUKT'],
        'overgeslagen' => $t['OVERGESLAGEN'],
        'geopend'      => lwt_mc_pct($t['geopend'], $t['VERZONDEN']),
        'geklikt'      => lwt_mc_pct($t['geklikt'], $t['VERZONDEN']),
        'afgemeld'     => $t['afgemeld'],
        'klaar'        => $t['totaal'] ? round(100 * ($t['totaal'] - $rest) / $t['totaal']) : 100,
        'rest'         => $rest && in_array($c->status, array('BEZIG', 'GEPAUZEERD'), true)
            ? sprintf('Nog %d e-mails te versturen, ongeveer %s.', $rest, lwt_mc_duur($rest * 60 / max(1, (int) $c->per_uur)))
            : '',
    ));
});
