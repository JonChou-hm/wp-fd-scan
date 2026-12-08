<?php
/**
 * Plugin Name:       Devenzi Product Boxes
 * Description:       Beautiful affiliate product tables, boxes and lists – designed right on the live preview.
 * Version:           0.2.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Devenzi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       devenzi-product-boxes
 * Domain Path:       /languages
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

// Free and Pro are both active. They declare the same classes, so this copy stays idle.
if ( defined( 'DEVENZI_SHOWROOM_VERSION' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Product Boxes is active twice (the free and the Pro version). Please deactivate one of them – your comparisons and products stay.', 'devenzi-product-boxes' ) . '</p></div>';
		}
	);
	return;
}

define( 'DEVENZI_SHOWROOM_VERSION', '0.2.0' );
define( 'DEVENZI_SHOWROOM_FILE', __FILE__ );
define( 'DEVENZI_SHOWROOM_DIR', plugin_dir_path( __FILE__ ) );
define( 'DEVENZI_SHOWROOM_URL', plugin_dir_url( __FILE__ ) );
// SCRIPT_DEBUG busts the asset cache on every request.
define( 'DEVENZI_SHOWROOM_ASSET_VER', defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? (string) time() : DEVENZI_SHOWROOM_VERSION );

// Optional helper module; the WordPress.org package does not ship it.
if ( is_readable( DEVENZI_SHOWROOM_DIR . 'helfer/helfer.php' ) ) {
	require_once DEVENZI_SHOWROOM_DIR . 'helfer/helfer.php';
	require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-helfer.php';
}
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-store.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-settings.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-amazon.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-live.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-sync.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-feed.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-clicks.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-export.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-privacy.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-links.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-migrate.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-styles.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-render.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-rest.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-admin.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-overview.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-upgrade.php';
require_once DEVENZI_SHOWROOM_DIR . 'includes/class-devenzi-showroom-plugin.php';

Devenzi_Showroom_Plugin::instance();

// Developer test mode with made-up Amazon data. dev/ is not shipped, so without it nothing happens.
if ( defined( 'DEVENZI_PB_TESTMODE' ) && DEVENZI_PB_TESTMODE && is_file( DEVENZI_SHOWROOM_DIR . 'dev/testmode/testmode.php' ) ) {
	require_once DEVENZI_SHOWROOM_DIR . 'dev/testmode/testmode.php';
}
