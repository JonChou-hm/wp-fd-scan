<?php
/**
 * Plugin Name:       Meadow Pages
 * Description:       A focused landing-page builder — section-based editing, standalone page templates, and a built-in Coming Soon / Maintenance mode. No feature-gated free tier.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Satbir Gandhi
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       meadow-pages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'MEADOWPAGES_VERSION', '1.1.1' );
define( 'MEADOWPAGES_PLUGIN_FILE', __FILE__ );
define( 'MEADOWPAGES_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MEADOWPAGES_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MEADOWPAGES_DB_VERSION', '1.0' );

// Freemius must load before everything else — see the setup notes at the
// top of includes/class-meadowpages-freemius.php for what's still needed
// before licensing actually works (real product ID/key, and the SDK itself
// under vendor/freemius/).
require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-freemius.php';

require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-sections.php';
require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-post-type.php';
require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-db.php';
require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-render.php';
require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-public.php';
require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-admin.php';
require_once MEADOWPAGES_PLUGIN_DIR . 'includes/class-meadowpages-review.php';

register_activation_hook( __FILE__, array( 'MeadowPages_Post_Type', 'activate' ) );
register_activation_hook( __FILE__, array( 'MeadowPages_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MeadowPages_Post_Type', 'deactivate' ) );
add_action( 'init', array( 'MeadowPages_Post_Type', 'register' ) );

/**
 * Boot the plugin. Translations load automatically via WordPress.org's own
 * translation API for hosted plugins — no load_plugin_textdomain() call
 * needed since WP 4.6.
 */
function meadowpages_init() {
	MeadowPages_Public::instance();
	MeadowPages_Review::init();

	if ( is_admin() ) {
		MeadowPages_Admin::instance();
	}
}
add_action( 'plugins_loaded', 'meadowpages_init' );
