<?php
/**
 * Plugin Name: Olisearch Widget for WooCommerce
 * Description: Advanced product search widget for WooCommerce, powered by the Olisearch service. Manages search engines, generates product feeds and loads the widget on the storefront.
 * Version:     5.0.0
 * Author:      Olisearch
 * Author URI:  https://olisearch.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: olisearch-widget-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'OLISEARCH_VERSION', '5.0.0' );
// Schema version: bump whenever the tables change so maybe_upgrade() re-runs dbDelta.
define( 'OLISEARCH_DB_VERSION', '4.0.1' );
define( 'OLISEARCH_WIDGET_PLUGIN_FILE', __FILE__ );
define( 'OLISEARCH_WIDGET_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OLISEARCH_WIDGET_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OLISEARCH_TXT_SEPARATOR', '|' );
define( 'OLISEARCH_CATEGORY_SEPARATOR', ' %% ' );
define( 'OLISEARCH_TABLE_ENGINES', 'olisearch_search' );
define( 'OLISEARCH_TABLE_PRODUCTS', 'olisearch_search_product' );

// Autoload classes
require_once OLISEARCH_WIDGET_PLUGIN_DIR . 'includes/class-olisearch-db.php';
require_once OLISEARCH_WIDGET_PLUGIN_DIR . 'includes/class-olisearch-engine.php';
require_once OLISEARCH_WIDGET_PLUGIN_DIR . 'includes/class-olisearch-tools.php';
require_once OLISEARCH_WIDGET_PLUGIN_DIR . 'includes/class-olisearch-feed.php';
require_once OLISEARCH_WIDGET_PLUGIN_DIR . 'includes/class-olisearch-front.php';
require_once OLISEARCH_WIDGET_PLUGIN_DIR . 'includes/class-olisearch-connect.php';
require_once OLISEARCH_WIDGET_PLUGIN_DIR . 'admin/class-olisearch-admin.php';

/**
 * Main plugin class
 */
final class OlisearchWidget {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init', [ $this, 'register_feed_endpoint' ] );
        add_action( 'plugins_loaded', [ 'Olisearch_DB', 'maybe_upgrade' ] );
        add_action( 'plugins_loaded', [ $this, 'init' ] );
        register_activation_hook( OLISEARCH_WIDGET_PLUGIN_FILE, [ 'Olisearch_DB', 'install' ] );
        register_deactivation_hook( OLISEARCH_WIDGET_PLUGIN_FILE, [ 'Olisearch_DB', 'deactivate' ] );
    }

    public function init() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', function () {
                echo '<div class="notice notice-error"><p>' . wp_kses(
                    sprintf(
                        /* translators: %s: plugin name */
                        __( '%s requires WooCommerce to be active.', 'olisearch-widget-for-woocommerce' ),
                        '<strong>OlisearchWidget</strong>'
                    ),
                    [ 'strong' => [] ]
                ) . '</p></div>';
            } );
            return;
        }

        // Admin
        if ( is_admin() ) {
            new Olisearch_Admin();
        }

        // Front
        new Olisearch_Front();
    }

    /**
     * Registers the feed rewrite rule: /olisearch-feed?search_engine=X
     */
    public function register_feed_endpoint() {
        add_rewrite_rule( '^olisearch-feed/?$', 'index.php?olisearch_feed=1', 'top' );
        add_rewrite_tag( '%olisearch_feed%', '([^&]+)' );

        add_action( 'template_redirect', [ $this, 'handle_feed_request' ] );

        // Flush rewrite rules once, on the first 'init' after (de)activation or
        // upgrade, when the rule above is already registered. Flushing directly
        // in the activation hook can run before this rule exists and leave the
        // feed URL returning 404.
        if ( get_option( 'olisearch_flush_needed' ) ) {
            flush_rewrite_rules();
            delete_option( 'olisearch_flush_needed' );
        }
    }

    public function handle_feed_request() {
        if ( get_query_var( 'olisearch_feed' ) ) {
            $feed = new Olisearch_Feed();
            $feed->output();
            exit;
        }
    }
}

OlisearchWidget::instance();
