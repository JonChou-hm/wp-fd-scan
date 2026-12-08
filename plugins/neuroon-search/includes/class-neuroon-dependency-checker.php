<?php
/**
 * Dependency Checker for Neuroon Search Plugin.
 *
 * Handles WooCommerce dependency detection and provides safe wrappers
 * for WooCommerce functions that gracefully degrade when WooCommerce
 * is not available.
 *
 * @package    Neuroon_Search
 * @subpackage Neuroon_Search/includes
 * @author     Neuroon <support@neuroon.ai>
 * @license    GPL-2.0-or-later
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Neuroon_Dependency_Checker
 *
 * Manages plugin dependencies, specifically WooCommerce detection.
 * Uses lazy-loading with caching to minimize performance impact.
 *
 * Features:
 * - WooCommerce availability detection with caching
 * - Safe wrappers for WooCommerce functions
 * - Admin notices for missing dependencies
 * - Delayed dependency checking for proper plugin load order
 */
class Neuroon_Dependency_Checker
{

    /**
     * Cached WooCommerce active status.
     *
     * Null indicates the status has not been checked yet.
     * This prevents repeated expensive class_exists() checks.
     *
     * @var bool|null
     */
    private static $woocommerce_active = null;

    /**
     * Flag indicating whether the 'plugins_loaded' hook has fired.
     *
     * Before this hook fires, we cannot reliably detect other plugins,
     * so we return optimistic values to avoid false negatives.
     *
     * @var bool
     */
    private static $plugins_loaded = false;

    /**
     * Initialize the dependency checker.
     *
     * Registers the plugins_loaded hook to detect when it's safe
     * to perform dependency checks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('plugins_loaded', array(__CLASS__, 'on_plugins_loaded'), 1);
    }

    /**
     * Callback for 'plugins_loaded' action.
     *
     * Marks that all plugins are now loaded and resets the cache
     * to force a fresh dependency check.
     *
     * @internal Used as WordPress action callback.
     * @return void
     */
    public static function on_plugins_loaded()
    {
        self::$plugins_loaded = true;
        self::$woocommerce_active = null;
    }

    /**
     * Check if WooCommerce is active.
     *
     * Uses lazy-loading with caching for performance. Before 'plugins_loaded'
     * fires, returns true to avoid false negatives during early plugin loading.
     *
     * Detection methods:
     * 1. Checks if WooCommerce class exists
     * 2. Checks if wc_get_product function exists (fallback)
     *
     * @return bool True if WooCommerce is active, false otherwise.
     */
    public static function is_woocommerce_active()
    {
        if (!self::$plugins_loaded) {
            return true;
        }

        if (self::$woocommerce_active === null) {
            self::$woocommerce_active = class_exists('WooCommerce') || function_exists('wc_get_product');
        }
        return self::$woocommerce_active;
    }

    /**
     * Reset the WooCommerce active status cache.
     *
     * Useful for unit testing or when plugin activation state changes.
     *
     * @return void
     */
    public static function reset_cache()
    {
        self::$woocommerce_active = null;
    }

    /**
     * Check all plugin dependencies and display admin notices if missing.
     *
     * If called before 'plugins_loaded', schedules a delayed check via admin_init.
     * Currently checks for:
     * - WooCommerce (required for product sync features)
     *
     * @return bool True if all dependencies are met, false otherwise.
     */
    public static function check_dependencies()
    {
        if (!self::$plugins_loaded) {
            add_action('admin_init', array(__CLASS__, 'check_dependencies_delayed'));
            add_action('admin_notices', array(__CLASS__, 'maybe_woocommerce_missing_notice'));
            return true;
        }

        if (!self::is_woocommerce_active()) {
            add_action('admin_notices', array(__CLASS__, 'woocommerce_missing_notice'));
            return false;
        }
        return true;
    }

    public static function maybe_woocommerce_missing_notice()
    {
        if (!self::is_woocommerce_active()) {
            self::woocommerce_missing_notice();
        }
    }

    /**
     * Delayed dependency check callback.
     *
     * Called via admin_init when the initial check was too early.
     * Registers admin notices for any missing dependencies.
     *
     * @internal Used as WordPress action callback.
     * @return void
     */
    public static function check_dependencies_delayed()
    {
        if (!self::is_woocommerce_active()) {
            add_action('admin_notices', array(__CLASS__, 'woocommerce_missing_notice'));
        }
    }

    /**
     * Display admin notice when WooCommerce is not active.
     *
     * Shows a warning notice in the WordPress admin area informing
     * the user that product sync features are disabled.
     *
     * @internal Used as WordPress action callback for admin_notices.
     * @return void
     */
    public static function woocommerce_missing_notice()
    {
        $screen = get_current_screen();
        if (!$screen) {
            return;
        }

        ?>
        <div class="notice notice-warning is-dismissible neuroon-notice-v2 neuroon-notice-v2--warning">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
            <div class="neuroon-notice-v2-content">
                <p>
                    <strong><?php esc_html_e('Neuroon Search:', 'neuroon-search'); ?></strong>
                    <?php esc_html_e('WooCommerce is not active. Product synchronization features are disabled. Activate WooCommerce to sync your products.', 'neuroon-search'); ?>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Safe wrapper for wc_get_product().
     *
     * Returns null instead of throwing an error if WooCommerce is not active.
     * Use this instead of calling wc_get_product() directly to avoid
     * fatal errors when WooCommerce is deactivated.
     *
     * @param int|WC_Product $product_id Product ID or WC_Product object.
     * @return WC_Product|null WC_Product object on success, null if WooCommerce
     *                         is not active or product not found.
     */
    public static function safe_wc_get_product($product_id)
    {
        if (!self::is_woocommerce_active()) {
            return null;
        }
        return wc_get_product($product_id);
    }

    /**
     * Safe wrapper for wc_get_products().
     *
     * Returns an empty array instead of throwing an error if WooCommerce
     * is not active. Use this instead of calling wc_get_products() directly.
     *
     * @param array $args Query arguments for wc_get_products().
     *                    See WC_Product_Query for available options.
     * @return WC_Product[] Array of WC_Product objects, empty array if
     *                      WooCommerce is not active.
     */
    public static function safe_wc_get_products($args = array())
    {
        if (!self::is_woocommerce_active()) {
            return array();
        }
        return wc_get_products($args);
    }
}
