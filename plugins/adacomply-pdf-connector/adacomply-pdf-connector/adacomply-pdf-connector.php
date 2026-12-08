<?php
/**
 * Plugin Name:       ADAComply PDF Connector
 * Description:       Connects this site to an ADAComply dashboard. Lists media-library PDFs for the ADAComply crawler and swaps in fixed, accessible PDFs at the same URL, so no link breaks.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ADAComply
 * Author URI:        https://adacomplypdf.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       adacomply-pdf-connector
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

define( 'ADACOMPLY_PLUGIN_VERSION', '1.0.0' );
define( 'ADACOMPLY_CONTRACT_VERSION', '1.1' );
define( 'ADACOMPLY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

$adacomply_includes = array(
	'includes/class-adacomply-logger.php',
	'includes/class-adacomply-settings.php',
	'includes/class-adacomply-signature.php',
	'includes/class-adacomply-replay-guard.php',
	'includes/class-adacomply-delivery-result.php',
	'includes/class-adacomply-attachment-finder.php',
	'includes/class-adacomply-download-monitor-lookup.php',
	'includes/class-adacomply-link-resolver.php',
	'includes/class-adacomply-downloader.php',
	'includes/class-adacomply-backup-store.php',
	'includes/class-adacomply-cache-purger.php',
	'includes/class-adacomply-attachment-refresher.php',
	'includes/class-adacomply-file-placer.php',
	'includes/class-adacomply-restore-reporter.php',
	'includes/class-adacomply-restorer.php',
	'includes/class-adacomply-delivery-handler.php',
	'includes/class-adacomply-receive-controller.php',
	'includes/class-adacomply-pdf-list.php',
	'includes/class-adacomply-rest-routes.php',
	'includes/class-adacomply-rest-access.php',
);
foreach ( $adacomply_includes as $adacomply_file ) {
	require_once ADACOMPLY_PLUGIN_DIR . $adacomply_file;
}

ADAComply_Cache_Purger::init();
ADAComply_Rest_Access::init();
add_action( 'rest_api_init', array( 'ADAComply_Rest_Routes', 'register' ) );
add_action( ADAComply_Restore_Reporter::CRON_HOOK, array( 'ADAComply_Restore_Reporter', 'send_pending' ) );
add_filter( 'rest_pre_serve_request', array( 'ADAComply_Pdf_List', 'maybe_serve' ), 10, 3 );

if ( is_admin() ) {
	require_once ADACOMPLY_PLUGIN_DIR . 'admin/class-adacomply-connect-client.php';
	require_once ADACOMPLY_PLUGIN_DIR . 'admin/class-adacomply-stats.php';
	require_once ADACOMPLY_PLUGIN_DIR . 'admin/class-adacomply-admin-notice.php';
	require_once ADACOMPLY_PLUGIN_DIR . 'admin/class-adacomply-self-check.php';
	require_once ADACOMPLY_PLUGIN_DIR . 'admin/class-adacomply-admin-actions.php';
	require_once ADACOMPLY_PLUGIN_DIR . 'admin/class-adacomply-admin-page.php';
	ADAComply_Admin_Actions::init();
	ADAComply_Admin_Page::init();
}
