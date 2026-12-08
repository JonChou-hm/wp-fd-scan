<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. It loads the Composer autoloader, registers the activation and
 * deactivation hooks, and boots the core plugin class.
 *
 * @link              https://wordpress.org/plugins/simple-product-table-for-woocommerce/
 * @since             1.0.0
 * @package           Sptable
 *
 * @wordpress-plugin
 * Plugin Name:       Simple Product Table for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/simple-product-table-for-woocommerce/
 * Description:       Display WooCommerce products in a responsive, searchable and sortable table with a built-in add-to-cart order form.
 * Version:           1.2.1
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Bluegamediversion
 * Author URI:        https://profiles.wordpress.org/bluegamediversion/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       simple-product-table-for-woocommerce
 * Domain Path:       /src/languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0.0
 * WC tested up to:   11.0
 */
// If this file is called directly, abort.
if ( !defined( 'WPINC' ) ) {
    die;
}
/**
 * Current plugin version. Use SemVer - https://semver.org
 */
define( 'SPTABLE_VERSION', '1.2.1' );
define( 'SPTABLE_FILE', __FILE__ );
define( 'SPTABLE_PATH', plugin_dir_path( __FILE__ ) );
define( 'SPTABLE_URL', plugin_dir_url( __FILE__ ) );
/**
 * Product table CPT slug.
 */
define( 'SPTABLE_CPT_PROD_TABLE', 'spt_product_table' );
/**
 * Product list CPT slug.
 */
define( 'SPTABLE_CPT_PROD_LIST', 'spt_product_list' );
/**
 * Post meta key for table configuration.
 */
define( 'SPTABLE_TABLE_CONFIG', 'spt_table_config' );
/**
 * Composer autoloader. Registers the plugin's PSR-4 classes (SimpleProductTable\*),
 * the namespaced helper functions (src/Support/functions.php) and the Freemius SDK
 * (vendor/freemius/wordpress-sdk/start.php) via Composer's "files" autoload.
 *
 * Bail with an admin notice rather than white-screening if dependencies were not
 * installed (someone cloned the repo without running "composer install").
 */
if ( !file_exists( SPTABLE_PATH . 'vendor/autoload.php' ) ) {
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'Simple Product Table for WooCommerce: dependencies are missing. Please contact the plugin support at bluegamediversion@gmail.com', 'simple-product-table-for-woocommerce' );
        echo '</p></div>';
    } );
    return;
}
require_once SPTABLE_PATH . 'vendor/autoload.php';
if ( !function_exists( 'sptable_fs' ) ) {
    /**
     * Single Freemius SDK instance for the plugin.
     *
     * Free build only: it reports usage statistics after the site administrator
     * has opted in, and nothing else. The id and key come from the Freemius dashboard.
     *
     * @return Freemius|null
     */
    function sptable_fs() {
        global $sptable_fs;
        if ( isset( $sptable_fs ) ) {
            return $sptable_fs;
        }
        // Guard the call so a stripped vendor folder cannot fatal-error the whole site.
        if ( !function_exists( 'fs_dynamic_init' ) ) {
            $sptable_fs = null;
            return $sptable_fs;
        }
        $sptable_fs = fs_dynamic_init( array(
            'id'               => '37715',
            'slug'             => 'simple-product-table-for-woocommerce',
            'type'             => 'plugin',
            'public_key'       => 'pk_e729457f32b4201e0a93ccef3b6d6',
            'is_premium'       => false,
            'has_addons'       => false,
            'has_paid_plans'   => false,
            'is_org_compliant' => true,
            'menu'             => array(
                'slug'       => 'edit.php?post_type=' . SPTABLE_CPT_PROD_TABLE,
                'account'    => false,
                'support'    => false,
                'first-path' => 'edit.php?post_type=' . SPTABLE_CPT_PROD_TABLE,
            ),
            'is_live'          => true,
        ) );
        return $sptable_fs;
    }

    // Boot Freemius as early as possible, then let other code hook in.
    sptable_fs();
    do_action( 'sptable_fs_loaded' );
}
register_activation_hook( __FILE__, array(\SimpleProductTable\Activator::class, 'activate') );
register_deactivation_hook( __FILE__, array(\SimpleProductTable\Deactivator::class, 'deactivate') );
// Freemius runs the cleanup once per site on multisite installs; without it,
// fall back to the standard WordPress uninstall hook.
if ( sptable_fs() ) {
    sptable_fs()->add_action( 'after_uninstall', array(\SimpleProductTable\Uninstaller::class, 'run') );
} else {
    register_uninstall_hook( __FILE__, array(\SimpleProductTable\Uninstaller::class, 'run') );
}
/**
 * Display an admin notice when WooCommerce is not active.
 *
 * @since 1.1.0
 */
function sptable_missing_woocommerce_notice() {
    echo '<div class="notice notice-error"><p>';
    echo esc_html__( 'Simple Product Table requires WooCommerce to be installed and active.', 'simple-product-table-for-woocommerce' );
    echo '</p></div>';
}

/**
 * Bootstrap on plugins_loaded so WooCommerce is available, and bail with a
 * notice rather than fatally erroring when WooCommerce is absent.
 *
 * @since 1.0.0
 */
function sptable_run() {
    if ( !class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', 'sptable_missing_woocommerce_notice' );
        return;
    }
    $plugin = new \SimpleProductTable\Plugin();
    $plugin->run();
}

add_action( 'plugins_loaded', 'sptable_run' );
/**
 * Declare HPOS compatibility: this plugin only reads products and uses the cart.
 */
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );
/**
 * Add a "Settings" shortcut on the Plugins screen, next to Deactivate.
 *
 * @param array $links Existing action links.
 * @return array
 */
function sptable_plugin_action_links(  $links  ) {
    $settings_url = admin_url( 'edit.php?post_type=' . SPTABLE_CPT_PROD_TABLE . '&page=sptable-settings' );
    $settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'simple-product-table-for-woocommerce' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'sptable_plugin_action_links' );
/**
 * Send the user to the Product Tables screen once, right after activation.
 */
function sptable_maybe_activation_redirect() {
    if ( !get_transient( 'sptable_activation_redirect' ) ) {
        return;
    }
    delete_transient( 'sptable_activation_redirect' );
    // Skip bulk activation and the network admin so we never hijack those flows.
    if ( isset( $_GET['activate-multi'] ) || is_network_admin() ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }
    wp_safe_redirect( admin_url( 'edit.php?post_type=' . SPTABLE_CPT_PROD_TABLE ) );
    exit;
}

add_action( 'admin_init', 'sptable_maybe_activation_redirect' );