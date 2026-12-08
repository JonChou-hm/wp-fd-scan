<?php
/**
 * Plugin Name: Shiprazor Shipping Price
 * Plugin URI: https://shiprazor.com/
 * Description: A WooCommerce plugin for calculating dynamic shipping rates using Shiprazor's API.
 * Version: 3.0.8
 * Author: Team Shiprazor
 * Author URI: https://shiprazor.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shiprazor-shipping-price
 * Domain Path: /
 *
 * @package shiprazor-shipping-price
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('SSPSSP_PLUGIN_FILE')) {
    define('SSPSSP_PLUGIN_FILE', __FILE__);
}
if (!defined('SSPSSP_PLUGIN_DIR')) {
    define('SSPSSP_PLUGIN_DIR', plugin_dir_path(SSPSSP_PLUGIN_FILE));
}
if (!defined('SSPSSP_PLUGIN_URL')) {
    define('SSPSSP_PLUGIN_URL', plugin_dir_url(SSPSSP_PLUGIN_FILE));
}

if (!defined('SSPSSP_PLUGIN_VERSION')) {
    define('SSPSSP_PLUGIN_VERSION', '3.0.8');
}

if (!defined('SSPSSP_SERVER_MODE_STAGING')) {
    define('SSPSSP_SERVER_MODE_STAGING', 'staging');
}
if (!defined('SSPSSP_SERVER_MODE_PRODUCTION')) {
    define('SSPSSP_SERVER_MODE_PRODUCTION', 'production');
}

if (!defined('SSPSSP_SERVER_MODE')) {
    define('SSPSSP_SERVER_MODE', SSPSSP_SERVER_MODE_PRODUCTION);
}

switch (SSPSSP_SERVER_MODE) {

    case SSPSSP_SERVER_MODE_STAGING:
        $sspssp_api_base_url     = 'https://staging.shiprazor.com';
        $sspssp_app_base_url     = 'https://staging-app.shiprazor.com';
        $sspssp_webhook_base_url = 'https://staging.shiprazor.com';
        break;

    case SSPSSP_SERVER_MODE_PRODUCTION:
    default:
        $sspssp_api_base_url     = 'https://shiprazor.com';
        $sspssp_app_base_url     = 'https://app.shiprazor.com';
        $sspssp_webhook_base_url = 'https://shiprazor.com';
        break;
}

if (!defined('SSPSSP_RATES_API_URL')) {
    define('SSPSSP_RATES_API_URL', $sspssp_api_base_url . '/api/rates/woocommerce-checkout-rates');
}
if (!defined('SSPSSP_SIGNIN_URL')) {
    define('SSPSSP_SIGNIN_URL', $sspssp_app_base_url . '/signin');
}
if (!defined('SSPSSP_CONNECT_WEBHOOK_URL')) {
    define('SSPSSP_CONNECT_WEBHOOK_URL', $sspssp_webhook_base_url . '/api/auth/woocommerce-app-install');
}
if (!defined('SSPSSP_FALLBACK_APP_INSTALL_ID')) {
    define('SSPSSP_FALLBACK_APP_INSTALL_ID', 'HardCode123');
}
unset($sspssp_api_base_url, $sspssp_app_base_url, $sspssp_webhook_base_url);

if (!defined('SSPSSP_CUSTOM_ORDER_STATUS_SHIPPED')) {
    define('SSPSSP_CUSTOM_ORDER_STATUS_SHIPPED', 'shipped');
}

if (!defined('SSPSSP_SHIPPING_METHOD_ID')) {
    define('SSPSSP_SHIPPING_METHOD_ID', 'shiprazor_shipping');
}

/**
 * @return bool
 */
function sspssp_is_woocommerce_active() {
    return in_array(
        'woocommerce/woocommerce.php',
        apply_filters('active_plugins', get_option('active_plugins')),
        true
    );
}


/**
 * Add Shiprazor shipping method instance to every WooCommerce shipping zone (including "Rest of the world").
 */
function sspssp_add_shiprazor_method_to_all_shipping_zones() {
    if (!class_exists('WooCommerce') || !class_exists('WC_Shipping_Zone')) {
        return;
    }

    if (!function_exists('WC') || !WC()->shipping()) {
        return;
    }

    $available_methods = WC()->shipping()->get_shipping_methods();
    if (empty($available_methods[SSPSSP_SHIPPING_METHOD_ID])) {
        return;
    }

    $zone_ids = array(0);

    if (class_exists('WC_Shipping_Zones')) {
        foreach (WC_Shipping_Zones::get_zones() as $zone_data) {
            if (!empty($zone_data['zone_id'])) {
                $zone_ids[] = (int) $zone_data['zone_id'];
            }
        }
    }

    $zone_ids = array_unique($zone_ids);

    foreach ($zone_ids as $zone_id) {
        sspssp_add_shiprazor_method_to_shipping_zone((int) $zone_id);
    }

    sspssp_repair_shiprazor_shipping_method_instances();
}

/**
 * @param int|WC_Shipping_Zone $zone_or_id Zone object or zone ID.
 */
function sspssp_add_shiprazor_method_to_shipping_zone($zone_or_id) {
    if (!class_exists('WC_Shipping_Zone')) {
        return;
    }

    $zone = $zone_or_id instanceof WC_Shipping_Zone ? $zone_or_id : new WC_Shipping_Zone((int) $zone_or_id);

    foreach ($zone->get_shipping_methods(true) as $method) {
        if (isset($method->id) && SSPSSP_SHIPPING_METHOD_ID === $method->id) {
            return;
        }
    }

    $instance_id = $zone->add_shipping_method(SSPSSP_SHIPPING_METHOD_ID);
    if ($instance_id) {
        sspssp_set_default_shipping_instance_settings($instance_id);
    }
}

/**
 * Default instance settings so zone list and checkout show a name (avoids blank / invalid method).
 *
 * @param int $instance_id Shipping method instance ID.
 */
function sspssp_set_default_shipping_instance_settings($instance_id) {
    $instance_id = absint($instance_id);
    if (!$instance_id) {
        return;
    }

    $option_key = 'woocommerce_' . SSPSSP_SHIPPING_METHOD_ID . '_' . $instance_id . '_settings';
    $settings   = get_option($option_key, array());
    if (!is_array($settings)) {
        $settings = array();
    }

    $changed = false;

    if (empty($settings['title'])) {
        $settings['title'] = __('Shiprazor Shipping', 'shiprazor-shipping-price');
        $changed           = true;
    }

    if (!isset($settings['enabled'])) {
        $settings['enabled'] = 'yes';
        $changed             = true;
    }

    if ($changed) {
        update_option($option_key, $settings);
    }
}

/**
 * Fill in missing titles on existing zone instances (e.g. after auto-add before defaults existed).
 */
function sspssp_repair_shiprazor_shipping_method_instances() {
    if (!class_exists('WC_Shipping_Zone')) {
        return;
    }

    $zone_ids = array(0);

    if (class_exists('WC_Shipping_Zones')) {
        foreach (WC_Shipping_Zones::get_zones() as $zone_data) {
            if (!empty($zone_data['zone_id'])) {
                $zone_ids[] = (int) $zone_data['zone_id'];
            }
        }
    }

    foreach (array_unique($zone_ids) as $zone_id) {
        $zone = new WC_Shipping_Zone((int) $zone_id);

        foreach ($zone->get_shipping_methods(true) as $instance_id => $method) {
            if (!is_object($method) || empty($method->id) || SSPSSP_SHIPPING_METHOD_ID !== $method->id) {
                continue;
            }

            $resolved_instance_id = absint($instance_id);
            if (!$resolved_instance_id && !empty($method->instance_id)) {
                $resolved_instance_id = absint($method->instance_id);
            }

            if ($resolved_instance_id) {
                sspssp_set_default_shipping_instance_settings($resolved_instance_id);
            }
        }
    }
}

function sspssp_activate_plugin() {
    if (!class_exists('WooCommerce')) {
        return;
    }

    sspssp_add_shiprazor_method_to_all_shipping_zones();
}

register_activation_hook(SSPSSP_PLUGIN_FILE, 'sspssp_activate_plugin');


// Check if WooCommerce is active
if (sspssp_is_woocommerce_active()) {

    add_action('woocommerce_shipping_init', 'sspssp_shiprazor_custom_shipping_method_init');

/**
 * Register custom WooCommerce order status: Shipped (after Processing).
 */
function sspssp_register_ship_order_status() {
    register_post_status(
        'wc-shipped',
        array(
            'label'                     => _x('Shipped', 'Order status', 'shiprazor-shipping-price'),
            'public'                    => true,
            'show_in_admin_all_list'    => true,
            'show_in_admin_status_list' => true,
            'exclude_from_search'       => false,
            'label_count'               => _n_noop(
                'Shipped <span class="count">(%s)</span>',
                'Shipped <span class="count">(%s)</span>',
                'shiprazor-shipping-price'
            ),
        )
    );
}
add_action('init', 'sspssp_register_ship_order_status');

/**
 * @param array<string, string> $statuses Order statuses.
 * @return array<string, string>
 */
function sspssp_add_ship_order_status($statuses) {
    $new_statuses = array();

    foreach ($statuses as $key => $label) {
        $new_statuses[$key] = $label;

        if ($key === 'wc-processing') {
            $new_statuses['wc-shipped'] = _x('Shipped', 'Order status', 'shiprazor-shipping-price');
        }
    }

    return $new_statuses;
}
add_filter('wc_order_statuses', 'sspssp_add_ship_order_status');

/**
 * Add a Shiprazor column to the WooCommerce orders list (legacy posts and HPOS).
 *
 * @param array<string, string> $columns Order list columns.
 * @return array<string, string>
 */
function sspssp_add_shiprazor_order_column($columns) {
    $new_columns = array();

    foreach ($columns as $key => $label) {
        $new_columns[$key] = $label;

        if ('order_status' === $key) {
            $new_columns['sspssp_shiprazor'] = __('Shiprazor', 'shiprazor-shipping-price');
        }
    }

    if (!isset($new_columns['sspssp_shiprazor'])) {
        $new_columns['sspssp_shiprazor'] = __('Shiprazor', 'shiprazor-shipping-price');
    }

    return $new_columns;
}
add_filter('manage_edit-shop_order_columns', 'sspssp_add_shiprazor_order_column');
add_filter('manage_woocommerce_page_wc-orders_columns', 'sspssp_add_shiprazor_order_column');

/**
 * @param WC_Order|int $order_or_id Order object (HPOS) or post ID (legacy).
 */
function sspssp_render_shiprazor_order_column($column, $order_or_id) {
    if ('sspssp_shiprazor' !== $column) {
        return;
    }

    $order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order($order_or_id);
    if (!$order) {
        echo '<span class="sspssp-tracking-empty">&mdash;</span>';
        return;
    }

    $sync_url     = sspssp_order_meta_url($order, 'shiprazor_sync_url');
    $tracking_url = sspssp_order_meta_url($order, 'tracking_url');

    if ('' === $sync_url && '' === $tracking_url) {
        echo '<span class="sspssp-tracking-empty">&mdash;</span>';
        return;
    }

    echo '<span class="sspssp-order-actions" style="display:inline-flex;align-items:center;gap:8px;">';
    if ('' !== $sync_url) {
        echo '<a class="button button-small button-primary sspssp-open-button" href="' . esc_url($sync_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Open', 'shiprazor-shipping-price') . '</a>';
    }
    if ('' !== $tracking_url) {
        echo '<a class="button button-small button-secondary sspssp-track-button" href="' . esc_url($tracking_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Track', 'shiprazor-shipping-price') . '</a>';
    }
    echo '</span>';
}

/**
 * @param WC_Order $order    Order.
 * @param string   $meta_key Order meta key.
 * @return string Safe URL, or an empty string when the meta is missing or not a URL.
 */
function sspssp_order_meta_url($order, $meta_key) {
    $value = $order->get_meta($meta_key, true);
    if (!is_string($value)) {
        return '';
    }

    return esc_url(trim($value));
}
add_action('manage_shop_order_posts_custom_column', 'sspssp_render_shiprazor_order_column', 10, 2);
add_action('manage_woocommerce_page_wc-orders_custom_column', 'sspssp_render_shiprazor_order_column', 10, 2);

/**
 * Orders list screen only (not the single-order editor).
 *
 * @param string $hook Current admin page hook.
 */
function sspssp_is_orders_list_screen($hook) {
    if ('edit.php' === $hook) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $post_type = isset($_GET['post_type']) ? sanitize_text_field(wp_unslash($_GET['post_type'])) : '';
        return 'shop_order' === $post_type;
    }

    if ('woocommerce_page_wc-orders' !== $hook) {
        return false;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $action = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '';

    return !in_array($action, array('edit', 'new'), true);
}

/**
 * @param string $hook Current admin page hook.
 */
function sspssp_enqueue_orders_list_assets($hook) {
    if (!sspssp_is_orders_list_screen($hook)) {
        return;
    }

    wp_enqueue_style(
        'sspssp-admin-style',
        SSPSSP_PLUGIN_URL . 'assets/css/admin-style.css',
        array(),
        '1.1.0'
    );
}
add_action('admin_enqueue_scripts', 'sspssp_enqueue_orders_list_assets');

/**
 * Ensure Shiprazor exists in all zones after plugin update (without re-activate) and when a new zone is saved.
 *
 * Guarded against wp_doing_ajax(): admin-ajax.php fires admin_init for EVERY
 * request routed through it, including front-end AJAX calls (variation
 * lookups, customize-button handlers, etc.), not just wp-admin page loads.
 * Running the shipping-zone sync there was breaking those front-end AJAX
 * responses and made products look "unavailable" / out of stock.
 */
function sspssp_maybe_sync_shiprazor_shipping_zones() {
    if (!is_admin() || wp_doing_ajax()) {
        return;
    }

    if (get_option('sspssp_shipping_zones_synced', '') === SSPSSP_PLUGIN_VERSION) {
        return;
    }

    sspssp_add_shiprazor_method_to_all_shipping_zones();
    sspssp_repair_shiprazor_shipping_method_instances();
    update_option('sspssp_shipping_zones_synced', SSPSSP_PLUGIN_VERSION);
}
add_action('admin_init', 'sspssp_maybe_sync_shiprazor_shipping_zones');

/**
 * @param WC_Shipping_Zone $zone Shipping zone.
 */
function sspssp_on_shipping_zone_saved($zone) {
    if (!$zone instanceof WC_Shipping_Zone) {
        return;
    }
    sspssp_add_shiprazor_method_to_shipping_zone($zone);
}
add_action('woocommerce_shipping_zone_after_save', 'sspssp_on_shipping_zone_saved');

/**
 * Same wp_doing_ajax() guard as sspssp_maybe_sync_shiprazor_shipping_zones() above — see that
 * function's docblock for why this must not run during admin-ajax.php requests.
 */
function sspssp_maybe_repair_shipping_instances() {
    if (!is_admin() || wp_doing_ajax() || !current_user_can('manage_woocommerce')) {
        return;
    }

    if ('1' === get_option('sspssp_shipping_instances_repaired', '')) {
        return;
    }

    sspssp_repair_shiprazor_shipping_method_instances();
    update_option('sspssp_shipping_instances_repaired', '1');
}
add_action('admin_init', 'sspssp_maybe_repair_shipping_instances', 5);

/**
 * Zone-enabled methods are hidden from Shipping sub-tabs by default — add Shiprazor (Connect) back.
 *
 * @param array<string, string> $sections Shipping settings sections.
 * @return array<string, string>
 */
function sspssp_add_shiprazor_shipping_settings_section($sections) {
    $sections[SSPSSP_SHIPPING_METHOD_ID] = __('Shiprazor', 'shiprazor-shipping-price');
    return $sections;
}
add_filter('woocommerce_get_sections_shipping', 'sspssp_add_shiprazor_shipping_settings_section');

/**
 * WooCommerce skips global settings UI for zone methods unless "settings" is supported.
 *
 * @param bool               $supported Whether the feature is supported.
 * @param string             $feature   Feature name.
 * @param WC_Shipping_Method $method    Shipping method instance.
 * @return bool
 */
function sspssp_shiprazor_supports_global_settings($supported, $feature, $method) {
    if ('settings' !== $feature || !is_object($method) || SSPSSP_SHIPPING_METHOD_ID !== $method->id) {
        return $supported;
    }

    if (!is_admin()) {
        return $supported;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $section = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : '';

    if (SSPSSP_SHIPPING_METHOD_ID === $section) {
        return true;
    }

    return $supported;
}
add_filter('woocommerce_shipping_method_supports', 'sspssp_shiprazor_supports_global_settings', 10, 3);

/**
 * Add a "Settings" link on the Plugins list page that opens the Shiprazor shipping method settings.
 *
 * @param array<int, string> $links Plugin action links.
 * @return array<int, string>
 */
function sspssp_add_plugin_settings_link($links) {
    $settings_url  = admin_url('admin.php?page=wc-settings&tab=shipping&section=shiprazor_shipping');
    $settings_link = '<a href="' . esc_url($settings_url) . '">' . esc_html__('Settings', 'shiprazor-shipping-price') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(SSPSSP_PLUGIN_FILE), 'sspssp_add_plugin_settings_link');

/**
 * @param string $hook Current admin page hook.
 */
function sspssp_enqueue_admin_styles($hook) {
    if (strpos($hook, 'woocommerce_page_wc-settings') === false) {
        return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $section = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : '';
    if (SSPSSP_SHIPPING_METHOD_ID !== $section) {
        return;
    }

    wp_enqueue_style(
        'sspssp-admin-style',
        SSPSSP_PLUGIN_URL . 'assets/css/admin-style.css',
        array(),
        '1.0.7'
    );
    wp_enqueue_script(
        'sspssp-admin-script',
        SSPSSP_PLUGIN_URL . 'assets/js/admin-script.js',
        array('jquery'),
        '1.0.5',
        true
    );
    wp_localize_script(
        'sspssp-admin-script',
        'sspsspAdmin',
        array(
            'ajaxUrl'        => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('sspssp_connect_shiprazor'),
            'connecting'     => esc_html__('Generating API keys...', 'shiprazor-shipping-price'),
            'connectLabel'   => esc_html__('Connect with Shiprazor', 'shiprazor-shipping-price'),
            'reconnectLabel' => esc_html__('Regenerate API Keys', 'shiprazor-shipping-price'),
            'confirmRegen'   => esc_html__('This will revoke the existing API keys and generate new ones. Continue?', 'shiprazor-shipping-price'),
        )
    );
}
add_action('admin_enqueue_scripts', 'sspssp_enqueue_admin_styles');


/**
 * AJAX handler: generate WooCommerce REST API keys with read/write access.
 */
function sspssp_generate_wc_api_keys() {
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(
            array('message' => esc_html__('You do not have permission to perform this action.', 'shiprazor-shipping-price')),
            403
        );
    }

    check_ajax_referer('sspssp_connect_shiprazor', 'nonce');

    global $wpdb;

    $settings   = get_option('woocommerce_shiprazor_shipping_settings', array());
    $old_key_id = isset($settings['wc_key_id']) ? absint($settings['wc_key_id']) : 0;

    $user_id     = get_current_user_id();
    $description = 'Shiprazor Integration';
    $permissions = 'read_write';

    if ($old_key_id) {
        $wpdb->delete(
            $wpdb->prefix . 'woocommerce_api_keys',
            array('key_id' => $old_key_id),
            array('%d')
        );
    }

    $wpdb->delete(
        $wpdb->prefix . 'woocommerce_api_keys',
        array('description' => $description),
        array('%s')
    );
    $consumer_key    = 'ck_' . wc_rand_hash();
    $consumer_secret = 'cs_' . wc_rand_hash();

    $inserted = $wpdb->insert(
        $wpdb->prefix . 'woocommerce_api_keys',
        array(
            'user_id'         => $user_id,
            'description'     => $description,
            'permissions'     => $permissions,
            'consumer_key'    => wc_api_hash($consumer_key),
            'consumer_secret' => $consumer_secret,
            'truncated_key'   => substr($consumer_key, -7),
        ),
        array('%d', '%s', '%s', '%s', '%s', '%s')
    );

    if (!$inserted) {
        wp_send_json_error(
            array('message' => esc_html__('Failed to generate API keys. Please try again.', 'shiprazor-shipping-price'))
        );
    }

    $key_id = $wpdb->insert_id;

    $store_url = wp_parse_url(home_url(), PHP_URL_HOST);

    $webhook_payload = array(
        'storeName'      => $store_url,
        'consumerKey'    => $consumer_key,
        'consumerSecret' => $consumer_secret,
        'pluginVersion'  => SSPSSP_PLUGIN_VERSION,
        'serverMode'     => SSPSSP_SERVER_MODE,
    );

    $webhook_response = wp_remote_post(
        SSPSSP_CONNECT_WEBHOOK_URL,
        array(
            'method'  => 'POST',
            'timeout' => 30,
            'headers' => array('Content-Type' => 'application/json'),
            'body'    => wp_json_encode($webhook_payload),
        )
    );

    if (is_wp_error($webhook_response)) {
        wp_send_json_error(
            array('message' => esc_html__('API keys were generated, but connecting to Shiprazor failed. Please try again.', 'shiprazor-shipping-price'))
        );
    }

    $response_body = json_decode(wp_remote_retrieve_body($webhook_response), true);

    $woocommerceAppInstallId = SSPSSP_FALLBACK_APP_INSTALL_ID;
    if (is_array($response_body) && !empty($response_body['data']['woocommerceAppInstallId'])) {
        $woocommerceAppInstallId = $response_body['data']['woocommerceAppInstallId'];
    } elseif (is_array($response_body) && !empty($response_body['woocommerceAppInstallId'])) {
        $woocommerceAppInstallId = $response_body['woocommerceAppInstallId'];
    }

    unset($settings['consumer_secret']);
    $settings['consumer_key']       = $consumer_key;
    $settings['consumer_key_last5'] = substr($consumer_key, -5);
    $settings['wc_key_id']          = $key_id;
    $settings['app_id']             = $woocommerceAppInstallId;
    update_option('woocommerce_shiprazor_shipping_settings', $settings);

    $redirect_url = add_query_arg('wordpressAppInstallId', rawurlencode($woocommerceAppInstallId), SSPSSP_SIGNIN_URL);

    wp_send_json_success(
        array(
            'wordpressAppInstallId' => $woocommerceAppInstallId,
            'redirect_url'          => $redirect_url,
            'message'               => esc_html__('Connected successfully! Redirecting to Shiprazor...', 'shiprazor-shipping-price'),
        )
    );
}
add_action('wp_ajax_sspssp_generate_wc_api_keys', 'sspssp_generate_wc_api_keys');

    function sspssp_shiprazor_custom_shipping_method_init()
    {
        if (!class_exists('SSPSSP_Shiprazor_Shipping_Method')) {
            class SSPSSP_Shiprazor_Shipping_Method extends WC_Shipping_Method
            {

    /**
     * @param int $instance_id Shipping method instance ID within a zone.
     */
    public function __construct($instance_id = 0)
    {
        $this->id                 = SSPSSP_SHIPPING_METHOD_ID;
        $this->instance_id        = absint($instance_id);
        $this->method_title       = __('Shiprazor Shipping', 'shiprazor-shipping-price');
        $this->method_description = __('Live courier rates from Shiprazor at checkout.', 'shiprazor-shipping-price');
        $this->supports           = array(
            'shipping-zones',
            'instance-settings',
            'instance-settings-modal',
        );

        $this->init();

        $this->enabled = $this->get_option('enabled', 'yes');
        $this->title   = $this->get_option('title', $this->method_title);
    }

    function init()
    {
        if ($this->instance_id) {
            $this->sspssp_init_form_fields();
            $this->init_settings();
        } else {
            $this->form_fields = array();
            $this->init_settings();
            $this->sspssp_migrate_stored_credentials();
            $this->sspssp_sync_api_key_status();
            $this->sspssp_init_form_fields();
        }

        add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));

    }

    /**
     * If the WooCommerce REST API key we generated was revoked/deleted
     * (e.g. from WooCommerce > Settings > Advanced > REST API),
     * clear the stored credentials so the section shows as not connected.
     */
    /**
     * Keep the full consumer key (used elsewhere) but drop the stored
     * secret and make sure the last-5 display value is populated.
     */
    private function sspssp_migrate_stored_credentials()
    {
        $needs_update = false;

        if (!empty($this->settings['consumer_key']) && empty($this->settings['consumer_key_last5'])) {
            $this->settings['consumer_key_last5'] = substr($this->settings['consumer_key'], -5);
            $needs_update = true;
        }

        if (isset($this->settings['consumer_secret'])) {
            unset($this->settings['consumer_secret']);
            $needs_update = true;
        }

        if (!$needs_update) {
            return;
        }

        update_option(
            $this->get_option_key(),
            apply_filters('woocommerce_settings_api_sanitized_fields_' . $this->id, $this->settings)
        );
    }

    private function sspssp_sync_api_key_status()
    {
        $key_id = isset($this->settings['wc_key_id']) ? absint($this->settings['wc_key_id']) : 0;

        // Nothing stored, nothing to validate.
        if (!$key_id) {
            return;
        }

        global $wpdb;

        $exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT key_id FROM {$wpdb->prefix}woocommerce_api_keys WHERE key_id = %d",
                $key_id
            )
        );

        if ($exists) {
            return;
        }

        // Key was revoked elsewhere: clear our stored connection data.
        $this->settings['consumer_key']       = '';
        $this->settings['consumer_key_last5'] = '';
        $this->settings['app_id']             = '';
        $this->settings['wc_key_id']          = '';
        // Remove any legacy secret that may still be stored.
        unset($this->settings['consumer_secret']);

        update_option(
            $this->get_option_key(),
            apply_filters('woocommerce_settings_api_sanitized_fields_' . $this->id, $this->settings)
        );
    }

    function sspssp_init_form_fields()
    {
        if ($this->instance_id) {
            $this->form_fields = array(
                'title' => array(
                    'title'       => __('Method title', 'shiprazor-shipping-price'),
                    'type'        => 'text',
                    'description' => __('Shown to customers at checkout.', 'shiprazor-shipping-price'),
                    'default'     => __('Shiprazor Shipping', 'shiprazor-shipping-price'),
                    'desc_tip'    => true,
                ),
            );
            return;
        }

        $this->form_fields = array(
            'connect' => array(
                'title' => '',
                'type'  => 'connect_button',
            ),
        );
    }

    /**
     * Render only the settings fields (the connect card), without the
     * default method title and description heading.
     */
    public function admin_options()
    {
        if ($this->instance_id) {
            parent::admin_options();
            return;
        }

        echo '<table class="form-table">';
        echo $this->generate_settings_html($this->get_form_fields(), false);
        echo '</table>';
    }

    /**
     * Render the "Connect with Shiprazor" button in the settings.
     */
    public function generate_connect_button_html($key, $data)
    {
        $connection   = $this->sspssp_get_connection_settings();
        $key_last5    = isset($connection['consumer_key_last5']) ? $connection['consumer_key_last5'] : '';
        $is_connected = !empty($connection['wc_key_id']) && !empty($key_last5);
        $masked_key   = $is_connected ? 'ck_' . str_repeat('•', 8) . $key_last5 : '';

        ob_start();
        ?>
        <tr valign="top">
            <td colspan="2" class="forminp sspssp-connect-cell">
                <div class="sspssp-hero <?php echo $is_connected ? 'is-connected' : ''; ?>">
                    <div class="sspssp-hero__glow" aria-hidden="true"></div>

                    <div class="sspssp-hero__content">
                        <span class="sspssp-hero__badge">
                            <?php echo $is_connected
                                ? esc_html__('Connected', 'shiprazor-shipping-price')
                                : esc_html__('Shiprazor for WooCommerce', 'shiprazor-shipping-price'); ?>
                        </span>

                        <h2 class="sspssp-hero__title">
                            <?php echo $is_connected
                                ? esc_html__('Your store is shipping smarter.', 'shiprazor-shipping-price')
                                : esc_html__('Ship smarter. Deliver faster. Pay less.', 'shiprazor-shipping-price'); ?>
                        </h2>

                        <p class="sspssp-hero__desc">
                            <?php echo $is_connected
                                ? esc_html__('Shiprazor is connected to your store with read/write access. Live courier rates are now shown at checkout, and your orders sync automatically.', 'shiprazor-shipping-price')
                                : esc_html__('Connect your WooCommerce store to Shiprazor and unlock real-time rates from multiple couriers, automated order sync, and faster deliveries across South Africa — all from one dashboard.', 'shiprazor-shipping-price'); ?>
                        </p>

                        <ul class="sspssp-hero__features">
                            <li><span class="sspssp-hero__tick">&#10003;</span> <?php esc_html_e('Real-time rates from multiple couriers', 'shiprazor-shipping-price'); ?></li>
                            <li><span class="sspssp-hero__tick">&#10003;</span> <?php esc_html_e('Automated order sync &amp; tracking', 'shiprazor-shipping-price'); ?></li>
                            <li><span class="sspssp-hero__tick">&#10003;</span> <?php esc_html_e('Lower costs &amp; fewer failed deliveries', 'shiprazor-shipping-price'); ?></li>
                        </ul>

                        <div class="sspssp-hero__actions">
                            <button type="button"
                                    id="sspssp-connect-shiprazor"
                                    class="sspssp-hero__btn"
                                    data-connected="<?php echo $is_connected ? '1' : '0'; ?>">
                                <span class="sspssp-hero__btn-icon" aria-hidden="true">&#9889;</span>
                                <?php
                                echo $is_connected
                                    ? esc_html__('Regenerate API Keys', 'shiprazor-shipping-price')
                                    : esc_html__('Connect with Shiprazor', 'shiprazor-shipping-price');
                                ?>
                            </button>
                            <?php if ($is_connected) : ?>
                                <span class="sspssp-hero__connected-pill">
                                    <span class="sspssp-hero__dot" aria-hidden="true"></span>
                                    <?php esc_html_e('Active connection', 'shiprazor-shipping-price'); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($is_connected) : ?>
                            <div class="sspssp-hero__key">
                                <span class="sspssp-hero__key-label"><?php esc_html_e('Consumer Key', 'shiprazor-shipping-price'); ?></span>
                                <code class="sspssp-hero__key-value"><?php echo esc_html($masked_key); ?></code>
                            </div>
                        <?php endif; ?>

                        <p id="sspssp-connect-status" class="sspssp-connect-status" aria-live="polite"></p>

                        <p class="sspssp-hero__note">
                            <?php esc_html_e('Secure connection — your keys never leave your server unencrypted.', 'shiprazor-shipping-price'); ?>
                        </p>
                    </div>
                </div>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    /**
     * Connection credentials are stored on the global method settings; zone instances reuse them.
     *
     * @return array<string, mixed>
     */
    private function sspssp_get_connection_settings() {
        if (!empty($this->settings['consumer_key'])) {
            return $this->settings;
        }

        $global = get_option('woocommerce_shiprazor_shipping_settings', array());
        return is_array($global) ? $global : array();
    }


    public function calculate_shipping($package = array())
    {
        $connection = $this->sspssp_get_connection_settings();
        if (empty($connection['consumer_key'])) {
            return;
        }

        $destination_hash = md5(json_encode($package['destination']));

        $cached_data = WC()->session->get('shiprazor_estimations');

        $use_cache = false;
        if ($cached_data
            && isset($cached_data['data'])
            && isset($cached_data['destination_hash'])
            && $cached_data['destination_hash'] === $destination_hash
            && isset($cached_data['timestamp'])
            && (time() - $cached_data['timestamp'] < 180) // 3 min = 180 sec
        ) {
            // Use cached response if destination same & not expired
            $data = $cached_data['data'];
            $use_cache = true;
        }

        // Get store address details from WooCommerce settings
        $store_address = get_option('woocommerce_store_address');
        $store_address_2 = get_option('woocommerce_store_address_2');
        $store_city = get_option('woocommerce_store_city');
        $store_postcode = get_option('woocommerce_store_postcode');
        $store_country = wc_get_base_location()['country'];
        $store_state = wc_get_base_location()['state'];

        // Get the destination details
        $destination = $package['destination'];
        $destination_country = isset($destination['country']) ? $destination['country'] : '';
        $destination_state = isset($destination['state']) ? $destination['state'] : '';
        $destination_postcode = isset($destination['postcode']) ? $destination['postcode'] : '';
        $destination_city = isset($destination['city']) ? $destination['city'] : '';
        $destination_address = isset($destination['address']) ? $destination['address'] : '';
        $destination_address_2 = isset($destination['address_2']) ? $destination['address_2'] : '';
        // $destination_latitude= isset($destination['latitude'])? $destination['latitude']:'';
        // $destination_longitude= isset($destination['longitude'])? $destination['longitude']:'';

       $total_volumetric_weight = 0;
       $total_actual_weight = 0;
       $products = array();
       $dim_divisor = 5000; // You can change this based on your courier (common: 5000 or 6000)
      try {

        foreach ( $package['contents'] as $item ) {
            $product = $item['data'];
            $quantity = $item['quantity'];

            // Get product weight in store unit and convert to kg
            $weight_store_unit = floatval($product->get_weight());
            $weight = floatval(wc_get_weight($weight_store_unit, 'kg'));
            $total_actual_weight += $weight * $quantity;

            // Get dimensions in cm
            $length = floatval($product->get_length());
            $width = floatval($product->get_width());
            $height = floatval($product->get_height());

            if ( $length && $width && $height ) {
                $volumetric_weight = ( $length * $width * $height ) / $dim_divisor;
                $total_volumetric_weight += $volumetric_weight * $quantity;
            }

            $products[] = array(
                'id'       => $product->get_id(),
                'name'     => $product->get_name(),
                'sku'      => $product->get_sku(),
                'quantity' => $quantity,
                'unitPrice'    => $product->get_price(),
            );
          }
          $total_price = 0;
          foreach ($products as $product) {
            $total_price += $product['unitPrice'] * $product['quantity'];
          }
          // Use the greater of the two
          $final_weight = max($total_actual_weight, $total_volumetric_weight);
          // Define the request body for the API
          if ($total_actual_weight > 0 || $total_volumetric_weight > 0 ) {
                  $final_weight = max($total_actual_weight, $total_volumetric_weight);
          } else {
                  $final_weight = 5;
          }
        } catch (Exception $e) {
            // In case of any error during weight calculations, use default
            $final_weight = 5;
        }
    if (!$use_cache) {
        $body = array(
            "pluginVersion" => SSPSSP_PLUGIN_VERSION,
            "consumerKey" => $connection['consumer_key'],
            // if destination country not equals to store country then orderType is INTERNATIONAL
            "orderType" => $destination_country != $store_country ? "INTERNATIONAL" : "DOMESTIC",
            "buyerDetails" => array(
                "permanentAddress" => array(
                    "address" => $destination_address,
                    "houseNumberOrBuildingName" => "",
                    "suburb" => "",
                    "city" => $destination_city,
                    "country" => $destination_country,
                    "postalCode" => $destination_postcode

                ),
            ),
            "pickupDetails" => array(
                "addressLine1" => $store_address,
                "addressLine2" => $store_address_2,
                "suburb" => "",
                "city" => $store_city,
                "country" => $store_country,
                "postalCode" => $store_postcode,
                "warehouseAddressName"=>"wooCommerse default address",
                "firstName"=>"Automatically generated for WooCommerce price",
                "lastName"=>"NA",
                "contactNumber"=>"885577555",
                "emailId"=>"support@shiprazor.com"
                // "latitude" => 0.0,
                // "longitude" => 0.0,
            ),
            "orderDetails" => array(
                "totalWeight" => $final_weight,
                "products"  => array_values($products),
            ),
            "total_price" => $total_price,
        );


        $body_json = wp_json_encode($body);
        // URL switches with SSPSSP_SERVER_MODE (top of file).
        $response = wp_remote_post(SSPSSP_RATES_API_URL, array(
            'method' => 'POST',
            'body' => $body_json,
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'timeout' => 600,
        ));
        //  $this->log_to_frontend('Shiprazor API Request: ' . $body_json);
        //  error_log('Shiprazor API Request: ' . $body_json);
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            add_action('wp_footer', function() use ($error_message) {
                ?>
                    <script>
                        console.error("Shiprazor API Error:", <?php echo wp_json_encode($error_message); ?>);
                    </script>
                <?php
            });
            return;
        }

        $response_body = wp_remote_retrieve_body($response);

        $data = json_decode($response_body, true);
         // Save with timestamp + destination hash
        WC()->session->set('shiprazor_estimations', array(
            'data'             => $data,
            'destination_hash' => $destination_hash,
            'timestamp'        => time(),
        ));
    }

        if (isset($data['rates'])) {
            $rates = $data['rates'];

            foreach ($rates as $index => $rate) {

                $shipping_cost = floatval($rate['total_price']);

                $formatted_shipping_cost = number_format($shipping_cost, 2, '.', ',');
                $label = $rate['service_name'];
                // $pid= $rate['service_code'];


                $rate = array(
                    'id' => $this->id . '_' . $rate['service_name'] . '_' . $rate['deliveryPartnerType'],
                    'label' => $label,
                    'cost' => $formatted_shipping_cost,
                    'description' => $rate['description'],
                    'meta_data' => array(
                        'deliveryPartnerType'  => !empty($rate['deliveryPartnerType']) ? $rate['deliveryPartnerType'] : 'N/A',
                        'serviceType'  => !empty($rate['service_code']) ? $rate['service_code'] : 'N/A',
                        'pickupPoint'  => !empty($rate['service_code']) ? $rate['service_code'] : 'N/A',
                        'partnerServiceType'  => !empty($rate['service_code']) ? $rate['service_code'] : 'N/A',
                        'total_price'  => !empty($rate['total_price']) ? $rate['total_price'] : 'N/A',
                        'serviceCode'  => !empty($rate['service_code']) ? $rate['service_code'] : 'N/A',
                        'serviceName'  => !empty($rate['service_name']) ? $rate['service_name'] : 'N/A',
                    ),
                );
                $this->add_rate($rate);
            }
        }
    }
            }
        }
    }

    function sspssp_shiprazor_add_custom_shipping_method($methods) {
        $methods[SSPSSP_SHIPPING_METHOD_ID] = 'SSPSSP_Shiprazor_Shipping_Method';
        return $methods;
    }
    add_filter('woocommerce_shipping_methods', 'sspssp_shiprazor_add_custom_shipping_method');

}
