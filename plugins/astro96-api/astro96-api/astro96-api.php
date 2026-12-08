<?php
/**
 * Plugin Name:       96Astro API: Kundli, Panchang, Horoscope and Matching
 * Plugin URI:        https://96astroapi.com/integrations
 * Description:       Daily panchang, sign horoscopes, kundli (birth chart) and kundli matching for your visitors, and personalised PDF and MP3 reports sold with WooCommerce, computed by the 96Astro API. Your API key stays on your server.
 * Version:           1.2.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            96Astro
 * Author URI:        https://96astroapi.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       astro96-api
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

define( 'ASTRO96_VERSION', '1.2.2' );
define( 'ASTRO96_FILE', __FILE__ );
define( 'ASTRO96_DIR', plugin_dir_path( __FILE__ ) );
define( 'ASTRO96_URL', plugin_dir_url( __FILE__ ) );

// The API's base URL. A developer may point it elsewhere in wp-config.php (e.g. a local test server).
if ( ! defined( 'ASTRO96_API_BASE' ) ) {
	define( 'ASTRO96_API_BASE', 'https://api.96astroapi.com/v1' );
}

require_once ASTRO96_DIR . 'includes/class-astro96-client.php';
require_once ASTRO96_DIR . 'includes/class-astro96-settings.php';
require_once ASTRO96_DIR . 'includes/class-astro96-render.php';
require_once ASTRO96_DIR . 'includes/class-astro96-rest.php';
require_once ASTRO96_DIR . 'includes/class-astro96-shortcodes.php';
require_once ASTRO96_DIR . 'includes/class-astro96-blocks.php';
require_once ASTRO96_DIR . 'includes/class-astro96-woocommerce.php';

add_action(
	'plugins_loaded',
	static function () {
		Astro96_Settings::init();
		Astro96_Rest::init();
		Astro96_Shortcodes::init();
		Astro96_Blocks::init();
		Astro96_WooCommerce::init();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'astro96_poll_reports' );
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		add_option( Astro96_Settings::OPTION, Astro96_Settings::defaults(), '', false );
	}
);
