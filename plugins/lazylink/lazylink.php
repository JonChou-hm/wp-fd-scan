<?php
/**
 * Plugin Name:       LazyLink
 * Description:       Lightweight affiliate link manager with click tracking, with optional one-click import from ThirstyAffiliates.
 * Version:           2.6.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Pixel Supply
 * Author URI:        https://pixelsupply.nl
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lazylink
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LAZYLINK_VERSION', '2.6.0' );
define( 'LAZYLINK_FILE', __FILE__ );
define( 'LAZYLINK_DIR', plugin_dir_path( __FILE__ ) );
define( 'LAZYLINK_URL', plugin_dir_url( __FILE__ ) );

require_once LAZYLINK_DIR . 'includes/functions.php';
require_once LAZYLINK_DIR . 'includes/class-db.php';
require_once LAZYLINK_DIR . 'includes/class-clicks.php';
require_once LAZYLINK_DIR . 'includes/class-rewrite.php';
require_once LAZYLINK_DIR . 'includes/class-categories.php';
require_once LAZYLINK_DIR . 'includes/class-shortcode.php';
require_once LAZYLINK_DIR . 'includes/class-content-tag.php';
require_once LAZYLINK_DIR . 'includes/class-rest.php';
require_once LAZYLINK_DIR . 'includes/class-migration.php';
require_once LAZYLINK_DIR . 'includes/class-content-convert.php';
require_once LAZYLINK_DIR . 'includes/class-admin.php';
require_once LAZYLINK_DIR . 'includes/admin/list-table.php';
require_once LAZYLINK_DIR . 'includes/admin/tab-links.php';
require_once LAZYLINK_DIR . 'includes/admin/tab-stats.php';
require_once LAZYLINK_DIR . 'includes/admin/stats-export.php';
require_once LAZYLINK_DIR . 'includes/admin/tab-categories.php';
require_once LAZYLINK_DIR . 'includes/admin/tab-settings.php';
require_once LAZYLINK_DIR . 'includes/admin/tab-import.php';

// ---------------------------------------------------------------------------
// Activation / Deactivation
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, 'lazylink_activate' );
function lazylink_activate() {
	lazylink_create_tables();
	lazylink_register_rewrite_rules();
	flush_rewrite_rules();

	if ( ! wp_next_scheduled( LAZYLINK_CLEANUP_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', LAZYLINK_CLEANUP_HOOK );
	}
}

register_deactivation_hook( __FILE__, 'lazylink_deactivate' );
function lazylink_deactivate() {
	wp_clear_scheduled_hook( LAZYLINK_CLEANUP_HOOK );
	flush_rewrite_rules();
}

add_action( 'plugins_loaded', 'lazylink_maybe_upgrade_db' );
