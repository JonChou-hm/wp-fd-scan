<?php
/**
 * Plugin Name:       Rc2i Content Pruning
 * Plugin URI:        https://seopilote.fr/addons
 * Description:       Complete content pruning and optimization tool for WordPress. Analyze page traffic, identify underperforming content, manage outbound and internal links, check broken links, and make informed decisions to improve your SEO.
 * Version:           1.0.9
 * Author:            Baptiste REY - Rc2i.net
 * Author URI:        https://rc2i.net/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rc2i-content-pruning
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Current plugin version.
 */
define( 'CONTPR_VERSION', '1.0.9' );

/**
 * OAuth relay server URL (handles redirect URI for Google OAuth).
 */
define( 'CONTPR_OAUTH_RELAY_URL', 'https://seopilote.fr/relay' );

/**
 * Google OAuth Client ID (public — safe to distribute).
 * The Client Secret is stored on the relay server only.
 */
define( 'CONTPR_GOOGLE_CLIENT_ID', '365152207293-6gsb6o3o0uqfpvqf56tpcrgo0jq6ue53.apps.googleusercontent.com' );

/**
 * The code that runs during plugin activation.
 */
function contpr_activate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-activator.php';
	Outbound_Links_Manager_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 */
function contpr_deactivate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-deactivator.php';
	Outbound_Links_Manager_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'contpr_activate' );
register_deactivation_hook( __FILE__, 'contpr_deactivate' );

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path( __FILE__ ) . 'includes/class-main.php';

/**
 * Load plugin text domain for translations.
 */
function contpr_load_textdomain() {
	load_plugin_textdomain( 'rc2i-content-pruning', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'contpr_load_textdomain' );

/**
 * Begins execution of the plugin.
 */
function contpr_run() {
	$plugin = new Outbound_Links_Manager_Main();
	$plugin->run();
}

contpr_run();
