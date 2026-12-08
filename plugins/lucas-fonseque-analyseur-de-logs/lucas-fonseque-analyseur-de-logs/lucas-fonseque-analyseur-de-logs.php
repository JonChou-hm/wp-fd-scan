<?php
/**
 * Plugin Name:       Lucas Fonseque Analyseur de logs
 * Plugin URI:        https://lucasfonseque.fr/analyse-de-logs/extension-wordpress/
 * Description:       Connects your site to the Analyseur de logs service: real visitors, search engine crawlers and AI crawlers, read from your server logs.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Lucas Fonseque
 * Author URI:        https://lucasfonseque.fr/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lucas-fonseque-analyseur-de-logs
 *
 * @package AnalyseurDeLogs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LFALOGS_VERSION', '1.0.1' );
define( 'LFALOGS_FILE', __FILE__ );
define( 'LFALOGS_DIR', plugin_dir_path( __FILE__ ) );

// Address of the dashboard (the only server this plugin talks to). Can be changed in wp-config.php for tests.
if ( ! defined( 'LFALOGS_DASHBOARD_URL' ) ) {
	define( 'LFALOGS_DASHBOARD_URL', 'https://dashboard.lucasfonseque.fr/' );
}

// Pages of the service (the plugin depends on it, and says so on its admin page and in readme.txt).
define( 'LFALOGS_SERVICE_URL', 'https://lucasfonseque.fr/analyse-de-logs/' );
define( 'LFALOGS_TERMS_URL', 'https://lucasfonseque.fr/analyse-de-logs/cgu/' );
define( 'LFALOGS_PRIVACY_URL', 'https://lucasfonseque.fr/politique-de-confidentialite/' );

require_once LFALOGS_DIR . 'includes/class-lfalogs-plugin.php';
require_once LFALOGS_DIR . 'includes/class-lfalogs-api.php';
require_once LFALOGS_DIR . 'includes/class-lfalogs-logs.php';
require_once LFALOGS_DIR . 'includes/class-lfalogs-admin.php';

register_activation_hook( __FILE__, array( 'LFALOGS_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LFALOGS_Plugin', 'deactivate' ) );

LFALOGS_Plugin::init();
