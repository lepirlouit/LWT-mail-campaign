<?php
/**
 * Plugin Name: LWT Mailcampagnes
 * Description: E-mails naar de leden sturen: opstellen, proefmail, gespreide verzending, opvolging van openingen en kliks, afmelden in één klik.
 * Version: 1.2.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Benoît de Biolley
 * Author URI: https://le.pirlou.it/
 * Text Domain: lwt-mailcampagnes
 */

if (!defined('ABSPATH')) {
    exit;
}

define('LWT_MC_VERSIE', '1.2.0');
define('LWT_MC_DB_VERSIE', '2');
define('LWT_MC_PAD', plugin_dir_path(__FILE__));
define('LWT_MC_URL', plugin_dir_url(__FILE__));

/** Recht dat toegang geeft tot de mailcampagnes (opstellen, handtekeningen, modellen, verzenden). */
define('LWT_MC_RECHT', 'lwt_mailcampagnes');

/** Maximaal aantal e-mails per uur, per campagne. */
define('LWT_MC_DEBIET_MAX', 600);

/** Maximaal aantal adressen voor een proefmail. */
define('LWT_MC_PROEF_MAX', 10);

require_once LWT_MC_PAD . 'includes/db.php';
require_once LWT_MC_PAD . 'includes/instellingen.php';
require_once LWT_MC_PAD . 'includes/sjabloon.php';
require_once LWT_MC_PAD . 'includes/ontvangers.php';
require_once LWT_MC_PAD . 'includes/verzending.php';
require_once LWT_MC_PAD . 'includes/opvolging.php';

if (is_admin()) {
    require_once LWT_MC_PAD . 'includes/admin.php';
}

register_activation_hook(__FILE__, 'lwt_mc_activeren');
register_deactivation_hook(__FILE__, 'lwt_mc_deactiveren');

function lwt_mc_activeren()
{
    lwt_mc_db_installeren();
    $admin = get_role('administrator');
    if ($admin) {
        $admin->add_cap(LWT_MC_RECHT);
    }
    lwt_mc_cron_plannen();
    lwt_mc_standaard_handtekening();
}

/** Eerste handtekening, zoals in de nieuwsbrieven van de club. */
function lwt_mc_standaard_handtekening()
{
    global $wpdb;
    $tabel = lwt_mc_tabel('handtekeningen');
    if (!(int) $wpdb->get_var("SELECT COUNT(*) FROM $tabel")) {
        $wpdb->insert($tabel, array(
            'naam'      => 'Het bestuur',
            'html'      => '<p>Vriendelijke groeten,<br><strong>Het bestuur</strong><br>Leeuwse Wielertoeristen</p>',
            'gewijzigd' => lwt_mc_nu(),
        ));
    }
}

function lwt_mc_deactiveren()
{
    wp_clear_scheduled_hook('lwt_mc_tik');
}

// Tabellen bijwerken na een update van de plugin (zonder opnieuw te activeren).
add_action('plugins_loaded', function () {
    if (get_option('lwt_mc_db_versie') !== LWT_MC_DB_VERSIE) {
        lwt_mc_db_installeren();
    }
});
