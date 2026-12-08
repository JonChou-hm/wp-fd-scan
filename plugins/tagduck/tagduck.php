<?php
/**
 * Plugin Name:       TagDuck - AI Alt Text Generator & Image SEO
 * Plugin URI:        https://tagduck.io/wordpress
 * Description:       AI alt text generator for WordPress: write alt text, descriptions and keywords for your images in bulk. You review before anything is saved.
 * Version:           1.0.2
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            TagDuck
 * Author URI:        https://tagduck.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tagduck
 * Domain Path:       /languages
 *
 * @package TagDuck
 */

// NOTE: this file must stay parseable by old PHP versions (no PHP 8 syntax),
// so the PHP version guard below can run instead of a fatal error.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TAGDUCK_VERSION', '1.0.2' );
define( 'TAGDUCK_FILE', __FILE__ );
define( 'TAGDUCK_DIR', plugin_dir_path( __FILE__ ) );
define( 'TAGDUCK_URL', plugin_dir_url( __FILE__ ) );

/**
 * Admin notice shown instead of loading the plugin on unsupported PHP.
 *
 * @return void
 */
function tagduck_php_version_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'TagDuck requires PHP %1$s or newer. Your site runs PHP %2$s, so TagDuck is not active.', 'tagduck' ),
				'8.1',
				PHP_VERSION
			)
		)
	);
}

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action( 'admin_notices', 'tagduck_php_version_notice' );
	return;
}

// Action Scheduler must be loaded before plugins_loaded priority 0 (it registers its own bootstrap there).
if ( is_readable( TAGDUCK_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php' ) ) {
	require_once TAGDUCK_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
}
// If it is missing, \TagDuck\Admin\DependencyNotice (registered by Plugin::init) explains how to fix it.

require_once TAGDUCK_DIR . 'includes/autoload.php';

register_activation_hook( TAGDUCK_FILE, array( '\\TagDuck\\Db\\Installer', 'activate' ) );
register_deactivation_hook( TAGDUCK_FILE, array( '\\TagDuck\\Lifecycle', 'deactivate' ) );

\TagDuck\Plugin::init();
