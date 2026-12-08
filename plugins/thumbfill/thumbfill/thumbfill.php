<?php
/**
 * Plugin Name:       ThumbFill – Bulk & Auto Featured Images
 * Description:       Assigns random images from a pool you choose to blog posts and pages that have no featured image.
 * Version:           1.6.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Text Domain:       thumbfill
 * License:           GPL-2.0-or-later
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

// Old copies of this plugin (Easy Featured Image, Blog Post Featured Image Randomizer) use the same names: run only one.
if ( defined( 'BPFIR_FILE' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'ThumbFill is not running. Deactivate the old copy of this plugin (Easy Featured Image or Blog Post Featured Image Randomizer) first: it is the same plugin under an old name. Do not use Delete on the old plugin, because that also removes your image pools.', 'thumbfill' )
			);
		}
	);
	return;
}

define( 'BPFIR_VERSION', '1.6.1' );
define( 'BPFIR_FILE', __FILE__ );
define( 'BPFIR_DIR', plugin_dir_path( __FILE__ ) );
define( 'BPFIR_URL', plugin_dir_url( __FILE__ ) );
define( 'BPFIR_OPT_POOL', 'bpfir_pool' );
define( 'BPFIR_OPT_QUEUE', 'bpfir_queue' );
define( 'BPFIR_OPT_AUTO', 'bpfir_auto_assign' );
define( 'BPFIR_META_ASSIGNED', '_bpfir_assigned' );
define( 'BPFIR_BATCH_SIZE', 50 );
define( 'BPFIR_ITEMS_LIMIT', 200 );
define( 'BPFIR_TYPES', array( 'post', 'page' ) );

require_once BPFIR_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, 'bpfir_activate' );
add_action( 'plugins_loaded', 'bpfir_bootstrap' );
