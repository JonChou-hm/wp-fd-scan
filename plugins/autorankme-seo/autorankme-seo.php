<?php
/**
 * Plugin Name:       AutoRankMe SEO
 * Plugin URI:        https://autorankme.com/wordpress-plugin
 * Description:       Connects your WordPress site to AutoRankMe to find SEO issues, apply fixes, generate content, build internal links, and monitor site health. Auto-detects your page builder (Gutenberg, WPBakery, Elementor, Divi, Classic).
 * Version:           0.9.6
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            AutoRankMe
 * Author URI:        https://autorankme.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       autorankme-seo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AUTORANKME_VERSION', '0.9.6' );
define( 'AUTORANKME_PLUGIN_FILE', __FILE__ );
define( 'AUTORANKME_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUTORANKME_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AUTORANKME_API_BASE', 'https://autorankme-api.onrender.com' );

require_once AUTORANKME_PLUGIN_DIR . 'includes/class-autorankme.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-installer.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-api-client.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-rest-controller.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-page-builder-detector.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-fixer.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-meta-injector.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-not-found-tracker.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-link-scanner.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-integrations.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-background-scanner.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-internal-links.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cache-flusher.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-og-image-generator.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-render-scanner.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-cwv-optimizer.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-heartbeat.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-auto-redirect.php';
require_once AUTORANKME_PLUGIN_DIR . 'includes/class-staleness-monitor.php';
require_once AUTORANKME_PLUGIN_DIR . 'admin/class-settings-page.php';

register_activation_hook( __FILE__, array( 'Autorankme_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Autorankme_Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Autorankme_Plugin', 'init' ) );

// Phase 6B: Initialize CWV optimizations on frontend
add_action( 'template_redirect', array( 'Autorankme_CWV_Optimizer', 'init' ) );

// Phase 6C: Schedule daily heartbeat
add_action( 'init', array( 'Autorankme_Heartbeat', 'schedule' ) );
