<?php
/**
 * Plugin Name:       Linkastra - Broken Link Scanner
 * Description:       Scans posts and pages for broken links in small, safe background batches and clearly separates broken, blocked and unverified links. Report-only: it never changes your content.
 * Version:           1.0.0
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Maulik Paddharia
 * Author URI:        https://profiles.wordpress.org/maulik8511/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       linkastra-broken-link-scanner
 * Domain Path:       /languages
 *
 * @package Linkastra
 */

// This file must stay parseable on old PHP so the version guard can report errors.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LINKASTRA_BLS_VERSION', '1.0.0' );
define( 'LINKASTRA_BLS_PLUGIN_FILE', __FILE__ );
define( 'LINKASTRA_BLS_PLUGIN_DIR', __DIR__ );

require_once __DIR__ . '/src/Autoloader.php';

\Linkastra\BrokenLinkScanner\Autoloader::register( 'Linkastra\\BrokenLinkScanner\\', __DIR__ . '/src' );

register_activation_hook( __FILE__, array( new \Linkastra\BrokenLinkScanner\Lifecycle\Activator(), 'activate' ) );
register_deactivation_hook( __FILE__, array( new \Linkastra\BrokenLinkScanner\Lifecycle\Deactivator(), 'deactivate' ) );
// Uninstall is handled by uninstall.php (WordPress' recommended approach).

$linkastra_bls_requirements = new \Linkastra\BrokenLinkScanner\Lifecycle\Requirements();

if ( $linkastra_bls_requirements->met() ) {
	( new \Linkastra\BrokenLinkScanner\Plugin( __FILE__ ) )->boot();
} else {
	// Unsupported environment (e.g. WordPress downgraded after activation): stay dormant and explain.
	add_action( 'admin_notices', array( $linkastra_bls_requirements, 'render_notice' ) );
	add_action( 'network_admin_notices', array( $linkastra_bls_requirements, 'render_notice' ) );
}

unset( $linkastra_bls_requirements );
