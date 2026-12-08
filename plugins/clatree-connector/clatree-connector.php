<?php
/**
 * Plugin Name:       Clatree Checkout Monitoring for WooCommerce
 * Description:       Checkout, cart and payment monitoring for WooCommerce. Tells you the moment a customer cannot buy, and why.
 * Version:           2.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Clatree
 * Author URI:        https://clatree.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       clatree-connector
 */
if (!defined('ABSPATH')) {
    exit;
}

define('CLATREE_CONNECTOR_VERSION', '2.0.0');

define('CLATREE_PLUGIN_FILE', __FILE__);

define('CLATREE_ORDER_TEST_MARKER', 'CLATREE-CHECKOUT-TEST');
define('CLATREE_OPT_SITE_ID', 'clatree_site_id');
define('CLATREE_OPT_API_SECRET', 'clatree_api_secret');
define('CLATREE_OPT_EVENT_LOG', 'clatree_event_log');
define('CLATREE_OPT_DETECTED_LINKS', 'clatree_detected_links');
define('CLATREE_OPT_DETECTED_METHODS', 'clatree_detected_methods');
define('CLATREE_OPT_DETECTED_FIELDS', 'clatree_detected_fields');
define('CLATREE_OPT_REPORTED_VISIBILITY', 'clatree_reported_visibility');
define('CLATREE_TRANSIENT_BAKED_KEY_REFUSED', 'clatree_baked_key_refused');
define('CLATREE_OPT_LAST_KNOWN_VERSION', 'clatree_last_known_version');
define('CLATREE_OPT_MONITORING_IPS', 'clatree_monitoring_ips');
define('CLATREE_OPT_LAST_CONTACT', 'clatree_last_contact');
define('CLATREE_OPT_LAST_CRON_RUN', 'clatree_last_cron_run');

define('CLATREE_OPT_VERSION_SNAPSHOT', 'clatree_version_snapshot');

define('CLATREE_OPT_LAST_STUCK_IDS', 'clatree_last_stuck_ids');
define('CLATREE_OPT_LAST_TXN_REPORT', 'clatree_last_txn_report');
define('CLATREE_TXN_REPORT_MIN_GAP', 55 * MINUTE_IN_SECONDS);
define('CLATREE_ORDER_COUNT_SCAN_CAP', 10000);
define('CLATREE_OPT_ACTIVATION_REDIRECT', 'clatree_activation_redirect');
define('CLATREE_OPT_CONNECTION_NOTICE', 'clatree_connection_notice');
define('CLATREE_CRON_HOOK', 'clatree_hourly_integrity_scan');
define('CLATREE_TEST_ORDER_RECOVERY_HOOK', 'clatree_test_order_recovery');
define('CLATREE_TEST_ORDER_DELETE_HOOK', 'clatree_delete_test_order');
define('CLATREE_OPT_DELETED_TEST_ORDERS', 'clatree_deleted_test_orders');
define('CLATREE_OPT_TEST_IDENTITY_HASH', 'clatree_test_identity_hash');
define('CLATREE_MAX_DELETED_ORDER_ENTRIES', 50);
define('CLATREE_MAX_LOG_ENTRIES', 50);

require_once plugin_dir_path(__FILE__) . 'includes/config.php';

if (!defined('CLATREE_DASHBOARD_WEBHOOK_URL')) {
    define('CLATREE_DASHBOARD_WEBHOOK_URL', clatree_dashboard_base_url() . '/api/webhooks/connector');
}
if (!defined('CLATREE_DASHBOARD_VERIFY_URL')) {
    define('CLATREE_DASHBOARD_VERIFY_URL', clatree_dashboard_base_url() . '/api/connector/verify');
}

add_action('before_woocommerce_init', function () {
    if (!class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        return;
    }

    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
});

require_once plugin_dir_path(__FILE__) . 'includes/logs.php';

if (is_admin()) {
    require_once plugin_dir_path(__FILE__) . 'includes/admin.php';
}

require_once plugin_dir_path(__FILE__) . 'includes/test-gateway.php';
require_once plugin_dir_path(__FILE__) . 'includes/blocks-test-gateway.php';

register_activation_hook(__FILE__, 'clatree_on_activate');

function clatree_bundled_license_key() {
    $file = plugin_dir_path(__FILE__) . 'clatree-license.php';

    if (!is_readable($file)) {
        return '';
    }

    $contents = file_get_contents($file);

    if (!is_string($contents)) {
        return '';
    }

    if (preg_match('/clatree-license-key:\s*([A-Za-z0-9+\/=]{40,600})/', $contents, $matches)) {
        return $matches[1];
    }

    if (preg_match('/CLATREE_BAKED_LICENSE_KEY\W+([A-Za-z0-9+\/=]{40,600})/', $contents, $matches)) {
        return $matches[1];
    }

    return '';
}

function clatree_forget_bundled_license_key() {
    $file = plugin_dir_path(__FILE__) . 'clatree-license.php';

    if (file_exists($file)) {
        wp_delete_file($file);
    }
}

add_action('admin_init', 'clatree_maybe_connect_from_bundled_key');
function clatree_maybe_connect_from_bundled_key() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $key = clatree_bundled_license_key();

    if ($key === '') {
        if (clatree_is_connected()) {
            clatree_remember_dashboard_base_url();
            clatree_forget_bundled_license_key();
        }

        return;
    }

    if (clatree_is_connected() && clatree_get_license_key() === $key) {
        clatree_forget_bundled_license_key();

        return;
    }

    if (get_transient(CLATREE_TRANSIENT_BAKED_KEY_REFUSED) === $key) {
        return;
    }

    if (is_wp_error(clatree_save_license_key($key))) {
        set_transient(CLATREE_TRANSIENT_BAKED_KEY_REFUSED, $key, 15 * MINUTE_IN_SECONDS);

        return;
    }

    clatree_remember_dashboard_base_url();
    clatree_forget_bundled_license_key();
}

function clatree_on_activate() {

    wp_clear_scheduled_hook(CLATREE_CRON_HOOK);
    wp_clear_scheduled_hook(CLATREE_TEST_ORDER_RECOVERY_HOOK);
    update_option(CLATREE_OPT_ACTIVATION_REDIRECT, '1', false);

    clatree_refresh_version_snapshot();

    if (clatree_is_connected() && clatree_refresh_connection_status() !== false) {
        if (!wp_next_scheduled(CLATREE_CRON_HOOK)) {
            wp_schedule_event(time(), 'hourly', CLATREE_CRON_HOOK);
        }
        if (!wp_next_scheduled(CLATREE_TEST_ORDER_RECOVERY_HOOK)) {
            wp_schedule_event(time() + 300, 'hourly', CLATREE_TEST_ORDER_RECOVERY_HOOK);
        }

        clatree_report_event('connector_reconnected', [
            'site_id' => clatree_get_site_id(),
        ], 'info');
    }
}

register_deactivation_hook(__FILE__, 'clatree_on_deactivate');
function clatree_on_deactivate() {

    clatree_report_event('connector_deactivated', [], 'info');

    wp_clear_scheduled_hook(CLATREE_CRON_HOOK);
    wp_clear_scheduled_hook(CLATREE_TEST_ORDER_RECOVERY_HOOK);

}

add_action('plugins_loaded', 'clatree_migrate_legacy_credentials');
function clatree_migrate_legacy_credentials() {
    if (get_option('clatree_legacy_credentials_cleared')) {
        return;
    }

    delete_option(CLATREE_OPT_SITE_ID);
    delete_option(CLATREE_OPT_API_SECRET);
    wp_clear_scheduled_hook(CLATREE_CRON_HOOK);
    wp_clear_scheduled_hook(CLATREE_TEST_ORDER_RECOVERY_HOOK);

    update_option('clatree_legacy_credentials_cleared', true, false);
}

add_action('plugins_loaded', 'clatree_detect_self_update');
function clatree_detect_self_update() {
    $last_known_version = get_option(CLATREE_OPT_LAST_KNOWN_VERSION, null);

    if ($last_known_version !== null && $last_known_version !== CLATREE_CONNECTOR_VERSION && clatree_is_connected()) {
        clatree_report_event('connector_self_updated', [
            'from_version' => $last_known_version,
            'to_version'   => CLATREE_CONNECTOR_VERSION,
        ], 'info');
    }

    if ($last_known_version !== CLATREE_CONNECTOR_VERSION) {
        update_option(CLATREE_OPT_LAST_KNOWN_VERSION, CLATREE_CONNECTOR_VERSION, false);
    }
}

function clatree_multisite_info() {
    if (!is_multisite()) {
        return ['multisite' => false];
    }

    $sitewide = get_site_option('active_sitewide_plugins', []);

    return [
        'multisite'         => true,
        'blog_id'           => (int) get_current_blog_id(),
        'network_id'        => function_exists('get_current_network_id') ? (int) get_current_network_id() : null,
        'network_host'      => function_exists('get_network') && get_network() ? get_network()->domain : null,
        'subdomain_install' => function_exists('is_subdomain_install') ? (bool) is_subdomain_install() : null,
        'network_activated' => is_array($sitewide) && isset($sitewide[plugin_basename(CLATREE_PLUGIN_FILE)]),
        'network_sites'     => function_exists('get_blog_count') ? (int) get_blog_count() : null,
    ];
}

function clatree_get_site_id() {
    return get_option(CLATREE_OPT_SITE_ID, '');
}

function clatree_get_api_secret() {
    return get_option(CLATREE_OPT_API_SECRET, '');
}

function clatree_is_connected() {
    return clatree_get_site_id() !== '' && clatree_get_api_secret() !== '';
}

define('CLATREE_TIMESTAMP_TOLERANCE_SECONDS', 300);

function clatree_sign_request($body, $secret) {
    $timestamp = (string) time();

    return [
        'timestamp' => $timestamp,
        'signature' => hash_hmac('sha256', $timestamp . '.' . $body, $secret),
    ];
}

function clatree_verify_incoming_request($body, $secret, $signature, $timestamp) {
    if (!$signature || !$timestamp || !ctype_digit((string) $timestamp)) {
        return false;
    }

    if (abs(time() - (int) $timestamp) > CLATREE_TIMESTAMP_TOLERANCE_SECONDS) {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

    if (!hash_equals($expected, (string) $signature)) {
        return false;
    }

    $replayKey = 'clatree_replay_' . md5($signature);

    if (get_transient($replayKey)) {
        return false;
    }

    set_transient($replayKey, true, CLATREE_TIMESTAMP_TOLERANCE_SECONDS + 30);

    return true;
}

function clatree_get_license_key() {
    if (!clatree_is_connected()) {
        return '';
    }
    return base64_encode(clatree_get_site_id() . '|' . clatree_get_api_secret());
}

function clatree_get_diagnostic_info() {
    global $wp_version;

    $site_id = clatree_get_site_id();
    $theme   = wp_get_theme();

    $lines = [
        'Clatree diagnostic info',
        '-----------------------------------',
        'Generated: '           . current_time('mysql'),
        'Site URL: '            . home_url(),
        'Clatree version: '     . CLATREE_CONNECTOR_VERSION,
        'WordPress version: '   . $wp_version,
        'PHP version: '         . PHP_VERSION,
        'WooCommerce: '         . (defined('WC_VERSION') ? 'active, v' . WC_VERSION : 'not active'),
        'Active theme: '        . $theme->get('Name') . ' (' . $theme->get_stylesheet() . ')',
        'Connected: '           . (clatree_is_connected() ? 'yes' : 'no'),
        'Site ID (partial): '   . ($site_id !== '' ? substr($site_id, 0, 8) . '…' : 'n/a'),
        'Webhook target: '      . CLATREE_DASHBOARD_WEBHOOK_URL,
        'Dashboard provisioned: ' . (clatree_has_provisioned_dashboard()
            ? 'yes'
            : 'NO, using the default. Reinstall from your dashboard\'s download, or set CLATREE_DASHBOARD_BASE_URL in wp-config.php'),
        'Site visibility: '     . clatree_visibility_summary(),
        clatree_last_contact_line(),
        clatree_last_event_line(),
    ];

    $lines = array_merge($lines, clatree_cron_lines(), clatree_shop_setup_lines(), [
        'Security, cache and checkout plugins: ' . clatree_detected_plugins_summary(),
        'Active plugins: ' . clatree_active_plugin_count(),
    ]);

    return implode("\n", $lines);
}

function clatree_last_contact_line() {
    $contact = get_option(CLATREE_OPT_LAST_CONTACT, []);

    if (!is_array($contact) || empty($contact['at'])) {
        return 'Last contact with Clatree: never';
    }

    return 'Last contact with Clatree: ' . $contact['at'] . ', ' . ($contact['result'] ?? 'unknown');
}

function clatree_last_event_line() {
    $log  = get_option(CLATREE_OPT_EVENT_LOG, []);
    $last = is_array($log) ? ($log[0] ?? null) : null;

    return 'Last event sent: ' . ($last
        ? $last['type'] . ' at ' . $last['timestamp']
        : 'none logged yet');
}

function clatree_record_contact($result) {
    update_option(CLATREE_OPT_LAST_CONTACT, [
        'at'     => current_time('mysql'),
        'result' => $result,
    ], false);
}

function clatree_cron_lines() {
    $next = wp_next_scheduled(CLATREE_CRON_HOOK);
    $last = get_option(CLATREE_OPT_LAST_CRON_RUN, '');

    $cron = (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON)
        ? 'OFF in wp-config (DISABLE_WP_CRON), so the schedule below fires only if the host runs cron itself'
        : 'on (WordPress runs it on site traffic)';

    if (defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON) {
        $cron .= ', alternate cron in use';
    }

    if (!$next) {
        $scheduled = 'no';
    } else {
        $scheduled = 'yes, next run ' . date_i18n('Y-m-d H:i:s', $next);

        if ($next < time() - 15 * MINUTE_IN_SECONDS) {
            $scheduled .= ' (OVERDUE, so nothing is running the schedule)';
        }
    }

    return [
        'WP-Cron: ' . $cron,
        'Hourly report scheduled: ' . $scheduled,
        'Hourly report last ran: ' . ($last !== '' ? $last : 'never'),
    ];
}

function clatree_shop_setup_lines() {
    if (!function_exists('wc_get_page_id')) {
        return ['Shop pages: WooCommerce is not active'];
    }

    return [
        'Cart page: '     . clatree_page_build_summary(wc_get_page_id('cart'), 'woocommerce/cart', 'woocommerce_cart'),
        'Checkout page: ' . clatree_page_build_summary(wc_get_page_id('checkout'), 'woocommerce/checkout', 'woocommerce_checkout'),
        'Order storage: ' . clatree_order_storage_summary(),
        'Permalinks: '    . clatree_permalinks_summary(),
    ];
}

function clatree_page_build_summary($page_id, $block, $shortcode) {
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return 'not set in WooCommerce';
    }

    $page = get_post($page_id);

    if (!$page) {
        return 'page ' . $page_id . ' no longer exists';
    }

    if (function_exists('has_block') && has_block($block, $page)) {
        $build = 'block';
    } elseif (has_shortcode($page->post_content, $shortcode)) {
        $build = 'classic (shortcode)';
    } else {
        $build = 'custom (no WooCommerce block or shortcode on the page)';
    }

    return $build . ', page ' . $page_id . ' (' . get_permalink($page_id) . ')';
}

function clatree_order_storage_summary() {
    if (!class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')) {
        return 'unknown';
    }

    return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
        ? 'high performance order storage (custom tables)'
        : 'legacy posts table';
}

function clatree_permalinks_summary() {
    $structure = get_option('permalink_structure', '');

    return ($structure === '' || $structure === false)
        ? 'plain, so the /wp-json/ address Clatree calls may not resolve on this shop'
        : (string) $structure;
}

function clatree_detected_plugins_summary() {
    $known = [
        'blogvault'              => 'BlogVault',
        'malcare'                => 'MalCare',
        'wordfence'              => 'Wordfence',
        'sucuri'                 => 'Sucuri',
        'ninjafirewall'          => 'NinjaFirewall',
        'all-in-one-wp-security' => 'All In One WP Security',
        'better-wp-security'     => 'Solid Security',
        'wp-cerber'              => 'Cerber Security',
        'cloudflare'             => 'Cloudflare',
        'wp-rocket'              => 'WP Rocket',
        'w3-total-cache'         => 'W3 Total Cache',
        'wp-super-cache'         => 'WP Super Cache',
        'litespeed-cache'        => 'LiteSpeed Cache',
        'wp-fastest-cache'       => 'WP Fastest Cache',
        'sg-cachepress'          => 'SiteGround Optimizer',
        'nitropack'              => 'NitroPack',
        'autoptimize'            => 'Autoptimize',
        'checkout-wc'            => 'CheckoutWC',
        'cartflows'              => 'CartFlows',
        'funnel-builder'         => 'FunnelKit',
    ];

    $found = [];

    foreach (clatree_active_plugin_files() as $file) {
        foreach ($known as $folder => $name) {
            if (strpos(strtolower($file), $folder) !== false) {
                $found[$name] = true;
            }
        }
    }

    return $found === [] ? 'none detected' : implode(', ', array_keys($found));
}

function clatree_active_plugin_count() {
    return (string) count(clatree_active_plugin_files());
}

function clatree_active_plugin_files() {
    $active = get_option('active_plugins', []);
    $active = is_array($active) ? $active : [];

    if (is_multisite()) {
        $network = get_site_option('active_sitewide_plugins', []);
        $active  = array_merge($active, is_array($network) ? array_keys($network) : []);
    }

    return array_unique($active);
}

function clatree_site_visibility() {
    if (!defined('WC_VERSION') && !function_exists('WC')) {
        return null;
    }

    $coming_soon = get_option('woocommerce_coming_soon', 'no') === 'yes';

    return [
        'coming_soon' => $coming_soon,
        'store_pages_only' => $coming_soon && get_option('woocommerce_store_pages_only', 'no') === 'yes',
        'private_link' => $coming_soon && get_option('woocommerce_private_link', 'no') === 'yes',
    ];
}

function clatree_visibility_summary() {
    $visibility = clatree_site_visibility();

    if ($visibility === null) {
        return 'unknown (WooCommerce is not active)';
    }

    if (!$visibility['coming_soon']) {
        return 'Live';
    }

    $summary = $visibility['store_pages_only']
        ? 'COMING SOON (store pages only)'
        : 'COMING SOON (whole site)';

    if ($visibility['private_link']) {
        $summary .= ', private link on';
    }

    return $summary;
}

function clatree_maybe_report_site_visibility() {
    $visibility = clatree_site_visibility();

    if ($visibility === null) {
        return;
    }

    $previous = get_option(CLATREE_OPT_REPORTED_VISIBILITY, null);

    if ($previous === $visibility) {
        return;
    }

    update_option(CLATREE_OPT_REPORTED_VISIBILITY, $visibility, false);

    if (!is_array($previous)) {
        return;
    }

    clatree_report_event('site_visibility_changed', $visibility, 'info');
}

foreach (['woocommerce_coming_soon', 'woocommerce_store_pages_only', 'woocommerce_private_link'] as $clatree_visibility_option) {
    add_action('add_option_' . $clatree_visibility_option, 'clatree_maybe_report_site_visibility', 10, 0);
    add_action('update_option_' . $clatree_visibility_option, 'clatree_maybe_report_site_visibility', 10, 0);
}
unset($clatree_visibility_option);

function clatree_pick_test_product() {
    if (!function_exists('wc_get_products')) {
        return null;
    }

    foreach (['simple', 'any'] as $type) {
        $args = [
            'status'       => 'publish',
            'stock_status' => 'instock',
            'orderby'      => 'date',
            'order'        => 'ASC',
            'limit'        => 20,
        ];

        if ($type !== 'any') {
            $args['type'] = $type;
        }

        $products = wc_get_products($args);

        if (!is_array($products)) {
            continue;
        }

        foreach ($products as $product) {
            if ($product && $product->is_purchasable()) {
                return $product;
            }
        }
    }

    return null;
}

function clatree_detect_site_links() {
    if (!function_exists('wc_get_checkout_url')) {
        return null;
    }

    $checkout_url      = wp_make_link_relative(wc_get_checkout_url());
    $cart_url          = function_exists('wc_get_cart_url') ? wp_make_link_relative(wc_get_cart_url()) : null;
    $product_url       = null;
    $product_is_virtual = null;
    $product_type       = null;

    $product = clatree_pick_test_product();

    if ($product) {
        $product_url        = wp_make_link_relative(get_permalink($product->get_id()));
        $product_is_virtual = $product->is_virtual();
        $product_type       = $product->get_type();
    }

    return [
        'checkout_url'       => $checkout_url,
        'product_url'        => $product_url,
        'cart_url'           => $cart_url,
        'product_is_virtual' => $product_is_virtual,
        'product_type'       => $product_type,
    ];
}

function clatree_maybe_report_site_links() {
    $links = clatree_detect_site_links();
    if ($links === null) {
        return;
    }

    if (get_option(CLATREE_OPT_DETECTED_LINKS, null) === $links) {
        return;
    }

    update_option(CLATREE_OPT_DETECTED_LINKS, $links, false);
    clatree_report_event('site_links_detected', $links, 'info');
}

function clatree_detect_checkout_methods() {
    if (!function_exists('WC')) {
        return null;
    }

    $payment_methods = [];
    $seen = [];
    $titles = [];

    $add_payment = function ($code, $label) use (&$payment_methods, &$seen) {
        $code = (string) $code;
        if ($code === '' || isset($seen[$code])) {
            return;
        }

        if (defined('CLATREE_TEST_GATEWAY_ID') && $code === CLATREE_TEST_GATEWAY_ID) {
            return;
        }
        $seen[$code] = true;
        $label = trim((string) $label);
        $payment_methods[] = ['code' => $code, 'label' => ($label !== '' ? $label : $code)];
    };

    if (WC()->payment_gateways()) {
        $gateways = WC()->payment_gateways()->payment_gateways();

        foreach ($gateways as $gateway) {
            $titles[$gateway->id] = $gateway->get_title();
        }

        foreach ($gateways as $gateway) {
            if ($gateway->enabled === 'yes') {
                $add_payment($gateway->id, $gateway->get_title());
            }
        }

        try {
            if (method_exists(WC()->payment_gateways(), 'get_available_payment_gateways')) {
                foreach ((array) WC()->payment_gateways()->get_available_payment_gateways() as $gateway) {
                    $add_payment($gateway->id, $gateway->get_title());
                }
            }
        } catch (\Throwable $e) {

        }
    }

    try {
        if (class_exists('Automattic\\WooCommerce\\Blocks\\Package')) {
            $registry = \Automattic\WooCommerce\Blocks\Package::container()
                ->get(\Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry::class);
            $ids = method_exists($registry, 'get_all_active_payment_method_ids')
                ? (array) $registry->get_all_active_payment_method_ids()
                : [];
            foreach ($ids as $id) {
                $add_payment($id, $titles[$id] ?? $id);
            }
        }
    } catch (\Throwable $e) {

    }

    usort($payment_methods, function ($a, $b) {
        return strcmp($a['code'], $b['code']);
    });

    $shipping_methods = [];
    if (class_exists('WC_Shipping_Zones')) {

        $rest_of_world = WC_Shipping_Zones::get_zone(0);

        $zones = array_merge(WC_Shipping_Zones::get_zones(), [
            0 => [
                'zone_id'          => 0,
                'zone_name'        => $rest_of_world->get_zone_name(),
                'shipping_methods' => $rest_of_world->get_shipping_methods(),
            ],
        ]);

        foreach ($zones as $zone) {
            $zone_name = trim((string) (isset($zone['zone_name']) ? $zone['zone_name'] : ''));

            foreach ($zone['shipping_methods'] as $method) {
                if (!$method->is_enabled()) {
                    continue;
                }

                $entry = [
                    'code'  => $method->id . ':' . $method->instance_id,
                    'label' => $method->get_title() ?: $method->get_method_title(),
                ];

                if ($zone_name !== '') {
                    $entry['zone'] = $zone_name;
                }

                $shipping_methods[] = $entry;
            }
        }
    }

    return [
        'payment'  => $payment_methods,
        'shipping' => $shipping_methods,
    ];
}

function clatree_detect_checkout_fields() {
    if (!function_exists('WC')) {
        return null;
    }

    $fields = [];
    $sources = [];

    $add = function ($key, $label, $type, $required, $source) use (&$fields) {
        $key = (string) $key;
        if ($key === '' || isset($fields[$key])) {
            return;
        }
        $fields[$key] = [
            'key'      => $key,
            'label'    => trim(wp_strip_all_tags((string) $label)),
            'type'     => (string) ($type !== '' ? $type : 'text'),
            'required' => (bool) $required,
            'source'   => $source,
        ];
    };

    try {
        $checkout = WC()->checkout();
        if ($checkout && method_exists($checkout, 'get_checkout_fields')) {
            $groups = (array) $checkout->get_checkout_fields();
            foreach ($groups as $group => $group_fields) {
                foreach ((array) $group_fields as $key => $field) {
                    $add(
                        $key,
                        is_array($field) ? ($field['label'] ?? $key) : $key,
                        is_array($field) ? ($field['type'] ?? 'text') : 'text',
                        is_array($field) ? !empty($field['required']) : false,
                        'classic:' . $group
                    );
                }
            }
            $sources[] = 'classic';
        }
    } catch (\Throwable $e) {
        $fields = [];
    }

    try {
        $blocks = clatree_blocks_checkout_fields();
        if (is_array($blocks)) {
            foreach ($blocks as $key => $field) {
                $add(
                    is_array($field) ? ($field['id'] ?? $key) : $key,
                    is_array($field) ? ($field['label'] ?? $key) : $key,
                    is_array($field) ? ($field['type'] ?? 'text') : 'text',
                    is_array($field) ? !empty($field['required']) : false,
                    'blocks'
                );
            }
            $sources[] = 'blocks';
        }
    } catch (\Throwable $e) {
    }

    if ($sources === []) {
        return null;
    }

    ksort($fields);

    return [
        'sources' => $sources,
        'fields'  => array_values($fields),
    ];
}

function clatree_blocks_checkout_fields() {
    $service = '\\Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFields';
    $package = '\\Automattic\\WooCommerce\\Blocks\\Package';

    if (!class_exists($service) || !class_exists($package) || !method_exists($package, 'container')) {
        return null;
    }

    $container = $package::container();
    if (!$container || !method_exists($container, 'get')) {
        return null;
    }

    $fields = $container->get($service);
    if (!$fields) {
        return null;
    }

    foreach (['get_additional_fields', 'get_fields'] as $getter) {
        if (method_exists($fields, $getter)) {
            return (array) $fields->{$getter}();
        }
    }

    return null;
}

function clatree_maybe_report_checkout_fields() {
    $inventory = clatree_detect_checkout_fields();
    if ($inventory === null) {
        return;
    }

    if (get_option(CLATREE_OPT_DETECTED_FIELDS, null) === $inventory) {
        return;
    }

    update_option(CLATREE_OPT_DETECTED_FIELDS, $inventory, false);
    clatree_report_event('checkout_fields_detected', $inventory, 'info');
}

function clatree_maybe_report_checkout_methods() {
    $methods = clatree_detect_checkout_methods();
    if ($methods === null) {
        return;
    }

    if (get_option(CLATREE_OPT_DETECTED_METHODS, null) === $methods) {
        return;
    }

    update_option(CLATREE_OPT_DETECTED_METHODS, $methods, false);
    clatree_report_event('checkout_methods_detected', $methods, 'info');
}

function clatree_maybe_report_transactions() {
    if (!function_exists('wc_get_orders') || !function_exists('wc_get_price_decimals')) {
        return;
    }

    $lastReportedAt = (int) get_option(CLATREE_OPT_LAST_TXN_REPORT, 0);
    if ($lastReportedAt > 0 && (time() - $lastReportedAt) < CLATREE_TXN_REPORT_MIN_GAP) {
        return;
    }

    try {
        $endedAt   = time();
        $startedAt = $endedAt - HOUR_IN_SECONDS;

        $countCreatedSince = function ($status) use ($startedAt) {
            return clatree_count_orders_excluding_ours([
                'status'       => $status,
                'date_created' => '>=' . $startedAt,
            ]);
        };

        $failed    = $countCreatedSince('failed');
        $cancelled = $countCreatedSince('cancelled');

        $paid = $countCreatedSince(['processing', 'completed']);

        $multiplier = (int) pow(10, max(0, (int) wc_get_price_decimals()));
        $refunds    = clatree_count_refunds_excluding_ours($startedAt, $multiplier);

        $countCurrent = function ($status) {
            return clatree_count_orders_excluding_ours(['status' => $status]);
        };

        clatree_report_event('transaction_report', [
            'window_started_at'  => gmdate('c', $startedAt),
            'window_ended_at'    => gmdate('c', $endedAt),
            'failed_count'       => $failed,
            'cancelled_count'    => $cancelled,
            'paid_count'         => $paid,
            'refund_count'       => $refunds['count'],
            'refund_total_minor' => $refunds['total_minor'],
            'currency'           => get_woocommerce_currency(),
            'open_pending_count' => $countCurrent('pending'),
            'open_on_hold_count' => $countCurrent('on-hold'),
        ], 'info');

        update_option(CLATREE_OPT_LAST_TXN_REPORT, $endedAt, false);
    } catch (\Throwable $e) {

        return;
    }
}

function clatree_report_payment_issues() {
    if (!function_exists('wc_get_orders') || !function_exists('wc_get_price_decimals')) {
        return;
    }

    try {
        $lookback   = time() - (3 * DAY_IN_SECONDS);
        $multiplier = (int) pow(10, max(0, (int) wc_get_price_decimals()));

        $ids = wc_get_orders(array_merge([
            'status'       => ['failed', 'pending'],
            'date_created' => '>=' . $lookback,
            'limit'        => 100,
            'orderby'      => 'date',
            'order'        => 'DESC',
            'return'       => 'ids',
        ], clatree_exclude_test_orders_args()));

        $issues = [];

        if (is_array($ids)) {
            foreach ($ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order || clatree_order_is_test($order)) {
                    continue;
                }

                if (clatree_order_carries_test_identity($order)) {
                    continue;
                }

                $status = $order->get_status();
                if (!in_array($status, ['failed', 'pending'], true)) {
                    continue;
                }

                $created = $order->get_date_created();

                $issues[] = [
                    'order_id'     => (string) $order->get_id(),
                    'order_number' => (string) $order->get_order_number(),
                    'status'       => $status,
                    'gateway'      => $order->get_payment_method_title(),
                    'gateway_id'   => $order->get_payment_method(),
                    'amount_minor' => (int) round((float) $order->get_total() * $multiplier),
                    'currency'     => $order->get_currency(),
                    'created_at'   => $created ? $created->format('c') : null,
                    'edit_url'     => $order->get_edit_order_url(),
                    'reason'       => clatree_extract_order_reason($order),
                ];
            }
        }

        $currentStuckIds = array_map(static function ($issue) {
            return (string) $issue['order_id'];
        }, $issues);

        $previousStuckIds = array_values(array_filter((array) get_option(CLATREE_OPT_LAST_STUCK_IDS, [])));
        $recovered = [];

        foreach ($previousStuckIds as $orderId) {
            if (in_array((string) $orderId, $currentStuckIds, true)) {
                continue;
            }

            $order = wc_get_order($orderId);

            if (!$order) {
                $recovered[] = [
                    'order_id'     => (string) $orderId,
                    'order_number' => (string) $orderId,
                    'status'       => 'deleted',
                ];
                continue;
            }

            $status = $order->get_status();

            if (in_array($status, ['processing', 'completed', 'on-hold', 'cancelled', 'refunded', 'trash'], true)) {
                $recovered[] = [
                    'order_id'     => (string) $orderId,
                    'order_number' => (string) $order->get_order_number(),
                    'status'       => $status,
                ];
            }
        }

        update_option(CLATREE_OPT_LAST_STUCK_IDS, $currentStuckIds, false);

        $payload = [
            'currency'  => get_woocommerce_currency(),
            'issues'    => $issues,
            'recovered' => $recovered,
        ];

        clatree_send_webhook('payment_issue_report', $payload, 'info');

        if (!empty($issues) || !empty($recovered)) {
            clatree_log_event('payment_issue_report', $payload, 'info');
        }
    } catch (\Throwable $e) {
        return;
    }
}

function clatree_extract_order_reason($order) {
    if (!function_exists('wc_get_order_notes')) {
        return null;
    }

    $notes = wc_get_order_notes([
        'order_id' => $order->get_id(),
        'limit'    => 10,
        'orderby'  => 'date_created_gmt',
        'order'    => 'DESC',
    ]);

    if (!is_array($notes)) {
        return null;
    }

    foreach ($notes as $note) {
        $content = isset($note->content) ? trim((string) $note->content) : '';
        if ($content === '') {
            continue;
        }
        if (preg_match('/status changed from/i', $content)) {
            continue;
        }
        if (stripos($content, 'clatree') !== false) {
            continue;
        }

        return clatree_scrub_reason($content);
    }

    return null;
}

function clatree_scrub_reason($text) {
    $text = (string) $text;
    $text = wp_strip_all_tags($text);
    $text = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[redacted]', $text);
    $text = preg_replace('/\d{12,}/', '[redacted]', $text);
    $text = trim(preg_replace('/\s+/', ' ', $text));

    return function_exists('mb_substr') ? mb_substr($text, 0, 300) : substr($text, 0, 300);
}

function clatree_order_carries_test_identity($order) {
    $known = clatree_known_test_identities();
    if ($known === [] || !is_a($order, 'WC_Order')) {
        return false;
    }

    $actual = hash('sha256', strtolower(trim((string) $order->get_billing_email())));
    foreach ($known as $hash) {
        if (is_string($hash) && hash_equals($hash, $actual)) {
            return true;
        }
    }

    return false;
}

function clatree_known_test_identities() {
    $known = get_option(CLATREE_OPT_TEST_IDENTITY_HASH, []);

    if (is_string($known)) {
        $known = $known === '' ? [] : [$known];
    }

    return is_array($known) ? array_values(array_filter($known, 'is_string')) : [];
}

function clatree_remember_test_identity($hash) {
    $known = clatree_known_test_identities();
    if (($known[0] ?? '') === $hash) {
        return;
    }

    array_unshift($known, $hash);
    update_option(CLATREE_OPT_TEST_IDENTITY_HASH, array_slice(array_unique($known), 0, 5), false);
}

function clatree_order_is_test($order) {
    return $order && is_a($order, 'WC_Order')
        && $order->get_meta('_clatree_test_order', true) === 'yes';
}

function clatree_count_orders($args) {
    $paginated = wc_get_orders(array_merge($args, [
        'limit'    => 1,
        'return'   => 'ids',
        'paginate' => true,
    ]));

    if (is_object($paginated) && isset($paginated->total)) {
        return max(0, (int) $paginated->total);
    }

    $ids = wc_get_orders(array_merge($args, [
        'limit'  => CLATREE_ORDER_COUNT_SCAN_CAP,
        'return' => 'ids',
    ]));

    return is_array($ids) ? count($ids) : 0;
}

function clatree_count_orders_excluding_ours($args, $scan_limit = 100) {
    $total = clatree_count_orders($args) - clatree_count_orders(
        array_merge($args, clatree_only_test_orders_args())
    );
    $total = max(0, $total);

    if ($total === 0 || clatree_known_test_identities() === []) {
        return $total;
    }

    $base = array_merge($args, clatree_exclude_test_orders_args(), [
        'return' => 'ids',
    ]);

    $recent = wc_get_orders(array_merge($base, [
        'limit'        => (int) $scan_limit,
        'orderby'      => 'date',
        'order'        => 'DESC',
        'date_created' => isset($args['date_created'])
            ? $args['date_created']
            : '>=' . (time() - (3 * DAY_IN_SECONDS)),
    ]));

    if (!is_array($recent)) {
        return $total;
    }

    $ours = 0;
    foreach ($recent as $order_id) {
        $order = wc_get_order($order_id);
        if ($order && clatree_order_carries_test_identity($order)) {
            $ours++;
        }
    }

    return max(0, $total - $ours);
}

function clatree_count_refunds_excluding_ours($startedAt, $multiplier) {
    $refundIds = wc_get_orders([
        'type'         => 'shop_order_refund',
        'date_created' => '>=' . $startedAt,
        'limit'        => CLATREE_ORDER_COUNT_SCAN_CAP,
        'return'       => 'ids',
    ]);
    $refundIds = is_array($refundIds) ? $refundIds : [];

    $count      = 0;
    $totalMinor = 0;
    $verdicts   = [];

    foreach ($refundIds as $refundId) {
        $refund = wc_get_order($refundId);

        if (!$refund) {
            continue;
        }

        $parentId = method_exists($refund, 'get_parent_id') ? (int) $refund->get_parent_id() : 0;
        if ($parentId > 0) {
            if (!array_key_exists($parentId, $verdicts)) {
                $parent = wc_get_order($parentId);
                $verdicts[$parentId] = $parent
                    && (clatree_order_is_test($parent) || clatree_order_carries_test_identity($parent));
            }

            if ($verdicts[$parentId]) {
                continue;
            }
        }

        $count++;
        $totalMinor += (int) round(abs((float) $refund->get_amount()) * $multiplier);
    }

    return ['count' => $count, 'total_minor' => $totalMinor];
}

function clatree_base64url_decode($value) {
    if (!is_string($value) || $value === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $value)) {
        return false;
    }

    $padding = strlen($value) % 4;
    if ($padding) {
        $value .= str_repeat('=', 4 - $padding);
    }

    return base64_decode(strtr($value, '-_', '+/'), true);
}

function clatree_base64url_encode($value) {
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function clatree_current_test_session() {
    static $resolved = false;
    static $session = null;

    if ($resolved) {
        return $session;
    }
    $resolved = true;

    $cookie = isset($_COOKIE['clatree_test_session'])
        ? sanitize_text_field(wp_unslash($_COOKIE['clatree_test_session']))
        : '';
    $parts = explode('.', (string) $cookie);
    if (count($parts) !== 3 || $parts[0] !== 'v1' || !clatree_is_connected()) {
        return null;
    }

    $expected = clatree_base64url_encode(hash_hmac('sha256', $parts[1], clatree_get_api_secret(), true));
    if (!hash_equals($expected, $parts[2])) {
        return null;
    }

    $decoded = clatree_base64url_decode($parts[1]);
    $payload = $decoded !== false ? json_decode($decoded, true) : null;
    $now = time();
    if (!is_array($payload)
        || empty($payload['site_id']) || !hash_equals((string) clatree_get_site_id(), (string) $payload['site_id'])
        || empty($payload['run_id']) || !preg_match('/^[A-Za-z0-9-]{8,80}$/', (string) $payload['run_id'])
        || !isset($payload['iat'], $payload['exp'])
        || !is_numeric($payload['iat']) || !is_numeric($payload['exp'])
        || (int) $payload['iat'] > $now + 30 || (int) $payload['iat'] < $now - 330
        || (int) $payload['exp'] < $now || (int) $payload['exp'] > $now + 330
    ) {
        return null;
    }

    $cleanup = isset($payload['cleanup']) && $payload['cleanup'] === 'delete' ? 'delete' : 'cancel';

    $email_hash = isset($payload['email_sha256']) ? strtolower((string) $payload['email_sha256']) : '';
    if (!preg_match('/^[a-f0-9]{64}$/', $email_hash)) {
        $email_hash = '';
    }

    if ($email_hash !== '') {
        clatree_remember_test_identity($email_hash);
    }

    $session = [
        'run_id' => sanitize_text_field((string) $payload['run_id']),
        'profile_id' => isset($payload['profile_id']) ? sanitize_text_field((string) $payload['profile_id']) : '',
        'device' => isset($payload['device']) ? sanitize_key((string) $payload['device']) : '',
        'cleanup' => $cleanup,
        'email_hash' => $email_hash,
        'test_gateway' => !empty($payload['test_gateway']),
        'exp' => (int) $payload['exp'],
    ];

    return $session;
}

function clatree_claim_test_session($session) {
    static $claimed = [];

    $device = isset($session['device']) && $session['device'] !== '' ? $session['device'] : 'default';
    $slot = $session['run_id'] . '|' . $device;
    if (isset($claimed[$slot])) {
        return true;
    }

    $key = 'clatree_order_run_' . md5($slot);
    if (get_transient($key)) {
        return false;
    }

    set_transient($key, true, 10 * MINUTE_IN_SECONDS);
    $claimed[$slot] = true;

    return true;
}

function clatree_mark_order_from_test_session($order) {
    if (!$order || !is_a($order, 'WC_Order')) {
        return false;
    }
    if ($order->get_meta('_clatree_test_order', true) === 'yes') {
        return true;
    }

    $session = clatree_current_test_session();
    if (!$session || !clatree_claim_test_session($session)) {
        return false;
    }

    $order->update_meta_data('_clatree_test_order', 'yes');
    $order->update_meta_data('_clatree_test_run_id', $session['run_id']);
    if ($session['profile_id'] !== '') {
        $order->update_meta_data('_clatree_checkout_profile_id', $session['profile_id']);
    }

    if ($session['cleanup'] === 'delete' && $session['email_hash'] !== '') {
        $order->update_meta_data('_clatree_test_cleanup', 'delete');
        $order->update_meta_data('_clatree_test_email_hash', $session['email_hash']);
    }

    return true;
}

function clatree_schedule_test_order_cleanup($order) {
    if (!clatree_order_is_test($order) || !$order->get_id()) {
        return;
    }

    if ($order->get_meta('_clatree_test_note_added', true) !== 'yes') {
        $order->add_order_note(clatree_order_is_marked_for_deletion($order)
            ? __('Clatree automated checkout test - will be cancelled and then removed automatically. No payment is taken.', 'clatree-connector')
            : __('Clatree automated checkout test - will be cancelled automatically. No payment is taken.', 'clatree-connector'));
        $order->update_meta_data('_clatree_test_note_added', 'yes');
        $order->save();
    }

    if (!wp_next_scheduled('clatree_cancel_test_order', [$order->get_id()])) {
        wp_schedule_single_event(time() + 120, 'clatree_cancel_test_order', [$order->get_id()]);
    }
}

add_action('woocommerce_checkout_create_order', function ($order) {
    clatree_mark_order_from_test_session($order);
}, 5, 1);

add_action('woocommerce_store_api_checkout_update_order_meta', function ($order) {
    if (clatree_mark_order_from_test_session($order)) {
        $order->save();
        clatree_schedule_test_order_cleanup($order);
    }
}, 5, 1);

function clatree_exclude_test_orders_args() {
    return [
        'meta_query' => [[
            'key'     => '_clatree_test_order',
            'compare' => 'NOT EXISTS',
        ]],
    ];
}

function clatree_only_test_orders_args() {
    return [
        'meta_query' => [[
            'key'     => '_clatree_test_order',
            'compare' => 'EXISTS',
        ]],
    ];
}

function clatree_hide_test_orders_from_rest() {
    return (bool) apply_filters('clatree_hide_test_orders_from_rest', true);
}

function clatree_query_args_exclude_test_orders_already($meta_query) {
    if (!is_array($meta_query)) {
        return false;
    }

    foreach ($meta_query as $clause) {
        if (is_array($clause) && isset($clause['key']) && $clause['key'] === '_clatree_test_order') {
            return true;
        }
        if (is_array($clause) && clatree_query_args_exclude_test_orders_already($clause)) {
            return true;
        }
    }

    return false;
}

function clatree_exclude_test_orders_from_query_args($args) {
    if (!is_array($args)) {
        return $args;
    }

    $exclude = [
        'key'     => '_clatree_test_order',
        'compare' => 'NOT EXISTS',
    ];

    $existing = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : [];

    if (clatree_query_args_exclude_test_orders_already($existing)) {
        return $args;
    }

    $args['meta_query'] = $existing === []
        ? [$exclude]
        : ['relation' => 'AND', $existing, $exclude];

    return $args;
}

foreach (['woocommerce_rest_shop_order_object_query', 'woocommerce_rest_orders_prepare_object_query'] as $clatree_order_query_filter) {
    add_filter($clatree_order_query_filter, function ($args) {
        if (!clatree_hide_test_orders_from_rest()) {
            return $args;
        }

        return clatree_exclude_test_orders_from_query_args($args);
    }, 99, 1);
}
unset($clatree_order_query_filter);

add_filter('woocommerce_webhook_should_deliver', function ($should_deliver, $webhook, $arg) {
    if (!$should_deliver || !is_object($webhook) || !method_exists($webhook, 'get_resource')) {
        return $should_deliver;
    }

    $topic = method_exists($webhook, 'get_topic') ? (string) $webhook->get_topic() : '';
    if ($webhook->get_resource() !== 'order' && strpos($topic, 'order') === false) {
        return $should_deliver;
    }

    if (is_a($arg, 'WC_Order')) {
        $order = $arg;
    } elseif (is_numeric($arg) && function_exists('wc_get_order')) {
        $order = wc_get_order((int) $arg);
    } else {
        return $should_deliver;
    }

    return clatree_order_is_test($order) ? false : $should_deliver;
}, 10, 3);

function clatree_test_flag_cookie_name() {
    return 'clatree_test';
}

add_action('init', function () {
    if (is_admin() || headers_sent()) {
        return;
    }

    $session = clatree_current_test_session();
    if (!$session) {
        return;
    }

    $cookie = clatree_test_flag_cookie_name();
    if (isset($_COOKIE[$cookie]) && $_COOKIE[$cookie] === '1') {
        return;
    }

    setcookie($cookie, '1', [
        'expires'  => (int) $session['exp'],
        'path'     => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
        'domain'   => defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
        'secure'   => is_ssl(),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[$cookie] = '1';
}, 1);

add_action('wp_enqueue_scripts', function () {
    if (is_admin() || !clatree_current_test_session()) {
        return;
    }

    wp_register_script('clatree-test-flag', false, [], CLATREE_CONNECTOR_VERSION, false);
    wp_enqueue_script('clatree-test-flag');
    wp_add_inline_script(
        'clatree-test-flag',
        "window.clatreeTest=true;window.dataLayer=window.dataLayer||[];window.dataLayer.push({'clatree_test':true});"
    );
}, 0);

add_action('woocommerce_checkout_order_processed', function ($order_id) {
    $order = wc_get_order($order_id);
    clatree_mark_order_from_test_session($order);
    if (!clatree_order_is_test($order)) {
        return;
    }
    $order->update_meta_data('_clatree_test_order', 'yes');
    $order->save();
    clatree_schedule_test_order_cleanup($order);
}, 99);

add_action('clatree_cancel_test_order', function ($order_id) {
    clatree_finish_test_order(wc_get_order($order_id), __('Clatree checkout test - cancelled automatically.', 'clatree-connector'));
});

function clatree_finish_test_order($order, $note) {
    if (!clatree_order_is_test($order)) {
        return false;
    }

    if (!in_array($order->get_status(), ['cancelled', 'refunded'], true)) {
        $order->update_status('cancelled', $note);
    }

    clatree_maybe_schedule_test_order_deletion($order);

    return true;
}

function clatree_order_is_marked_for_deletion($order) {
    return clatree_order_is_test($order)
        && $order->get_meta('_clatree_test_cleanup', true) === 'delete'
        && (string) $order->get_meta('_clatree_test_email_hash', true) !== '';
}

function clatree_test_order_delete_delay() {
    return max(MINUTE_IN_SECONDS, (int) apply_filters('clatree_test_order_delete_delay', 10 * MINUTE_IN_SECONDS));
}

function clatree_test_order_delete_batch() {
    return max(1, min(50, (int) apply_filters('clatree_test_order_delete_batch', 10)));
}

function clatree_maybe_schedule_test_order_deletion($order) {
    if (!clatree_order_is_marked_for_deletion($order) || !$order->get_id()) {
        return;
    }

    if (!wp_next_scheduled(CLATREE_TEST_ORDER_DELETE_HOOK, [$order->get_id()])) {
        wp_schedule_single_event(time() + clatree_test_order_delete_delay(), CLATREE_TEST_ORDER_DELETE_HOOK, [$order->get_id()]);
    }
}

function clatree_test_order_delete_refusal($order) {
    if (!clatree_order_is_test($order)) {
        return 'not_a_test_order';
    }

    if (!clatree_order_is_marked_for_deletion($order)) {
        return 'not_marked_for_deletion';
    }

    if ((string) $order->get_meta('_clatree_test_run_id', true) === '') {
        return 'no_run_id';
    }

    if ($order->get_status() !== 'cancelled') {
        return 'not_cancelled';
    }

    if ($order->get_date_paid()) {
        return 'paid';
    }

    if ((string) $order->get_transaction_id() !== '') {
        return 'has_transaction';
    }

    if ((float) $order->get_total_refunded() > 0) {
        return 'refunded';
    }

    if (!hash_equals(
        (string) $order->get_meta('_clatree_test_email_hash', true),
        hash('sha256', strtolower(trim((string) $order->get_billing_email())))
    )) {
        return 'billing_email_mismatch';
    }

    $created = $order->get_date_created();
    if (!$created || (time() - $created->getTimestamp()) < clatree_test_order_delete_delay()) {
        return 'too_recent';
    }

    return null;
}

function clatree_delete_test_order($order_id) {
    $order = wc_get_order($order_id);
    if (!$order) {
        return false;
    }

    $refusal = clatree_test_order_delete_refusal($order);
    if ($refusal !== null) {
        if (clatree_order_is_marked_for_deletion($order)
            && $refusal !== 'too_recent'
            && $order->get_meta('_clatree_test_delete_skipped', true) !== $refusal) {
            $order->update_meta_data('_clatree_test_delete_skipped', $refusal);
            $order->save();
            clatree_log_event('test_order_delete_skipped', [
                'order_number' => (string) $order->get_order_number(),
                'reason'       => $refusal,
            ], 'warning');
        }

        return false;
    }

    $record = [
        'order_number' => (string) $order->get_order_number(),
        'total'        => (string) $order->get_total(),
        'currency'     => (string) $order->get_currency(),
        'run_id'       => (string) $order->get_meta('_clatree_test_run_id', true),
        'created_at'   => $order->get_date_created() ? $order->get_date_created()->date('c') : '',
        'deleted_at'   => current_time('mysql'),
    ];

    if (!$order->delete(true)) {
        clatree_log_event('test_order_delete_failed', $record, 'warning');

        return false;
    }

    $log = get_option(CLATREE_OPT_DELETED_TEST_ORDERS, []);
    if (!is_array($log)) {
        $log = [];
    }
    array_unshift($log, $record);
    update_option(CLATREE_OPT_DELETED_TEST_ORDERS, array_slice($log, 0, CLATREE_MAX_DELETED_ORDER_ENTRIES), false);

    return true;
}

add_action(CLATREE_TEST_ORDER_DELETE_HOOK, 'clatree_delete_test_order');

function clatree_sweep_test_orders($max_age = 120, $limit = 100) {
    if (!function_exists('wc_get_orders')) {
        return 0;
    }

    $orders = wc_get_orders([
        'limit'        => $limit,
        'date_created' => '<' . (time() - (int) $max_age),
        'meta_key'     => '_clatree_test_order',
        'meta_value'   => 'yes',
        'orderby'      => 'date',
        'order'        => 'ASC',
    ]);

    $cancelled = 0;
    $deleted = 0;
    $budget = clatree_test_order_delete_batch();

    foreach ($orders as $order) {
        if (!clatree_order_is_test($order)) {
            continue;
        }

        if (in_array($order->get_status(), ['refunded', 'trash'], true)) {
            continue;
        }

        if ($order->get_status() !== 'cancelled') {
            clatree_finish_test_order($order, __('Clatree checkout test - cancelled automatically.', 'clatree-connector'));
            $cancelled++;
            continue;
        }

        if ($deleted < $budget && clatree_delete_test_order($order->get_id())) {
            $deleted++;
        }
    }

    return $cancelled;
}

add_action(CLATREE_TEST_ORDER_RECOVERY_HOOK, 'clatree_sweep_test_orders');

add_action('plugins_loaded', function () {
    if (clatree_is_connected() && !wp_next_scheduled(CLATREE_TEST_ORDER_RECOVERY_HOOK)) {
        wp_schedule_event(time() + 300, 'hourly', CLATREE_TEST_ORDER_RECOVERY_HOOK);
    }
}, 20);

foreach ([
    'new_order', 'cancelled_order', 'failed_order',
    'customer_on_hold_order', 'customer_processing_order',
    'customer_completed_order', 'customer_invoice', 'customer_note',
] as $clatree_email_id) {
    add_filter("woocommerce_email_recipient_{$clatree_email_id}", function ($recipient, $order) {
        return clatree_order_is_test($order) ? '' : $recipient;
    }, 10, 2);
}

function clatree_verify_license_with_dashboard($site_id, $api_secret) {

    $body = wp_json_encode([
        'nonce' => wp_generate_password(20, false, false),
        'site'  => home_url(),
    ]);
    $signed = clatree_sign_request($body, $api_secret);

    $response = wp_remote_post(CLATREE_DASHBOARD_VERIFY_URL, [
        'headers' => [
            'Content-Type'         => 'application/json',
            'X-Clatree-Signature' => $signed['signature'],
            'X-Clatree-Site-Id'   => $site_id,
            'X-Clatree-Timestamp' => $signed['timestamp'],
        ],
        'body'    => $body,
        'timeout' => 10,
    ]);

    if (is_wp_error($response)) {
        clatree_record_contact('could not reach the dashboard: ' . $response->get_error_message());

        return new WP_Error('clatree_verify_unreachable', __('Could not reach Clatree to verify this key. Check your site\'s internet connection and try again.', 'clatree-connector'));
    }

    $status = wp_remote_retrieve_response_code($response);

    $response_body = json_decode(wp_remote_retrieve_body($response), true);
    $credentials_rejected = is_array($response_body)
        && ($response_body['code'] ?? '') === 'connector_credentials_rejected';

    if (in_array($status, [401, 403, 404], true) && $credentials_rejected) {
        clatree_record_contact('HTTP ' . $status . ', the License Key was not recognised');

        return new WP_Error('clatree_verify_rejected', __('Clatree did not recognise this License Key. It may have been removed or reset. Check the dashboard for the current key.', 'clatree-connector'));
    }

    if ($status !== 200) {
        clatree_record_contact('HTTP ' . $status . ', no usable answer (a firewall or security plugin can answer in the dashboard\'s place)');

        return new WP_Error('clatree_verify_unreachable', __('Clatree could not verify this key right now. Please try again in a moment.', 'clatree-connector'));
    }

    $verified = clatree_verified_response_body($response, $api_secret);

    if (is_array($verified) && ($verified['status'] ?? '') === 'site_mismatch') {
        $message = isset($verified['message']) && is_string($verified['message']) && $verified['message'] !== ''
            ? $verified['message']
            : __('This License Key is not valid for this store. Connect this site with its own key from your Clatree dashboard.', 'clatree-connector');

        clatree_record_contact('answered, but this key belongs to a different shop');

        return new WP_Error('clatree_verify_site_mismatch', $message);
    }

    clatree_maybe_learn_monitoring_ips($response, $api_secret);

    clatree_remember_dashboard_base_url();
    clatree_record_contact('ok');

    return true;
}

function clatree_verified_response_body($response, $api_secret) {
    $raw_body  = wp_remote_retrieve_body($response);
    $signature = wp_remote_retrieve_header($response, 'x-clatree-signature');
    $timestamp = wp_remote_retrieve_header($response, 'x-clatree-timestamp');

    if (!$raw_body || !$signature || !$timestamp) {
        return null;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $raw_body, $api_secret);

    if (!hash_equals($expected, (string) $signature)) {
        return null;
    }

    $decoded = json_decode($raw_body, true);

    return is_array($decoded) ? $decoded : null;
}

function clatree_maybe_learn_monitoring_ips($response, $api_secret) {
    $decoded = clatree_verified_response_body($response, $api_secret);

    if (!is_array($decoded) || !isset($decoded['monitoring_ips']) || !is_array($decoded['monitoring_ips'])) {
        return;
    }

    $ips = [];

    foreach ($decoded['monitoring_ips'] as $ip) {
        if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
            $ips[] = $ip;
        }
    }

    if ($ips !== []) {
        update_option(CLATREE_OPT_MONITORING_IPS, $ips, false);
    }
}

function clatree_refresh_connection_status() {
    if (!clatree_is_connected()) {
        return false;
    }

    $verification = clatree_verify_license_with_dashboard(clatree_get_site_id(), clatree_get_api_secret());

    if (!is_wp_error($verification)) {
        return true;
    }

    if ($verification->get_error_code() === 'clatree_verify_site_mismatch') {
        clatree_log_event('license_site_mismatch', [
            'reason' => $verification->get_error_message(),
            'site'   => home_url(),
        ], 'warning');
        clatree_clear_local_license('site_mismatch');

        return false;
    }

    if ($verification->get_error_code() !== 'clatree_verify_rejected') {
        return null;
    }

    if (!clatree_has_provisioned_dashboard()) {
        clatree_log_event('license_verify_unprovisioned', [
            'reason'    => 'Clatree could not confirm which dashboard this site belongs to, so the connection was left alone.',
            'asked'     => CLATREE_DASHBOARD_VERIFY_URL,
            'fix'       => 'Reinstall the connector using the download from your Clatree dashboard, or set CLATREE_DASHBOARD_BASE_URL in wp-config.php.',
        ], 'warning');

        return null;
    }

    clatree_log_event('license_revoked', [
        'reason' => 'The domain or License Key is no longer active in Clatree.',
    ], 'warning');
    clatree_clear_local_license('revoked');

    return false;
}

function clatree_save_license_key($raw_key) {
    $raw_key = trim((string) $raw_key);

    if ($raw_key === '') {
        return new WP_Error('clatree_empty_key', __('Paste the License Key from the Clatree dashboard.', 'clatree-connector'));
    }

    $decoded = base64_decode($raw_key, true);
    if ($decoded === false || strpos($decoded, '|') === false) {
        return new WP_Error('clatree_bad_key', __('That does not look like a valid License Key. Check you copied the whole string.', 'clatree-connector'));
    }

    [$site_id, $api_secret] = explode('|', $decoded, 2);

    if (!preg_match('/^[0-9a-f-]{36}$/i', $site_id) || strlen($api_secret) < 32) {
        return new WP_Error('clatree_bad_key', __('That does not look like a valid License Key. Check you copied the whole string.', 'clatree-connector'));
    }

    $verification = clatree_verify_license_with_dashboard($site_id, $api_secret);
    if (is_wp_error($verification)) {
        return $verification;
    }

    update_option(CLATREE_OPT_SITE_ID, $site_id, false);
    update_option(CLATREE_OPT_API_SECRET, $api_secret, false);
    delete_option(CLATREE_OPT_CONNECTION_NOTICE);

    if (!wp_next_scheduled(CLATREE_CRON_HOOK)) {
        wp_schedule_event(time(), 'hourly', CLATREE_CRON_HOOK);
    }
    if (!wp_next_scheduled(CLATREE_TEST_ORDER_RECOVERY_HOOK)) {
        wp_schedule_event(time() + 300, 'hourly', CLATREE_TEST_ORDER_RECOVERY_HOOK);
    }

    clatree_report_event('connector_connected', [
        'site_id' => $site_id,
    ], 'info');

    clatree_maybe_report_site_links();
    clatree_maybe_report_checkout_methods();
    clatree_maybe_report_checkout_fields();
    clatree_maybe_report_site_visibility();
    clatree_report_payment_issues();

    return true;
}

add_action('activated_plugin', function ($plugin) {
    clatree_report_event('plugin_activated', ['plugin' => $plugin], 'info');
});

add_action('deactivated_plugin', function ($plugin) {
    clatree_report_event('plugin_deactivated', ['plugin' => $plugin], 'info');
});

add_action('switch_theme', function ($new_name, $new_theme) {
    clatree_report_event('theme_switched', ['theme' => $new_name], 'info');
}, 10, 2);

function clatree_installed_core_version() {
    $file = ABSPATH . WPINC . '/version.php';

    if (is_readable($file)) {
        $wp_version = '';
        include $file;

        if (is_string($wp_version) && $wp_version !== '') {
            return $wp_version;
        }
    }

    return isset($GLOBALS['wp_version']) ? (string) $GLOBALS['wp_version'] : '';
}

function clatree_current_versions() {
    $plugins = array();
    $themes  = array();

    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if (function_exists('get_plugins')) {
        foreach (get_plugins() as $file => $data) {
            if (!empty($data['Version'])) {
                $plugins[$file] = (string) $data['Version'];
            }
        }
    }

    if (function_exists('wp_get_themes')) {
        foreach (wp_get_themes() as $stylesheet => $theme) {
            $version = $theme->get('Version');
            if ($version) {
                $themes[$stylesheet] = (string) $version;
            }
        }
    }

    return array(
        'plugins' => $plugins,
        'themes'  => $themes,
        'core'    => clatree_installed_core_version(),
    );
}

function clatree_stored_versions() {
    $stored = get_option(CLATREE_OPT_VERSION_SNAPSHOT, array());

    if (!is_array($stored)) {
        return array('plugins' => array(), 'themes' => array(), 'core' => '');
    }

    return array(
        'plugins' => isset($stored['plugins']) && is_array($stored['plugins']) ? $stored['plugins'] : array(),
        'themes'  => isset($stored['themes']) && is_array($stored['themes']) ? $stored['themes'] : array(),
        'core'    => isset($stored['core']) ? (string) $stored['core'] : '',
    );
}

function clatree_refresh_version_snapshot() {
    if (!did_action('init')) {
        add_action('init', 'clatree_refresh_version_snapshot');

        return;
    }

    update_option(CLATREE_OPT_VERSION_SNAPSHOT, clatree_current_versions(), false);
}

function clatree_previous_version($type, $path) {
    $stored = clatree_stored_versions();
    $key    = $type === 'theme' ? 'themes' : 'plugins';

    return isset($stored[$key][$path]) && $stored[$key][$path] !== ''
        ? (string) $stored[$key][$path]
        : null;
}

function clatree_updated_items($data) {
    $type = isset($data['type']) ? $data['type'] : '';

    $paths = [];
    foreach (['plugins', 'themes', 'plugin', 'theme'] as $key) {
        if (!empty($data[$key])) {
            $paths = array_merge($paths, (array) $data[$key]);
        }
    }

    if ($paths === []) {
        return [];
    }

    if ($type === 'plugin' && !function_exists('get_plugin_data')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $items = [];

    foreach (array_unique($paths) as $path) {
        $item = ['file' => $path];

        $from = clatree_previous_version($type, $path);
        if ($from !== null) {
            $item['from'] = $from;
        }

        if ($type === 'plugin' && function_exists('get_plugin_data')) {
            $info = @get_plugin_data(WP_PLUGIN_DIR . '/' . $path, false, false);
            if (!empty($info['Name'])) {
                $item['name'] = $info['Name'];
            }
            if (!empty($info['Version'])) {
                $item['version'] = $info['Version'];
            }
        } elseif ($type === 'theme' && function_exists('wp_get_theme')) {
            $theme = wp_get_theme($path);
            if ($theme->exists()) {
                $item['name'] = $theme->get('Name');
                $item['version'] = $theme->get('Version');
            }
        }

        $items[] = $item;
    }

    return $items;
}

add_action('upgrader_process_complete', function ($upgrader, $data) {
    if (!isset($data['type'])) {
        return;
    }

    $items = clatree_updated_items($data);

    $core = null;
    if ($data['type'] === 'core') {
        $stored = clatree_stored_versions();
        $to     = clatree_installed_core_version();

        if ($stored['core'] !== '' || $to !== '') {
            $core = array_filter(
                array('from' => $stored['core'], 'to' => $to),
                function ($value) { return $value !== ''; }
            );
        }
    }

    clatree_report_event('update_complete', [
        'type'   => $data['type'],
        'action' => $data['action'] ?? null,
        'items'  => $items === [] ? null : $items,
        'core'   => $core,
        'is_clatree' => (bool) array_filter($items, function ($item) {
            return isset($item['file']) && strpos($item['file'], 'clatree-connector') !== false;
        }),
    ], 'info');

    clatree_refresh_version_snapshot();
}, 10, 2);

add_action(CLATREE_CRON_HOOK, 'clatree_hourly_report');

function clatree_hourly_report() {
    update_option(CLATREE_OPT_LAST_CRON_RUN, current_time('mysql'), false);

    if (!clatree_is_connected()) {

        wp_clear_scheduled_hook(CLATREE_CRON_HOOK);
        return;
    }

    if (clatree_refresh_connection_status() === false) {
        return;
    }

    clatree_maybe_report_site_links();
    clatree_maybe_report_checkout_methods();
    clatree_maybe_report_checkout_fields();
    clatree_maybe_report_site_visibility();
    clatree_report_payment_issues();
    clatree_maybe_report_transactions();
    clatree_sweep_test_orders();
    clatree_refresh_version_snapshot();
}

add_action('rest_api_init', function () {
    $routes = [
        '/scan'         => 'clatree_handle_scan_trigger',
        '/status'       => 'clatree_handle_status_check',
        '/order-status' => 'clatree_handle_order_status',
    ];

    foreach ($routes as $route => $callback) {
        register_rest_route('clatree/v1', $route, [
            'methods'             => 'POST',
            'callback'            => $callback,
            'permission_callback' => 'clatree_rest_request_is_signed',
        ]);
    }
});

function clatree_rest_request_is_signed(WP_REST_Request $request) {
    if (!clatree_is_connected()) {
        return new WP_Error('clatree_not_connected', 'This site is not connected to Clatree.', ['status' => 403]);
    }

    $signature = $request->get_header('X-Clatree-Signature');
    $timestamp = $request->get_header('X-Clatree-Timestamp');

    if (!$signature || !$timestamp) {
        return new WP_Error('clatree_missing_signature', 'Missing signature or timestamp.', ['status' => 400]);
    }

    if (!clatree_verify_incoming_request($request->get_body(), clatree_get_api_secret(), $signature, $timestamp)) {
        return new WP_Error('clatree_invalid_signature', 'Invalid, stale, or replayed request.', ['status' => 401]);
    }

    return true;
}

function clatree_handle_order_status(WP_REST_Request $request) {
    $body = $request->get_body();

    if (!function_exists('wc_get_order')) {
        return new WP_REST_Response(['error' => 'WooCommerce is not active.'], 409);
    }

    $payload   = json_decode($body, true);
    $requested = (is_array($payload) && isset($payload['order_ids']) && is_array($payload['order_ids']))
        ? $payload['order_ids']
        : [];

    $requested = array_slice(array_values(array_unique(array_map('strval', $requested))), 0, 100);

    $orders = [];

    foreach ($requested as $orderId) {
        if ($orderId === '' || !ctype_digit($orderId)) {
            continue;
        }

        $order = wc_get_order($orderId);

        if (!$order) {
            $orders[] = [
                'order_id'     => $orderId,
                'order_number' => $orderId,
                'status'       => 'deleted',
            ];
            continue;
        }

        $orders[] = [
            'order_id'     => $orderId,
            'order_number' => (string) $order->get_order_number(),
            'status'       => $order->get_status(),
        ];
    }

    return new WP_REST_Response([
        'status'  => 'ok',
        'version' => CLATREE_CONNECTOR_VERSION,
        'orders'  => $orders,
    ], 200);
}

function clatree_handle_status_check(WP_REST_Request $request) {
    $body = $request->get_body();

    $response = [
        'status'  => 'connected',
        'version' => CLATREE_CONNECTOR_VERSION,
        'network' => clatree_multisite_info(),
        'test_orders' => clatree_test_order_cleanup_status(),
        'visibility' => clatree_site_visibility(),
    ];

    $payload = json_decode($body, true);
    if (is_array($payload) && isset($payload['run_id'])) {
        $run = clatree_test_orders_for_run(
            (string) $payload['run_id'],
            isset($payload['email_sha256']) ? (string) $payload['email_sha256'] : ''
        );
        if ($run !== null) {
            $response['test_orders']['run'] = $run;
        }
    }

    return new WP_REST_Response($response, 200);
}

function clatree_test_order_cleanup_status() {
    $log = get_option(CLATREE_OPT_DELETED_TEST_ORDERS, []);
    $log = is_array($log) ? $log : [];

    $awaiting = 0;
    if (function_exists('wc_get_orders')) {
        $orders = wc_get_orders([
            'limit'      => 50,
            'status'     => 'cancelled',
            'meta_key'   => '_clatree_test_cleanup',
            'meta_value' => 'delete',
            'return'     => 'ids',
        ]);
        $awaiting = is_array($orders) ? count($orders) : 0;
    }

    return [
        'deleted'           => array_slice($log, 0, 10),
        'deleted_total'     => count($log),
        'awaiting_deletion' => $awaiting,
    ];
}

function clatree_describe_test_order($order) {
    return [
        'order_number' => (string) $order->get_order_number(),
        'status'       => (string) $order->get_status(),
        'created_at'   => $order->get_date_created() ? $order->get_date_created()->date('c') : null,
        'cleanup'      => clatree_order_is_marked_for_deletion($order) ? 'delete' : 'cancel',
    ];
}

function clatree_test_orders_for_run($run_id, $email_hash = '', $within_seconds = 1200) {
    if (!function_exists('wc_get_orders') || !is_string($run_id) || $run_id === '') {
        return null;
    }

    if (!preg_match('/^[A-Za-z0-9-]{8,80}$/', $run_id)) {
        return null;
    }

    $marked = [];
    $orders = wc_get_orders([
        'limit'      => 10,
        'meta_key'   => '_clatree_test_run_id',
        'meta_value' => $run_id,
    ]);

    foreach ((array) $orders as $order) {
        if (!is_a($order, 'WC_Order') || (string) $order->get_meta('_clatree_test_run_id', true) !== $run_id) {
            continue;
        }
        $marked[] = clatree_describe_test_order($order);
    }

    $unmarked = [];
    if (preg_match('/^[a-f0-9]{64}$/', strtolower((string) $email_hash))) {
        $email_hash = strtolower($email_hash);
        $cutoff = time() - max(60, (int) $within_seconds);

        $recent = wc_get_orders([
            'limit'        => 20,
            'date_created' => '>' . $cutoff,
            'orderby'      => 'date',
            'order'        => 'DESC',
        ]);

        foreach ((array) $recent as $order) {
            if (!is_a($order, 'WC_Order') || clatree_order_is_test($order)) {
                continue;
            }

            $created = $order->get_date_created();
            if (!$created || $created->getTimestamp() < $cutoff) {
                continue;
            }

            $billing = strtolower(trim((string) $order->get_billing_email()));
            if ($billing === '' || !hash_equals($email_hash, hash('sha256', $billing))) {
                continue;
            }

            $unmarked[] = clatree_describe_test_order($order);
        }
    }

    return [
        'run_id'                     => $run_id,
        'marked'                     => $marked,
        'unmarked_matching_address'  => $unmarked,
    ];
}

function clatree_handle_scan_trigger(WP_REST_Request $request) {
    clatree_report_payment_issues();
    clatree_maybe_report_transactions();
    clatree_sweep_test_orders();

    $links   = clatree_detect_site_links();
    $methods = clatree_detect_checkout_methods();

    return new WP_REST_Response([
        'status'  => 'scanned',
        'links'   => $links,
        'methods' => $methods,
    ], 200);
}

function clatree_report_event($type, $details, $severity = 'info') {
    if (!clatree_is_connected()) {
        return;
    }
    clatree_log_event($type, $details, $severity);
    clatree_send_webhook($type, $details, $severity);
}

function clatree_log_event($type, $details, $severity = 'info') {
    $log = get_option(CLATREE_OPT_EVENT_LOG, []);
    array_unshift($log, [
        'type'      => $type,
        'severity'  => $severity,
        'details'   => $details,
        'timestamp' => current_time('mysql'),
    ]);
    $log = array_slice($log, 0, CLATREE_MAX_LOG_ENTRIES);
    update_option(CLATREE_OPT_EVENT_LOG, $log, false);
}

function clatree_send_webhook($type, $details, $severity = 'info') {
    if (!clatree_is_connected()) {
        return;
    }

    $payload = wp_json_encode([
        'site_id'   => clatree_get_site_id(),
        'site'      => home_url(),
        'type'      => $type,
        'severity'  => $severity,
        'details'   => $details,
        'timestamp' => gmdate('c'),
        'version'   => CLATREE_CONNECTOR_VERSION,
        'network'   => clatree_multisite_info(),
        'visibility' => clatree_site_visibility(),
    ]);

    $signed = clatree_sign_request($payload, clatree_get_api_secret());
    $headers = [
        'Content-Type'          => 'application/json',
        'X-Clatree-Signature'  => $signed['signature'],
        'X-Clatree-Site-Id'    => clatree_get_site_id(),
        'X-Clatree-Timestamp'  => $signed['timestamp'],
    ];

    wp_remote_post(CLATREE_DASHBOARD_WEBHOOK_URL, [
        'headers'  => $headers,
        'body'     => $payload,
        'timeout'  => 10,
        'blocking' => false,
    ]);
}

function clatree_clear_local_license($reason = null) {
    delete_option(CLATREE_OPT_SITE_ID);
    delete_option(CLATREE_OPT_API_SECRET);
    delete_option(CLATREE_OPT_DETECTED_LINKS);
    delete_option(CLATREE_OPT_DETECTED_METHODS);
    wp_clear_scheduled_hook(CLATREE_CRON_HOOK);
    wp_clear_scheduled_hook(CLATREE_TEST_ORDER_RECOVERY_HOOK);

    if ($reason === 'revoked' || $reason === 'site_mismatch') {
        update_option(CLATREE_OPT_CONNECTION_NOTICE, $reason, false);
    } else {
        delete_option(CLATREE_OPT_CONNECTION_NOTICE);
    }
}
