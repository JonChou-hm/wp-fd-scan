<?php
/**
 * Plugin Name:       Zeplanix One – Car Dealer & Vehicle Listings
 * Description:       Vehicle inventory, showroom and vehicle pages for car, motorcycle and boat dealers. Works with every theme. Extend it with Zeplanix One Pro.
 * Version:           2.2.33
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Author:            Zeplanix
 * Author URI:        https://zeplanix.com
 * Plugin URI:        https://zeplanix.com/one/
 * Text Domain:       zeplanix-one
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZEPLANIX_VERSION', '2.2.33' );
define( 'ZEPLANIX_FILE', __FILE__ );
define( 'ZEPLANIX_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZEPLANIX_URL', plugin_dir_url( __FILE__ ) );
/* 2.2.4: eigen berichttype met uniek voorvoegsel. Het webadres staat los daarvan (zeplanix_listing_slug()). */
define( 'ZEPLANIX_PT', 'zeplanix_listing' );

require_once ZEPLANIX_DIR . 'includes/license.php';

require_once ZEPLANIX_DIR . 'includes/upgrade.php'; // 2.2.4: eigen berichttype en voorvoegsels (eenmalig)
require_once ZEPLANIX_DIR . 'includes/helpers.php';
require_once ZEPLANIX_DIR . 'includes/limits.php'; // grens op voertuigen: standaard uit (0)
require_once ZEPLANIX_DIR . 'includes/modules.php';
require_once ZEPLANIX_DIR . 'includes/fields.php';
require_once ZEPLANIX_DIR . 'includes/zijbalk.php';
require_once ZEPLANIX_DIR . 'includes/wagenpagina.php';
require_once ZEPLANIX_DIR . 'includes/models-db.php';
require_once ZEPLANIX_DIR . 'includes/soort-profiel.php'; // 2.0.1: assistent en specificaties volgen de soort voertuig
require_once ZEPLANIX_DIR . 'includes/i18n.php';
require_once ZEPLANIX_DIR . 'includes/i18n-extra.php';
require_once ZEPLANIX_DIR . 'includes/i18n-es.php';
require_once ZEPLANIX_DIR . 'includes/themes.php';
require_once ZEPLANIX_DIR . 'includes/accent-palet.php'; // 2.2.28: accentpalet van het thema voor iedereen
require_once ZEPLANIX_DIR . 'includes/theme-titel.php'; // 2.1.4: geen dubbele titel op het aanbod en de huurpagina
require_once ZEPLANIX_DIR . 'includes/health.php';
require_once ZEPLANIX_DIR . 'includes/cpt.php';
require_once ZEPLANIX_DIR . 'includes/settings.php';
require_once ZEPLANIX_DIR . 'includes/front.php';
require_once ZEPLANIX_DIR . 'includes/shortcodes.php';
require_once ZEPLANIX_DIR . 'includes/recent.php'; // 1.46.0: recente voertuigen als shortcode, widget en blok
require_once ZEPLANIX_DIR . 'includes/hero.php';
require_once ZEPLANIX_DIR . 'includes/header.php';
require_once ZEPLANIX_DIR . 'includes/blog.php';
require_once ZEPLANIX_DIR . 'includes/seo.php';
require_once ZEPLANIX_DIR . 'includes/talen-paginas.php'; // 2.2.25: pagina's, header en footer in meerdere talen + meta-omschrijving
require_once ZEPLANIX_DIR . 'includes/stats.php';
require_once ZEPLANIX_DIR . 'includes/consent.php';
require_once ZEPLANIX_DIR . 'includes/errors.php';
require_once ZEPLANIX_DIR . 'includes/translate.php';
require_once ZEPLANIX_DIR . 'includes/extras.php';
require_once ZEPLANIX_DIR . 'includes/migration.php';
require_once ZEPLANIX_DIR . 'includes/vormgeving.php'; // 1.44.0: visuele editor met live voorbeeld
require_once ZEPLANIX_DIR . 'includes/migration-plugins.php'; // 1.44.0: overzetten uit Auto Listings en Inventory Presser

require_once ZEPLANIX_DIR . 'includes/admin-i18n.php'; // beheer in alle talen (+ e-mails aan de eigenaar in de taal van de website)

if ( is_admin() ) {
	require_once ZEPLANIX_DIR . 'includes/admin.php';
	require_once ZEPLANIX_DIR . 'includes/import.php';
	require_once ZEPLANIX_DIR . 'includes/setup.php';
	require_once ZEPLANIX_DIR . 'includes/showroom-test.php'; // 2.1.0: showroom testen na de installatie
	require_once ZEPLANIX_DIR . 'includes/csv-import.php';
	require_once ZEPLANIX_DIR . 'includes/wizard.php';
	require_once ZEPLANIX_DIR . 'includes/dashboard.php';
	require_once ZEPLANIX_DIR . 'includes/today.php'; // 2.1.0: Vandaag op Start en het WordPress-dashboard
	require_once ZEPLANIX_DIR . 'includes/pro-detect.php'; // melding als Zeplanix One Pro geïnstalleerd maar uitgeschakeld is
}

register_activation_hook( __FILE__, function () {
	if ( false === get_option( 'zeplanix_settings' ) ) {
		add_option( 'zeplanix_upgrade_224', 1, '', false ); // nieuwe installatie: niets over te zetten
		add_option( 'zeplanix_upgrade_227', 1, '', false );
	}
	zeplanix_migrate_131();
	zeplanix_migrate_132();
	zeplanix_migrate_130();
	zeplanix_register_post_type();
	zeplanix_grant_request_caps(); // 2.2.3: rechten op aanvragen voor beheerders
	/* 2.2.24: eigen tabellen meteen bij activeren (ook via WP-CLI of een installer); vroeger pas bij het eerste beheerbezoek:
	   tot dan gingen statistieken en het toestemmingslog verloren en gaf de marktplaats een databasefout. */
	if ( function_exists( 'zeplanix_stats_install' ) ) {
		zeplanix_stats_install();
	}
	if ( function_exists( 'zeplanix_consent_install' ) ) {
		zeplanix_consent_install();
	}
	flush_rewrite_rules();
	if ( false === get_option( 'zeplanix_settings' ) ) {
		add_option( 'zeplanix_settings', array( 'pagina_stijl' => 'signature' ) ); // nieuwe installatie: Signature als standaard
	}
	/* 2.2.27: niet bij bulk-activeren: werd er in hetzelfde verzoek al een andere plugin geactiveerd, dan geen doorverwijzing. */
	if ( ! get_option( 'zeplanix_setup_done' ) && ! did_action( 'activated_plugin' ) ) {
		add_option( 'zeplanix_setup_redirect', 1 );
	}
} );
/* 2.2.27: …en wordt er ná deze plugin nog een andere geactiveerd (bulk), dan de doorverwijzing weer weghalen. */
add_action( 'activated_plugin', function ( $plugin ) {
	if ( plugin_basename( __FILE__ ) !== $plugin ) {
		delete_option( 'zeplanix_setup_redirect' );
	}
} );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/* Uitbreidingen (zoals Zeplanix One Pro) haken hierop in: de kern is dan volledig geladen. */
do_action( 'zeplanix_core_loaded' );
