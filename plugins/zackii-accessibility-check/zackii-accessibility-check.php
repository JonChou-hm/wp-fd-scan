<?php
/**
 * Plugin Name:       Zackii Accessibility Check
 * Plugin URI:        https://zackii.de/barrierefreiheit
 * Description:       Finds the most common accessibility barriers on your site and creates a draft of the accessibility statement. No overlay - real checks against WCAG 2.2 AA.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            NilsD
 * Author URI:        https://zackii.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zackii-accessibility-check
 * Domain Path:       /languages
 *
 * @package Zackii_Accessibility_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Kein direkter Zugriff.
}

define( 'ZACHECK_VERSION', '1.0.0' );
define( 'ZACHECK_FILE', __FILE__ );
define( 'ZACHECK_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZACHECK_URL', plugin_dir_url( __FILE__ ) );

/** Tabellenname der Befunde. */
function zacheck_tabelle(): string {
	global $wpdb;
	return $wpdb->prefix . 'zacheck_befunde';
}

require_once ZACHECK_DIR . 'includes/class-zacheck-regel.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regel-alt.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regel-formular.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regel-ueberschriften.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regel-links.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regel-sprache.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regel-titel.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regel-schaltflaechen.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-regeln.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-erklaerung.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-erklaerung-generator.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-kontrast.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-ergebnisse.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-scanner.php';
require_once ZACHECK_DIR . 'includes/class-zacheck-admin.php';

/**
 * Tabelle anlegen. Laeuft bei Aktivierung und bei Versionswechsel.
 *
 * Eigene Tabelle statt Option: bei ein paar hundert Seiten kommen schnell
 * tausende Befunde zusammen, die gefiltert und gezaehlt werden muessen.
 */
function zacheck_tabelle_anlegen(): void {
	global $wpdb;

	$tabelle = zacheck_tabelle();
	$collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$tabelle} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		adresse VARCHAR(255) NOT NULL DEFAULT '',
		regel VARCHAR(60) NOT NULL DEFAULT '',
		wcag VARCHAR(20) NOT NULL DEFAULT '',
		schnipsel TEXT NULL,
		hinweis TEXT NULL,
		geprueft DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY (id),
		KEY post_id (post_id),
		KEY regel (regel)
	) {$collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	update_option( 'zacheck_db_version', ZACHECK_VERSION );
}

register_activation_hook( __FILE__, 'zacheck_tabelle_anlegen' );

/** Bei Update ohne Neuaktivierung die Tabelle nachziehen. */
add_action( 'plugins_loaded', function () {
	if ( get_option( 'zacheck_db_version' ) !== ZACHECK_VERSION ) {
		zacheck_tabelle_anlegen();
	}
} );

/*
 * Kein load_plugin_textdomain() hier.
 *
 * Seit WordPress 4.6 lädt der Kern die Übersetzungen für Plugins aus dem
 * offiziellen Verzeichnis von selbst, anhand des Slugs. Der Aufruf ist
 * überflüssig und wird vom Plugin Check beanstandet.
 *
 * ACHTUNG für die Pro-Version: die liegt NICHT im Verzeichnis und bekommt
 * von dort auch keine Sprachpakete — dort wird der Aufruf gebraucht.
 */

add_action( 'admin_menu', [ 'ZACHECK_Admin', 'menue' ] );
add_action( 'admin_post_zacheck_scan', [ 'ZACHECK_Admin', 'scan_ausloesen' ] );
add_action( 'admin_post_zacheck_erklaerung', [ 'ZACHECK_Admin', 'erklaerung_anlegen' ] );
add_action( 'admin_enqueue_scripts', [ 'ZACHECK_Admin', 'assets' ] );

add_action( 'rest_api_init', [ 'ZACHECK_Kontrast', 'route' ] );
add_action( 'rest_api_init', [ 'ZACHECK_Kontrast', 'route_leeren' ] );
