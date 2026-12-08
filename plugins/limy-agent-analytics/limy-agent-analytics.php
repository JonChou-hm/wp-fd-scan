<?php
/**
 * Plugin Name: Limy Agent Analytics
 * Description: Captures lightweight HTTP request telemetry and streams it to Limy's analytics platform for bot detection and traffic insights.
 * Version: 1.2.0
 * Author: Limy
 * Author URI: https://limy.ai
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: limy-agent-analytics
 * Requires at least: 6.2
 * Tested up to: 7.1
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants.
define( 'LIMY_AGENTIC_ANALYTICS_VERSION',     '1.2.0' );
define( 'LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'LIMY_AGENTIC_ANALYTICS_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'LIMY_AGENTIC_ANALYTICS_PLUGIN_FILE', __FILE__ );

// API endpoint — overridable via environment variable.
if ( ! defined( 'LIMY_AGENTIC_ANALYTICS_API_ENDPOINT' ) ) {
    $limy_endpoint = getenv( 'LIMY_ANALYTICS_ENDPOINT' );
    define( 'LIMY_AGENTIC_ANALYTICS_API_ENDPOINT', $limy_endpoint ?: 'https://stream.getlimy.ai' );
}

// API key — optionally set via environment.
$limy_env_key = getenv( 'LIMY_ANALYTICS_KEY' );
if ( ! empty( $limy_env_key ) && ! defined( 'LIMY_AGENTIC_ANALYTICS_API_KEY' ) ) {
    define( 'LIMY_AGENTIC_ANALYTICS_API_KEY', $limy_env_key );
}

// Bootstrap — everything else is handled inside Core.
require_once LIMY_AGENTIC_ANALYTICS_PLUGIN_DIR . 'includes/bootstrap.php';

add_action( 'plugins_loaded', [ 'LimyAnalytics\\Core', 'initialize' ], 0 );
register_activation_hook( __FILE__, [ 'LimyAnalytics\\Core', 'on_activate' ] );
register_deactivation_hook( __FILE__, [ 'LimyAnalytics\\Core', 'on_deactivate' ] );
