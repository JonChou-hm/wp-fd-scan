<?php
/**
 * Plugin Name:       warmup.rocks – WordPress CDN Cache Warmer & Edge Monitor
 * Plugin URI:        https://warmup.rocks/wordpress-cache-warmer
 * Description:       Managed cache warmer for Cloudflare, CloudFront, Fastly, Akamai, bunny.net, CDN77, and other CDNs.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Kevin Kyburz
 * Author URI:        https://kevinkyburz.ch/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       warmup-rocks
 */

defined( 'ABSPATH' ) || exit;

define( 'WARMUP_ROCKS_VERSION', '1.1.0' );
define( 'WARMUP_ROCKS_FILE', __FILE__ );
define( 'WARMUP_ROCKS_DIR', plugin_dir_path( __FILE__ ) );

require_once WARMUP_ROCKS_DIR . 'includes/class-warmup-rocks-api.php';
require_once WARMUP_ROCKS_DIR . 'includes/class-warmup-rocks-plugin.php';
require_once WARMUP_ROCKS_DIR . 'includes/class-warmup-rocks-admin.php';

register_activation_hook( __FILE__, array( 'Warmup_Rocks_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Warmup_Rocks_Plugin', 'deactivate' ) );

Warmup_Rocks_Plugin::instance();
