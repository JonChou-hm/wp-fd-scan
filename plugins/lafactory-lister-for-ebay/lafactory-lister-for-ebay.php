<?php
/**
 * Plugin Name: LaFactory Lister for eBay
 * Plugin URI:  https://lafactory.com/produits/lafactory-marketplace-lister-woocommerce/
 * Description: Synchronize WooCommerce products and orders with eBay - export, import, auto-sync.
 * Version:     1.112.63
 * Author:      LaFactory
 * Author URI:  https://lafactory.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lafactory-lister-for-ebay
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Requires at least: 6.2
 * WC requires at least: 5.0
 * WC tested up to: 11.1
 *
 */

defined('ABSPATH') || exit;

/*
Bootstrap of the plugin: constants, includes, hooks.

The v2 screens (dashboard, listings, orders, messages, import/export, settings,
command palette) each live in their own class
under includes/v2/ and self-gate on a feature flag, all off by default. When a
flag is off, that class enqueues no asset and registers no REST route, and the
matching legacy view under includes/Admin/views/ keeps rendering. Every legacy
view carries a short early-return guard towards its v2 counterpart.
*/
define('LFLISTER_VERSION', '1.112.63');
define('LFLISTER_FILE',       __FILE__);
define('LFLISTER_DIR',        plugin_dir_path(__FILE__));
define('LFLISTER_URL',        plugin_dir_url(__FILE__));
define('LFLISTER_BASENAME',   plugin_basename(__FILE__));

// HTTP status of an AJAX or REST answer when eBay refused or could not be
// reached. Never 502 or 504: Cloudflare, and proxies built the same way, replace
// an origin 502/504 with their own HTML error page, so the JSON body that says
// WHY eBay refused never reaches the browser. 424 Failed Dependency keeps its
// body through the CDN.
define('LFLISTER_HTTP_UPSTREAM_FAILED', 424);



// Constants - eBay API
define('LFLISTER_API_VERSION',      '967');
define('LFLISTER_SANDBOX_URL',      'https://api.sandbox.ebay.com/ws/api.dll');
define('LFLISTER_PRODUCTION_URL',   'https://api.ebay.com/ws/api.dll');

// eBay App Credentials (platform-app model)
defined('LFLISTER_APP_DEV_ID') || define('LFLISTER_APP_DEV_ID', (string) (getenv('LFLISTER_APP_DEV_ID') ?: ''));
defined('LFLISTER_APP_ID') || define('LFLISTER_APP_ID', (string) (getenv('LFLISTER_APP_ID') ?: ''));
defined('LFLISTER_APP_CERT_ID') || define('LFLISTER_APP_CERT_ID', (string) (getenv('LFLISTER_APP_CERT_ID') ?: ''));
defined('LFLISTER_APP_RU_NAME') || define('LFLISTER_APP_RU_NAME', (string) (getenv('LFLISTER_APP_RU_NAME') ?: ''));
defined('LFLISTER_SANDBOX_DEV_ID') || define('LFLISTER_SANDBOX_DEV_ID', (string) (getenv('LFLISTER_SANDBOX_DEV_ID') ?: ''));
defined('LFLISTER_SANDBOX_APP_ID') || define('LFLISTER_SANDBOX_APP_ID', (string) (getenv('LFLISTER_SANDBOX_APP_ID') ?: ''));
defined('LFLISTER_SANDBOX_CERT_ID') || define('LFLISTER_SANDBOX_CERT_ID', (string) (getenv('LFLISTER_SANDBOX_CERT_ID') ?: ''));
defined('LFLISTER_SANDBOX_RU_NAME') || define('LFLISTER_SANDBOX_RU_NAME', (string) (getenv('LFLISTER_SANDBOX_RU_NAME') ?: ''));


// Token broker on lafactory.com. A site that holds no eBay application secret
// of its own mints its eBay tokens here. The secret never ships, so this URL
// is the only thing such a site needs.
defined('LFLISTER_OAUTH_BROKER_URL') || define('LFLISTER_OAUTH_BROKER_URL', (string) (getenv('LFLISTER_OAUTH_BROKER_URL') ?: 'https://lafactory.com/ebay-oauth-relay.php'));

// Cache periods
define('LFLISTER_CACHE_CATEGORIES',     24 * 3600);
define('LFLISTER_CACHE_SITES',          7 * 24 * 3600);
define('LFLISTER_CACHE_SHIPPINGS',      24 * 3600);

/**
 * Write one diagnostic line, and only when the site owner asked for a log.
 *
 * An installed plugin writes nothing to its host's log on its own, so every
 * log line of this plugin goes through this gate.
 *
 * The switch is WordPress's own, not one of ours. A merchant who sets
 * WP_DEBUG and WP_DEBUG_LOG has asked for plugin diagnostics, in the documented
 * way, and can turn them off the same way. Inventing a private constant would
 * mean one more thing to know about, and one more thing left on by accident.
 *
 * Never pass an API payload, an order, a buyer name or address, or a token:
 * a log file is read by whoever can read the filesystem. Pass the shape of the
 * failure, not its contents.
 */
function lflister_log(string $message): void
{
    if (!defined('WP_DEBUG') || !WP_DEBUG) {
        return;
    }
    if (!defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG) {
        return;
    }
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the single writer of this plugin, and the two guards above are WP_DEBUG and WP_DEBUG_LOG: nothing is written unless the site owner asked for it.
    error_log($message);
}

/**
 * Run the script of one admin view block, assets/js/views/<id>.js.
 *
 * The file defines window.lflisterViews[id] as a function of one argument; this
 * enqueues it in the footer and adds one call carrying the PHP values of the
 * view, encoded by wp_json_encode(). A view that renders the same block twice
 * adds two calls with their own values. jQuery is a dependency because most
 * blocks use it, and the plugin bundle when it is registered on the screen.
 */
function lflister_view_script(string $id, array $data = []): void
{
    $id = sanitize_key($id);
    $handle = 'lflister-view-' . $id;
    if (!wp_script_is($handle, 'registered')) {
        $deps = ['jquery'];
        if (wp_script_is('lflister-admin', 'registered')) {
            $deps[] = 'lflister-admin';
        }
        wp_register_script($handle, LFLISTER_URL . 'assets/js/views/' . $id . '.js', $deps, LFLISTER_VERSION, true);
    }
    wp_enqueue_script($handle);
    wp_add_inline_script($handle, 'window.lflisterViews[' . wp_json_encode($id) . '](' . wp_json_encode($data) . ');');
}

/**
 * The characters esc_js() put in a JavaScript string, as a plain value for
 * wp_json_encode(): HTML special characters stay entities, apostrophes stay
 * apostrophes, carriage returns go.
 */
function lflister_js_text($text): string
{
    $safe = htmlspecialchars(wp_check_invalid_utf8((string) $text), ENT_COMPAT, 'UTF-8', false);
    $safe = preg_replace('/&#(x)?0*(?(1)27|39);?/i', "'", stripslashes($safe));
    return str_replace("\r", '', (string) $safe);
}

// Listing types
define('LFLISTER_LISTING_FIXED',        'FixedPriceItem');
define('LFLISTER_LISTING_AUCTION',      'Chinese');

// Status codes
define('LFLISTER_STATUS_ACTIVE',        1);
define('LFLISTER_STATUS_ENDED',         2);
define('LFLISTER_STATUS_PENDING',       3);
define('LFLISTER_STATUS_ERROR',         4);

// Price rounding modes
define('LFLISTER_ROUND_NONE',           'none');
define('LFLISTER_ROUND_UP_CENT',        'up_cent');
define('LFLISTER_ROUND_UP_99',          'up_99');
define('LFLISTER_ROUND_FLOOR',          'floor');
define('LFLISTER_ROUND_CEIL',           'ceil');
define('LFLISTER_ROUND_NEAREST',        'nearest');

// Max images per listing
define('LFLISTER_MAX_IMAGES',           12);

// Cron intervals (seconds)
define('LFLISTER_CRON_30MIN',           30 * 60);
define('LFLISTER_CRON_1H',              60 * 60);
define('LFLISTER_CRON_2H',              2 * 60 * 60);
define('LFLISTER_CRON_4H',              4 * 60 * 60);
define('LFLISTER_CRON_6H',              6 * 60 * 60);
define('LFLISTER_CRON_12H',             12 * 60 * 60);
define('LFLISTER_CRON_DAILY',           24 * 60 * 60);

// Site currencies
define('LFLISTER_SITE_CURRENCIES', [
    0   => 'USD', 2   => 'CAD', 3   => 'GBP', 15  => 'AUD',
    16  => 'EUR', 23  => 'EUR', 71  => 'EUR', 77  => 'EUR',
    100 => 'USD', 101 => 'EUR', 123 => 'EUR', 146 => 'EUR',
    186 => 'EUR', 193 => 'CHF', 201 => 'HKD', 203 => 'INR',
    205 => 'EUR', 207 => 'MYR', 210 => 'CAD', 211 => 'PHP',
    212 => 'PLN', 216 => 'SGD',
]);

/**
 * Main plugin class - singleton.
 */
final class LFLISTER_Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->includes();
        self::migrate_defined_credentials();
        $this->init_hooks();
    }

    private function includes(): void
    {
        require_once LFLISTER_DIR . 'includes/Api/ApiException.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-error-dict.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-free-promo.php';
        // Before LFLISTER_DB, which uses it to timestamp.
        require_once LFLISTER_DIR . 'includes/class-lflister-time.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-db.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-settings.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-oauth.php';
        require_once LFLISTER_DIR . 'includes/Api/ApiClient.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-pricing.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-categories.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-shipping.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-templates.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-export.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-lineage.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-import.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-sync.php';
        // After LFLISTER_Sync, from which it borrows SQL_TRUE_ERROR
        // to classify failed runs exactly like the Sync Logs page.
        require_once LFLISTER_DIR . 'includes/class-lflister-notifications.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-ajax.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-tools.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-hooks.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-policies.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-orders.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-messages.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-inventory.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-advanced.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-wplister-migrator.php';

        // Frontend product badge and Buy on eBay button.
        require_once LFLISTER_DIR . 'includes/class-lflister-frontend.php';
        // Quick edit and bulk actions on the WC product list.
        require_once LFLISTER_DIR . 'includes/class-lflister-wc-product-list.php';
        // Transactions log.
        require_once LFLISTER_DIR . 'includes/class-lflister-transactions.php';
        // Product edit metabox with the eBay listing history.
        require_once LFLISTER_DIR . 'includes/class-lflister-product-metabox.php';
        // Background inventory check (12h cron).
        require_once LFLISTER_DIR . 'includes/class-lflister-bg-inventory.php';
        // Multisite network admin (no-op on single-site).
        require_once LFLISTER_DIR . 'includes/class-lflister-network.php';

        // Foundations: capabilities, feature flags, errors, preferences and
        // the REST scaffold. Every feature flag is off by default.
        require_once LFLISTER_DIR . 'includes/class-lflister-capabilities.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-feature-flags.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-error.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-prefs.php';
        require_once LFLISTER_DIR . 'includes/class-lflister-rest.php';


        // Onboarding v2: no flag, it self-gates on the per-user lflister_onboarding_done meta.
        require_once LFLISTER_DIR . 'includes/v2/class-lflister-onboarding-v2.php';


        // Settings v2: the sync and personalization writers the onboarding wizard uses.
        require_once LFLISTER_DIR . 'includes/v2/class-lflister-settings-v2.php';



        if (is_admin()) {
            require_once LFLISTER_DIR . 'includes/Admin/class-lflister-view-args.php';
            require_once LFLISTER_DIR . 'includes/Admin/class-lflister-admin.php';
        }
    }

    private function init_hooks(): void
    {
        // Activation/deactivation hooks are registered at file load time (bottom of file)

        add_action('init', [$this, 'register_cron_schedules']);
        add_action('admin_notices', [$this, 'render_credentials_notice']);
        add_filter('upgrader_pre_install', [$this, 'migrate_credentials_before_plugin_update'], 5, 2);

        // WooCommerce hooks
        add_action('woocommerce_product_set_stock', [LFLISTER_Hooks::class, 'on_stock_change']);
        add_action('woocommerce_variation_set_stock', [LFLISTER_Hooks::class, 'on_stock_change']);
        // A product that does not manage stock only fires the status hooks
        // when it is marked out of stock.
        add_action('woocommerce_product_set_stock_status', [LFLISTER_Hooks::class, 'on_stock_status_change'], 10, 3);
        add_action('woocommerce_variation_set_stock_status', [LFLISTER_Hooks::class, 'on_stock_status_change'], 10, 3);
        add_action('woocommerce_update_product', [LFLISTER_Hooks::class, 'on_product_save'], 20);
        add_action('before_delete_post', [LFLISTER_Hooks::class, 'on_product_delete']);
        add_action('wp_trash_post', [LFLISTER_Hooks::class, 'on_product_trash']);
        // A stock push refused because the account lock was held elsewhere is
        // retried through this event.
        add_action('lflister_retry_stock_push', [LFLISTER_Hooks::class, 'retry_stock_push'], 10, 2);

        // Cron
        add_action('lflister_cron_sync', [LFLISTER_Sync::class, 'cron_sync']);
        add_action('lflister_token_refresh_cron', [LFLISTER_OAuth::class, 'refresh_all_due_tokens']);
        // Template trash purge. Daily and independent of the sync cron, which
        // can be 'disabled': a trash must empty itself even for a merchant who
        // synchronises by hand.
        add_action('lflister_template_trash_cron', [LFLISTER_Templates::class, 'cron_purge_trash']);
        // `lflister_api_log` takes a row on every eBay call. Its retention purge is
        // daily and independent of the sync cron, which can be 'disabled': a
        // journal must purge itself even for a merchant who synchronises by hand.
        add_action('lflister_api_log_cron', [LFLISTER_Tools::class, 'cron_purge_api_log']);
        // The initial sample import of the onboarding wizard (step 4) runs in
        // the background: a GetSellerList followed by one GetItem per listing
        // has no business being in the merchant's own request.
        add_action(LFLISTER_Onboarding_V2::SAMPLE_HOOK, [LFLISTER_Onboarding_V2::class, 'run_sample_import']);
        add_filter('cron_schedules', [$this, 'add_cron_intervals']);
        // Nothing is SCHEDULED here: this method runs on `plugins_loaded`, and
        // `wp_schedule_event()` asks `wp_get_schedules()`, which runs the
        // filter above, which translates. Translating before `init` is what
        // WordPress 6.7 reports as `_load_textdomain_just_in_time`, and it did
        // so on the first activation of a virgin install, in the merchant's own
        // admin. The three events moved to `register_cron_schedules()`, on
        // `init`, next to the fourth one that was already there.

        // AJAX
        LFLISTER_Ajax::register();


        // Frontend badge on the product page and the catalog loop.
        LFLISTER_Frontend::init();

        // Integration with the WC product list: a column, quick edit and bulk actions.
        if (is_admin()) {
            LFLISTER_WC_Product_List::init();
            // Product metabox with the eBay listing history.
            LFLISTER_Product_Metabox::init();
        }
        // Background inventory check (always on, runs in WP-Cron).
        LFLISTER_BG_Inventory::init();

        // The parent menu is registered before any submenu that hangs from it:
        // otherwise WordPress renders the raw slug instead of admin.php?page=...,
        // and the click lands on a 404.
        if (is_admin()) {
            LFLISTER_View_Args::init();
            LFLISTER_Admin::init();
        }


        // Multisite network admin (no-op on single-site).
        LFLISTER_Network::init();

        // Capabilities installer and REST scaffold.
        LFLISTER_Capabilities::init();
        LFLISTER_REST::init();


        // Onboarding v2: self-gates on per-user state.
        LFLISTER_Onboarding_V2::init();



        // HPOS compatibility
        add_action('before_woocommerce_init', function () {
            if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', LFLISTER_FILE, true);
            }
        });
    }


    public function register_cron_schedules(): void
    {
        // The schedule name comes from LFLISTER_Settings: 'lflister_' . $interval would
        // name `lflister_15m` for the 15m cadence, a schedule that does not exist.
        $schedule = LFLISTER_Settings::cron_schedule_for_interval(get_option('lflister_sync_interval', 'disabled'));
        if ($schedule !== '' && !wp_next_scheduled('lflister_cron_sync')) {
            wp_schedule_event(time(), $schedule, 'lflister_cron_sync');
        }

        if (!wp_next_scheduled('lflister_template_trash_cron')) {
            wp_schedule_event(time() + 900, 'daily', 'lflister_template_trash_cron');
        }

        if (!wp_next_scheduled('lflister_api_log_cron')) {
            wp_schedule_event(time() + 1800, 'daily', 'lflister_api_log_cron');
        }

        // Hourly OAuth refresh - keeps access_tokens alive via refresh_token
        // without needing to reconnect every 2h.
        if (!wp_next_scheduled('lflister_token_refresh_cron')) {
            wp_schedule_event(time() + 300, 'hourly', 'lflister_token_refresh_cron');
        }
    }

    public function add_cron_intervals(array $schedules): array
    {
        // `cron_schedules` is asked by anything that schedules or lists an
        // event, including WordPress itself before `init` (wp-cron.php, an
        // activation). Translating there is reported as
        // `_load_textdomain_just_in_time` and writes a PHP notice into the
        // merchant's debug.log. These labels are only ever READ from an admin
        // screen, long after `init`, so the English literal before `init`
        // costs nothing and the translation still lands where it shows.
        // The literals are repeated rather than passed through a variable:
        // `__($var)` is invisible to the string extractor, and the seven labels
        // would silently leave the .pot on the next merge.
        if (!did_action('init')) {
            return array_merge($schedules, [
                'lflister_30min' => ['interval' => LFLISTER_CRON_30MIN, 'display' => 'Every 30 minutes'],
                'lflister_1h'    => ['interval' => LFLISTER_CRON_1H,    'display' => 'Every hour'],
                'lflister_2h'    => ['interval' => LFLISTER_CRON_2H,    'display' => 'Every 2 hours'],
                'lflister_4h'    => ['interval' => LFLISTER_CRON_4H,    'display' => 'Every 4 hours'],
                'lflister_6h'    => ['interval' => LFLISTER_CRON_6H,    'display' => 'Every 6 hours'],
                'lflister_12h'   => ['interval' => LFLISTER_CRON_12H,   'display' => 'Every 12 hours'],
                'lflister_daily' => ['interval' => LFLISTER_CRON_DAILY, 'display' => 'Daily'],
            ]);
        }

        $intervals = [
            'lflister_30min' => ['interval' => LFLISTER_CRON_30MIN, 'display' => __('Every 30 minutes', 'lafactory-lister-for-ebay')],
            'lflister_1h'    => ['interval' => LFLISTER_CRON_1H,    'display' => __('Every hour', 'lafactory-lister-for-ebay')],
            'lflister_2h'    => ['interval' => LFLISTER_CRON_2H,    'display' => __('Every 2 hours', 'lafactory-lister-for-ebay')],
            'lflister_4h'    => ['interval' => LFLISTER_CRON_4H,    'display' => __('Every 4 hours', 'lafactory-lister-for-ebay')],
            'lflister_6h'    => ['interval' => LFLISTER_CRON_6H,    'display' => __('Every 6 hours', 'lafactory-lister-for-ebay')],
            'lflister_12h'   => ['interval' => LFLISTER_CRON_12H,   'display' => __('Every 12 hours', 'lafactory-lister-for-ebay')],
            'lflister_daily'  => ['interval' => LFLISTER_CRON_DAILY, 'display' => __('Daily', 'lafactory-lister-for-ebay')],
        ];

        return array_merge($schedules, $intervals);
    }

    /**
     * Get a plugin option with fallback.
     */
    public static function option(string $key, $default = '')
    {
        return get_option('lflister_' . $key, $default);
    }

    /**
     * Check if sandbox mode is active.
     */
    public static function is_sandbox(): bool
    {
        return get_option('lflister_listing_mode', 'S') !== 'P';
    }

    /** Return an option unless it is empty, then use the environment fallback. */
    private static function credential_option(string $option, string $fallback = ''): string
    {
        $configured = trim((string)get_option($option, ''));
        return $configured !== '' ? $configured : trim($fallback);
    }

    /**
     * Resolve one explicit eBay application environment.
     *
     * Passing null preserves the legacy global-mode callers. Account-bound
     * callers must pass their account environment so Sandbox and Production
     * accounts can coexist without sharing the wrong application keys.
     */
    public static function get_credentials(?bool $sandbox = null): array
    {
        if ($sandbox === null) {
            $sandbox = self::is_sandbox();
        }

        return [
            'dev_id'  => $sandbox
                ? self::credential_option('lflister_sandbox_dev_id', LFLISTER_SANDBOX_DEV_ID)
                : self::credential_option('lflister_dev_id', LFLISTER_APP_DEV_ID),
            'app_id'  => $sandbox
                ? self::credential_option('lflister_sandbox_app_id', LFLISTER_SANDBOX_APP_ID)
                : self::credential_option('lflister_app_id', LFLISTER_APP_ID),
            'cert_id' => $sandbox
                ? self::credential_option('lflister_sandbox_cert_id', LFLISTER_SANDBOX_CERT_ID)
                : self::credential_option('lflister_cert_id', LFLISTER_APP_CERT_ID),
            'ru_name' => $sandbox
                ? self::credential_option('lflister_sandbox_ru_name', LFLISTER_SANDBOX_RU_NAME)
                : self::credential_option('lflister_ru_name', LFLISTER_APP_RU_NAME),
            'sandbox' => $sandbox,
        ];
    }

    /**
     * Persist credentials supplied by wp-config.php or the process environment.
     * This is idempotent and never overwrites an administrator-saved value.
     */
    public static function migrate_defined_credentials(): void
    {
        $map = [
            'LFLISTER_APP_DEV_ID'           => 'lflister_dev_id',
            'LFLISTER_APP_ID'               => 'lflister_app_id',
            'LFLISTER_APP_CERT_ID'          => 'lflister_cert_id',
            'LFLISTER_SANDBOX_DEV_ID'       => 'lflister_sandbox_dev_id',
            'LFLISTER_SANDBOX_APP_ID'       => 'lflister_sandbox_app_id',
            'LFLISTER_SANDBOX_CERT_ID'      => 'lflister_sandbox_cert_id',
            'LFLISTER_APP_RU_NAME'          => 'lflister_ru_name',
            'LFLISTER_SANDBOX_RU_NAME'      => 'lflister_sandbox_ru_name',
        ];
        foreach ($map as $constant => $option) {
            if (trim((string)get_option($option, '')) !== '' || !defined($constant)) {
                continue;
            }
            $value = trim((string)constant($constant));
            if ($value !== '') {
                update_option($option, $value, false);
            }
        }
    }

    /**
     * Preserve environment-provided credentials before WordPress replaces this plugin.
     *
     * Runs before every native WordPress update of this plugin, so credentials
     * defined in wp-config.php or the environment are stored as options first.
     *
     * @param mixed $response
     * @param mixed $hook_extra
     * @return mixed
     */
    public function migrate_credentials_before_plugin_update($response, $hook_extra)
    {
        $hook_extra = is_array($hook_extra) ? $hook_extra : [];
        $target = isset($hook_extra['plugin']) ? (string)$hook_extra['plugin'] : '';
        $targets = isset($hook_extra['plugins']) && is_array($hook_extra['plugins'])
            ? array_map('strval', $hook_extra['plugins'])
            : [];
        if ($target === LFLISTER_BASENAME || in_array(LFLISTER_BASENAME, $targets, true)) {
            self::migrate_defined_credentials();
        }
        return $response;
    }

    /** Show a blocking, actionable notice instead of letting API calls fail later. */
    public function render_credentials_notice(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        // Only on this plugin's screens and on the Plugins list: a setup
        // reminder has no business on every other admin page of the site.
        $page   = class_exists('LFLISTER_View_Args') ? LFLISTER_View_Args::page() : '';
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $on_plugins_list = $screen && $screen->id === 'plugins';
        if (strpos($page, 'lflister-') !== 0 && !$on_plugins_list) {
            return;
        }

        $modes = [];
        if (class_exists('LFLISTER_OAuth')) {
            foreach ((array)LFLISTER_OAuth::get_accounts() as $account) {
                $modes[(string)($account['listing_mode'] ?? 'S') === 'P' ? 'P' : 'S'] = true;
            }
        }
        if (empty($modes)) {
            $modes[self::is_sandbox() ? 'S' : 'P'] = true;
        }

        // Two ways to connect, and this notice only concerns one of them.
        // With no eBay application secret saved, the site connects through the
        // LaFactory token broker in one click, and there is nothing to fill in.
        // Only a merchant who started entering their OWN developer keys can
        // have an incomplete set; the notice names what is missing, in eBay's
        // own words, and says how to go back to the one-click connection.
        $labels = [
            'dev_id'  => __('Dev ID', 'lafactory-lister-for-ebay'),
            'app_id'  => __('App ID', 'lafactory-lister-for-ebay'),
            'cert_id' => __('Cert ID', 'lafactory-lister-for-ebay'),
            'ru_name' => __('RuName', 'lafactory-lister-for-ebay'),
        ];
        $missing = [];
        foreach (array_keys($modes) as $mode) {
            $sandbox = $mode === 'S';
            if (class_exists('LFLISTER_OAuth') && method_exists('LFLISTER_OAuth', 'mints_through_broker')
                && LFLISTER_OAuth::mints_through_broker($sandbox)) {
                continue;
            }
            $credentials = self::get_credentials($sandbox);
            $gaps = [];
            // Without a RuName eBay has nowhere to send the seller back, so it
            // is as required as the three keys.
            foreach ($labels as $key => $label) {
                if (trim((string)$credentials[$key]) === '') {
                    $gaps[] = $label;
                }
            }
            if (!empty($gaps)) {
                $missing[] = sprintf(
                    /* translators: %1$s: "production" or "sandbox", %2$s: list of missing eBay key names */
                    __('%1$s: %2$s', 'lafactory-lister-for-ebay'),
                    $sandbox ? __('sandbox', 'lafactory-lister-for-ebay') : __('production', 'lafactory-lister-for-ebay'),
                    implode(', ', $gaps)
                );
            }
        }
        if (empty($missing)) {
            return;
        }

        $settings_tab = 'api';
        $url = admin_url('admin.php?page=lflister-settings&tab=' . $settings_tab);
        echo '<div class="notice notice-error"><p>';
        echo esc_html(sprintf(
            /* translators: %s: what is missing, per environment */
            __('Your own eBay developer keys are incomplete (%s). Complete them, or delete them all to use the one-click LaFactory connection instead.', 'lafactory-lister-for-ebay'),
            implode('; ', $missing)
        ));
        echo ' <a href="' . esc_url($url) . '">' . esc_html__('Open eBay keys', 'lafactory-lister-for-ebay') . '</a>';
        echo '</p></div>';
    }
}

// Activation/deactivation hooks must be registered at file load time.
//
// At activation time, `plugins_loaded` has already fired, so
// LFLISTER_Plugin::instance() has not run and nothing that includes() loads exists.
// Every class an activation callback reaches, directly or through the
// migrations, is therefore required here before its hook is registered.
// LFLISTER_DB::activate() -> run_migrations() -> migration 061 reads
// LFLISTER_Time::STAMPED.
require_once LFLISTER_DIR . 'includes/class-lflister-time.php';
require_once LFLISTER_DIR . 'includes/class-lflister-db.php';
// LFLISTER_DB::activate() -> LFLISTER_Settings::cron_schedule_for_interval().
require_once LFLISTER_DIR . 'includes/class-lflister-settings.php';
register_activation_hook(LFLISTER_FILE, [LFLISTER_DB::class, 'activate']);
// Run maybe_update() on every page load so migrations and seeds triggered by a
// version bump apply WITHOUT an explicit plugin re-activation. Idempotent: the
// version_compare guard makes it a no-op once the lflister_version option matches
// the LFLISTER_VERSION constant.
add_action('plugins_loaded', [LFLISTER_DB::class, 'maybe_update'], 5);
register_activation_hook(LFLISTER_FILE, function () {
    // Purge the policy cache transients on activation so the first render
    // fetches fresh data. A stale negative cache entry (60s TTL) from a previous
    // token could otherwise briefly mask a valid token.
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_lflister\\_polcache\\_%' OR option_name LIKE '\\_transient\\_timeout\\_lflister\\_polcache\\_%'");
    delete_transient('lflister_tools_diag_stats_v2');
    // Drop the retired v1 keys of the Tools stats cache, so an outdated payload
    // cannot be served and no orphan option is left behind in wp_options.
    delete_transient('lflister_tools_diag_stats_v1');
    delete_option('lflister_tools_diag_stats_v1_fallback');
});
register_deactivation_hook(LFLISTER_FILE, [LFLISTER_DB::class, 'deactivate']);

// Capabilities and feature flag defaults are installed on activation.
require_once LFLISTER_DIR . 'includes/class-lflister-capabilities.php';
require_once LFLISTER_DIR . 'includes/class-lflister-feature-flags.php';
register_activation_hook(__FILE__, ['LFLISTER_Capabilities', 'install_caps']);
register_activation_hook(__FILE__, ['LFLISTER_Feature_Flags', 'register_defaults']);

// LAST hook registered, therefore last executed. It sets `lflister_version` and
// `lflister_install_complete`, which mean "the activation went all the way
// through". When a hook fails, WordPress cancels the activation but keeps what
// is already in the database; a version written earlier would make
// maybe_update() treat a half-finished install as up to date.
register_activation_hook(LFLISTER_FILE, [LFLISTER_DB::class, 'mark_install_complete']);


// Check WooCommerce dependency
add_action('plugins_loaded', function () {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('LaFactory Lister requires WooCommerce to be installed and active.', 'lafactory-lister-for-ebay');
            echo '</p></div>';
        });
        return;
    }
    LFLISTER_Plugin::instance();
});
