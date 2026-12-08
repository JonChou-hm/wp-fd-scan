<?php

/**
 * AD HOC Sync for Cassa in Cloud for WooCommerce
 *
 * @author AD HOC SRL
 * @copyright 2026 AD HOC SRL
 *
 * @wordpress-plugin
 * Plugin Name: AD HOC Sync for Cassa in Cloud for WooCommerce
 * Plugin URI: https://adhocweb.it/ad-hoc-sync-for-cassa-in-cloud-with-woocommerce
 * Description: Keeps products, prices and stock levels in sync between Cassa in Cloud and WooCommerce.
 * Version: 3.3.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 10.7
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Author: AD HOC SRL
 * Author URI: https://adhocweb.it
 * Text Domain: ad-hoc-sync-for-cassa-in-cloud-with-woocommerce
 */

defined('ABSPATH') || exit;

define('CASSASYNC_VERSION', '3.3.1');
define('CASSASYNC_FILE', __FILE__);
define('CASSASYNC_DIR', plugin_dir_path(__FILE__));
define('CASSASYNC_URL', plugin_dir_url(__FILE__));

// Parametri operativi.
define('CASSASYNC_LIMIT', 10000);                 // elementi elaborati per esecuzione
define('CASSASYNC_TEMPO_LIMITE', 180);            // secondi per esecuzione
define('CASSASYNC_CACHE_IMPORT_TTL', 18000);      // 5 ore

require_once CASSASYNC_DIR . 'includes/class-cassasync-storage.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-logger.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-cache.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-settings.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-features.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-stop.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-health.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-cron.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-installer.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-matcher.php';
require_once CASSASYNC_DIR . 'lib/cic-api.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-product-writer.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-importer.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-preview.php';
require_once CASSASYNC_DIR . 'includes/class-cassasync-environment.php';

register_activation_hook(__FILE__, ['CassaSync_Installer', 'activate']);
register_deactivation_hook(__FILE__, ['CassaSync_Installer', 'deactivate']);

// Compatibilita' con gli ordini ad alte prestazioni (HPOS).
add_action('before_woocommerce_init', static function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', static function () {
            echo '<div class="notice notice-error"><p><strong>AD HOC Sync for Cassa in Cloud for WooCommerce</strong> ' . esc_html__('richiede WooCommerce attivo.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') . '</p></div>';
        });
        return;
    }

    CassaSync_Installer::maybe_upgrade();

    CassaSync_Cron::init();

    if (defined('WP_CLI') && WP_CLI) {
        require_once CASSASYNC_DIR . 'includes/class-cassasync-cli.php';
        WP_CLI::add_command('cassasync', 'CassaSync_CLI');
    }

    if (is_admin()) {
        require_once CASSASYNC_DIR . 'admin/class-cassasync-admin.php';
        CassaSync_Admin::init();
    }

    // Punto di aggancio per i plugin che estendono AD HOC Sync for Cassa in Cloud for WooCommerce.
    do_action('cassasync_loaded');
}, 20);
