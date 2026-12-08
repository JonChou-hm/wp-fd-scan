<?php
/**
 * Plugin Name:       CDNShark CDN – Cache Purge & Real Visitor IP
 * Plugin URI:        https://cdnshark.com/wordpress
 * Description:       For sites proxied through CDNShark: clears the CDN cache when you publish or change content, and shows the real visitor IP instead of the CDN's.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            CDNShark
 * Author URI:        https://cdnshark.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cdnshark-cdn
 *
 * @package CDNShark_CDN
 */

defined( 'ABSPATH' ) || exit;

define( 'CDNSHARK_CDN_VERSION', '1.0.0' );
define( 'CDNSHARK_CDN_FILE', __FILE__ );
define( 'CDNSHARK_CDN_DIR', plugin_dir_path( __FILE__ ) );

/*
 * The CDNShark API the plugin talks to. Overridable in wp-config.php for
 * testing; site owners never need to change it.
 */
if ( ! defined( 'CDNSHARK_CDN_API_URL' ) ) {
	define( 'CDNSHARK_CDN_API_URL', 'https://cdnshark.com' );
}

require_once CDNSHARK_CDN_DIR . 'includes/class-cdnshark-cdn-settings.php';
require_once CDNSHARK_CDN_DIR . 'includes/class-cdnshark-cdn-api.php';
require_once CDNSHARK_CDN_DIR . 'includes/class-cdnshark-cdn-log.php';
require_once CDNSHARK_CDN_DIR . 'includes/class-cdnshark-cdn-purger.php';
require_once CDNSHARK_CDN_DIR . 'includes/class-cdnshark-cdn-real-ip.php';
require_once CDNSHARK_CDN_DIR . 'includes/class-cdnshark-cdn-admin.php';

/*
 * Real visitor IP: as early as a plugin can run, so plugins loaded after this
 * one (login limiters, security and comment-spam plugins) see the visitor's
 * address rather than the CDN edge's.
 */
CDNShark_CDN_Real_IP::apply();

/**
 * Wire everything up once all plugins are loaded.
 */
function cdnshark_cdn_boot() {
	CDNShark_CDN_Real_IP::init();
	CDNShark_CDN_Admin::init();

	if ( CDNShark_CDN_Settings::is_connected() ) {
		CDNShark_CDN_Purger::init();
	}
}
add_action( 'plugins_loaded', 'cdnshark_cdn_boot' );

/**
 * Remove scheduled events on deactivation (options stay until the plugin is deleted).
 */
function cdnshark_cdn_deactivate() {
	wp_clear_scheduled_hook( CDNShark_CDN_Real_IP::CRON );
}
register_deactivation_hook( __FILE__, 'cdnshark_cdn_deactivate' );
