<?php
/**
 * Plugin Name: Zineps Shipping for WooCommerce
 * Requires Plugins: woocommerce
 * Plugin URI: https://zineps.com/
 * Description:  Adds Zineps Shipping method with API integration.
 * Version: 1.3.36
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Zineps Shipping
 * Author URI: https://www.zineps.com/about-us
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: zineps-shipping-for-woocommerce
 * Domain Path: /languages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

require_once plugin_dir_path(__FILE__) . 'includes/zineps-rest-api.php';
require_once plugin_dir_path(__FILE__) . 'includes/zineps-address-parser.php';
require_once plugin_dir_path(__FILE__) . 'includes/zineps-pickup-session.php';

add_action('init', 'zineps_load_textdomain');
function zineps_load_textdomain()
{
    load_plugin_textdomain(
        'zineps-shipping-for-woocommerce',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages'
    );
}


/*
================================================================================
SECTION I: PLUGIN INITIALIZATION & CONSTANTS
--------------------------------------------------------------------------------
This section handles the initial setup, like defining constants based on
plugin settings.
================================================================================
*/

/**
 * Define the Zineps API base URL based on the selected mode (Live/Sandbox).
 * This runs early to ensure the constant is available throughout the plugin.
 */
if (!function_exists('zineps_is_custom_api_mode_allowed')) {
    /**
     * Allows custom API mode only on the abczineps.nl domain.
     *
     * @return bool
     */
    function zineps_is_custom_api_mode_allowed()
    {
        $host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        return in_array($host, ['abczineps.nl', 'www.abczineps.nl'], true);
    }
}

if (!function_exists('zineps_get_api_base_url')) {
    /**
     * Resolves the configured API base URL based on mode.
     *
     * @return string
     */
    function zineps_get_api_base_url()
    {
        $mode = get_option('zineps_api_mode', 'sandbox');
        if ($mode === 'custom' && zineps_is_custom_api_mode_allowed()) {
            $custom_url = trim((string) get_option('zineps_api_custom_url', ''));
            if ($custom_url !== '') {
                return trailingslashit($custom_url);
            }
        }

        if ($mode === 'live') {
            return 'https://api.zineps.com/';
        }

        return 'https://api-test.zineps.com/';
    }
}

if (!defined('ZINEPS_API_BASE')) {
    define('ZINEPS_API_BASE', zineps_get_api_base_url());
}


/*
================================================================================
SECTION II: CORE WOOCOMMERCE SHIPPING METHOD INTEGRATION
--------------------------------------------------------------------------------
This section contains the main class definition for the Zineps shipping method
and the hooks required to register it with WooCommerce.
================================================================================
*/

/**
 * Initializes the Zineps shipping method class.
 * This hook ensures our class is loaded when WooCommerce initializes shipping.
 */
add_action('woocommerce_shipping_init', 'zineps_shipping_method_init');
function zineps_shipping_method_init()
{
    if (!class_exists('Zineps_Shipping_Method')) {
        /**
         * The main Zineps Shipping Method class.
         * Extends WC_Shipping_Method to integrate with WooCommerce shipping zones.
         */
        class Zineps_Shipping_Method extends WC_Shipping_Method
        {
            public $cost;
            public $zineps_carrier;
            public $zineps_method;

            // NEW/FIX: Explicitly declare the properties to prevent the deprecation notice.
            public $free_shipping_enabled;
            public $free_shipping_threshold;


            public function __construct($instance_id = 0)
            {
                $this->id = 'zineps_shipping';
                $this->instance_id = absint($instance_id);
                $this->method_title = __('Zineps Shipping', 'zineps-shipping-for-woocommerce');
                $this->method_description = __('Zineps Shipping method with API integration.', 'zineps-shipping-for-woocommerce');
                $this->supports = ['shipping-zones', 'instance-settings', 'instance-settings-modal'];
                $this->init();
            }

            public function init()
            {
                $this->init_settings();
                if (is_admin() && zineps_is_shipping_zone_page()) {
                    $this->init_instance_form_fields_admin();
                }
                if (!is_admin()) {
                    $this->init_instance_form_fields();
                }

                $this->title = $this->get_option('title');
                $this->cost = $this->get_option('cost');
                $this->tax_status = $this->get_option('tax_status');
                $this->zineps_carrier = $this->get_option('zineps_carrier');
                $this->zineps_method = $this->get_option('zineps_method');

                // Initialize free shipping options
                $this->free_shipping_enabled = $this->get_option('free_shipping_enabled');
                $this->free_shipping_threshold = $this->get_option('free_shipping_threshold');

                add_action('woocommerce_update_options_shipping_' . $this->id . '_' . $this->instance_id, [$this, 'process_admin_options']);
            }

            public function process_admin_options()
            {
                parent::process_admin_options();
                $carrier_code = zineps_resolve_carrier_code_for_instance_settings(
                    (string) $this->get_option('zineps_carrier'),
                    (string) $this->get_option('zineps_method')
                );
                $this->update_option('zineps_carrier_code', $carrier_code);
            }

            public function init_instance_form_fields()
            {
                $saved_settings = get_option($this->get_instance_option_key());
                $saved_method = isset($saved_settings['zineps_method']) ? $saved_settings['zineps_method'] : '';
                $zone_country = zineps_get_current_admin_zone_country();
                $method_title = $zone_country ? sprintf(__('Verzendmethode (%s)', 'zineps-shipping-for-woocommerce'), $zone_country) : __('Verzendmethode', 'zineps-shipping-for-woocommerce');

                $this->instance_form_fields = [
                    'title' => [
                        'title' => __('Method Title', 'zineps-shipping-for-woocommerce'),
                        'type' => 'text',
                        'default' => __('Zineps Shipping', 'zineps-shipping-for-woocommerce'),
                    ],
                    'cost' => [
                        'title' => __('Cost', 'zineps-shipping-for-woocommerce'),
                        'type' => 'number',
                        'default' => '0.00',
                    ],
                    'free_shipping_enabled' => [
                        'title' => __('Free Shipping', 'zineps-shipping-for-woocommerce'),
                        'type' => 'checkbox',
                        'label' => __('Enable free shipping over a certain amount', 'zineps-shipping-for-woocommerce'),
                        'default' => 'no',
                        'class' => 'zineps-free-shipping-toggle',
                    ],
                    'free_shipping_threshold' => [
                        'title' => __('Free Shipping Threshold', 'zineps-shipping-for-woocommerce'),
                        'type' => 'price',
                        'placeholder' => wc_format_localized_price(0),
                        'description' => __('Set the cart subtotal at which shipping becomes free. e.g. 50.00', 'zineps-shipping-for-woocommerce'),
                        'default' => '',
                        'desc_tip' => true,
                        'class' => 'zineps-free-shipping-threshold-field',
                    ],
                    'tax_status' => [
                        'title' => __('Tax Status', 'zineps-shipping-for-woocommerce'),
                        'type' => 'select',
                        'options' => [
                            'taxable' => __('Belastbaar', 'zineps-shipping-for-woocommerce'),
                            'none' => __('Geen BTW', 'zineps-shipping-for-woocommerce'),
                        ],
                        'default' => 'taxable',
                    ],
                    'zineps_carrier' => [
                        'title' => __('Contract', 'zineps-shipping-for-woocommerce'),
                        'type' => 'select',
                        'options' => [],
                        'default' => '',
                        'custom_attributes' => [
                            'onchange' => 'zinepsRefreshMethods(this)',
                        ],
                    ],
                    'zineps_method' => [
                        'title' => $method_title,
                        'type' => 'select',
                        'options' => ['' => __('Select a contract first', 'zineps-shipping-for-woocommerce')],
                        'custom_attributes' => [
                            'data-selected' => $saved_method,
                        ],
                    ],
                    'zineps_pickup_point' => [
                        'title' => __('Is it a pickup point?', 'zineps-shipping-for-woocommerce'),
                        'type' => 'checkbox',
                        'label' => __('Yes', 'zineps-shipping-for-woocommerce'),
                        'default' => 'no',
                    ],
                ];
            }

            public function init_instance_form_fields_admin()
            {
                $saved_settings = get_option($this->get_instance_option_key());
                $saved_method = isset($saved_settings['zineps_method']) ? $saved_settings['zineps_method'] : '';
                $zone_country = zineps_get_current_admin_zone_country();
                $method_title = $zone_country ? sprintf(__('Verzendmethode (%s)', 'zineps-shipping-for-woocommerce'), $zone_country) : __('Verzendmethode', 'zineps-shipping-for-woocommerce');

                $this->instance_form_fields = [
                    'title' => [
                        'title' => __('Method Title', 'zineps-shipping-for-woocommerce'),
                        'type' => 'text',
                        'default' => __('Zineps Shipping', 'zineps-shipping-for-woocommerce'),
                    ],
                    'cost' => [
                        'title' => __('Cost', 'zineps-shipping-for-woocommerce'),
                        'type' => 'number',
                        'default' => '0.00',
                    ],
                    'free_shipping_enabled' => [
                        'title' => __('Free Shipping', 'zineps-shipping-for-woocommerce'),
                        'type' => 'checkbox',
                        'label' => __('Enable free shipping over a certain amount', 'zineps-shipping-for-woocommerce'),
                        'default' => 'no',
                        'class' => 'zineps-free-shipping-toggle',
                    ],
                    'free_shipping_threshold' => [
                        'title' => __('Free Shipping Threshold', 'zineps-shipping-for-woocommerce'),
                        'type' => 'price',
                        'placeholder' => wc_format_localized_price(0),
                        'description' => __('Set the cart subtotal at which shipping becomes free. e.g. 50.00', 'zineps-shipping-for-woocommerce'),
                        'default' => '',
                        'desc_tip' => true,
                        'class' => 'zineps-free-shipping-threshold-field',
                    ],
                    'tax_status' => [
                        'title' => __('Tax Status', 'zineps-shipping-for-woocommerce'),
                        'type' => 'select',
                        'options' => [
                            'taxable' => __('Belastbaar', 'zineps-shipping-for-woocommerce'),
                            'none' => __('Geen BTW', 'zineps-shipping-for-woocommerce'),
                        ],
                        'default' => 'taxable',
                    ],
                    'zineps_carrier' => [
                        'title' => __('Contract', 'zineps-shipping-for-woocommerce'),
                        'type' => 'select',
                        'options' => zineps_fetch_contract_options(),
                        'default' => '',
                        'custom_attributes' => [
                            'onchange' => 'zinepsRefreshMethods(this)',
                        ],
                    ],
                    'zineps_method' => [
                        'title' => $method_title,
                        'type' => 'select',
                        'options' => ['' => __('Select a contract first', 'zineps-shipping-for-woocommerce')],
                        'custom_attributes' => [
                            'data-selected' => $saved_method,
                        ],
                    ],
                    'zineps_pickup_point' => [
                        'title' => __('Is it a pickup point?', 'zineps-shipping-for-woocommerce'),
                        'type' => 'checkbox',
                        'label' => __('Yes', 'zineps-shipping-for-woocommerce'),
                        'default' => 'no',
                    ],
                ];

                if (get_option('zineps_working_api') !== '1') {
                    $api_warning_field = [
                        'api_warning' => [
                            'type' => 'title',
                            'description' => '<div class="notice notice-error" style="padding: 10px; margin: 0 0 1em 0;">' .
                                esc_html__('Warning: The Zineps API connection is not working. Carrier and Method options will be empty. Please correct your credentials in the Zineps Shipping settings.', 'zineps-shipping-for-woocommerce') .
                                ' <a href="' . esc_url(admin_url('admin.php?page=zineps_settings')) . '" target="_blank">' . esc_html__('Go to Settings', 'zineps-shipping-for-woocommerce') . '</a>' .
                                '</div>',
                        ],
                    ];
                    $this->instance_form_fields = $api_warning_field + $this->instance_form_fields;
                }
            }

            public function calculate_shipping($package = [])
            {
                // Start with the standard cost
                $rate_cost = floatval($this->cost);

                // Check if free shipping is enabled and if the threshold is met
                if ($this->free_shipping_enabled === 'yes' && !empty($this->free_shipping_threshold)) {
                    // Get the cart subtotal. Note: this is the price of items before discounts.
                    $cart_total = WC()->cart->get_subtotal();

                    if ($cart_total >= floatval($this->free_shipping_threshold)) {
                        // If the cart total is at or above the threshold, the cost is 0.
                        $rate_cost = 0;
                    }
                }

                $rate = [
                    'id' => $this->id . '_' . $this->instance_id,
                    'label' => $this->title . '',
                    'cost' => $rate_cost,
                    'package' => $package,
                ];

                if ($this->tax_status === 'taxable') {
                    $rate['tax_status'] = 'taxable';
                } else {
                    $rate['tax_status'] = 'none';
                }
                $this->add_rate($rate);
            }
        }
    }
}

/**
 * Adds the Zineps shipping method to the list of available WooCommerce shipping methods.
 */
add_filter('woocommerce_shipping_methods', 'zineps_add_shipping_method');
function zineps_add_shipping_method($methods)
{
    $methods['zineps_shipping'] = 'Zineps_Shipping_Method';
    return $methods;
}

/**
 * Helper function to determine if the current admin page is a shipping zone settings page.
 * This is used to decide when to load certain scripts and fields.
 */
function zineps_is_shipping_zone_page()
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $action = isset($_REQUEST['action']) ? sanitize_key($_REQUEST['action']) : '';
    $request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
    $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : '';

    if (
        (defined('DOING_AJAX') && DOING_AJAX && $action === 'woocommerce_load_shipping_method_admin_option') ||
        $action === "woocommerce_shipping_zone_add_method" ||
        (strpos($action, "oocommerce_shipping") !== false) ||
        (strpos($action, "zineps") !== false) ||
        (strpos($request_uri, "shipping") !== false) ||
        (strpos($request_uri, "cart") !== false) ||
        ($page === 'wc-settings' && $tab === 'shipping')
    ) {
        return true;
    }

    return false;
}


/*
================================================================================
SECTION III: ADMIN SETTINGS PAGE
--------------------------------------------------------------------------------
All functions related to creating and managing the custom "Zineps Shipping"
admin settings page under WooCommerce -> Zineps Shipping.
================================================================================
*/

/**
 * Adds the "Zineps Shipping" submenu item to the WooCommerce admin menu.
 */
add_action('admin_menu', 'zineps_add_admin_menu');
function zineps_add_admin_menu()
{
    add_submenu_page(
        'woocommerce',
        __('Zineps Settings', 'zineps-shipping-for-woocommerce'),
        'Zineps Shipping',
        'manage_options',
        'zineps_settings',
        'zineps_settings_page'
    );
}

/**
 * Renders the HTML for the main settings page, including tabs and notices.
 */
function zineps_settings_page()
{
    $active_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'api_settings';

    // Perform API connection test when on the API settings tab.
    if ($active_tab === 'api_settings') {
        if (zineps_test_api_connection()) {
            update_option('zineps_working_api', '1');
            add_settings_error('zineps_notices', 'api_success', __('API connection is working correctly.', 'zineps-shipping-for-woocommerce'), 'success');
        } else {
            update_option('zineps_working_api', '0');
            $creds = zineps_get_api_credentials();
            if (!empty($creds['client_id']) || !empty($creds['client_secret']) || !empty($creds['shop_name'])) {
                add_settings_error('zineps_notices', 'api_error', __('API connection failed. Please verify your credentials.', 'zineps-shipping-for-woocommerce'), 'error');
            }
        }
    }
    ?>
    <div class="wrap zineps-settings-wrap">
        <h1><?php esc_html_e('Zineps Shipping Settings', 'zineps-shipping-for-woocommerce'); ?></h1>

        <?php
        settings_errors('zineps_notices');

        $creds = zineps_get_api_credentials();
        if (get_option('zineps_working_api') !== '1' && (!empty($creds['client_id']) || !empty($creds['client_secret']) || !empty($creds['shop_name']))) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The Zineps API connection is not working. Please verify your credentials and click "Save Settings".', 'zineps-shipping-for-woocommerce') . '</p></div>';
        }
        ?>

        <h2 class="nav-tab-wrapper">
            <a href="?page=zineps_settings&tab=api_settings"
                class="nav-tab <?php echo $active_tab === 'api_settings' ? 'nav-tab-active' : ''; ?>">
                <?php esc_html_e('API Settings', 'zineps-shipping-for-woocommerce'); ?>
            </a>
            <a href="?page=zineps_settings&tab=default_label_settings"
                class="nav-tab <?php echo $active_tab === 'default_label_settings' ? 'nav-tab-active' : ''; ?>">
                <?php esc_html_e('Default Label Settings', 'zineps-shipping-for-woocommerce'); ?>
            </a>
        </h2>

        <div id="poststuff">
            <div id="post-body" class="metabox-holder columns-2">
                <div id="post-body-content">
                    <div class="postbox">
                        <form method="post" action="options.php">
                            <?php
                            if ($active_tab === 'default_label_settings') {
                                settings_fields('zineps_default_label_options_group');
                                do_settings_sections('zineps_default_label_settings');
                            } else {
                                settings_fields('zineps_api_options_group');
                                do_settings_sections('zineps_api_settings');
                            }
                            submit_button(__('Save Settings', 'zineps-shipping-for-woocommerce'));
                            ?>
                        </form>
                    </div>
                </div>
                <div id="postbox-container-1" class="postbox-container">
                    <div class="postbox">
                        <h2 class="hndle">
                            <span><?php esc_html_e('Support & Info', 'zineps-shipping-for-woocommerce'); ?></span>
                        </h2>
                        <div class="inside">
                            <p><?php esc_html_e('Thank you for using Zineps Shipping!', 'zineps-shipping-for-woocommerce'); ?>
                            </p>
                            <ul>
                                <li><a href="https://zineps.com/"
                                        target="_blank"><?php esc_html_e('Zineps Website', 'zineps-shipping-for-woocommerce'); ?></a>
                                </li>
                                <li><a href="https://app.zineps.com/"
                                        target="_blank"><?php esc_html_e('Get your API Keys', 'zineps-shipping-for-woocommerce'); ?></a>
                                </li>
                                <li><a href="https://zineps.com/contact"
                                        target="_blank"><?php esc_html_e('Contact Support', 'zineps-shipping-for-woocommerce'); ?></a>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Registers all plugin settings, sections, and fields with the WordPress Settings API.
 */
add_action('admin_init', 'zineps_register_settings');
function zineps_register_settings()
{
    // API Settings Tab
    register_setting('zineps_api_options_group', 'zineps_client_id', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('zineps_api_options_group', 'zineps_client_secret', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('zineps_api_options_group', 'zineps_shop_name', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('zineps_api_options_group', 'zineps_api_mode', [
        'sanitize_callback' => function ($value) {
            $allowed_modes = ['sandbox', 'live'];
            if (zineps_is_custom_api_mode_allowed()) {
                $allowed_modes[] = 'custom';
            }
            return in_array($value, $allowed_modes, true) ? $value : 'sandbox';
        }
    ]);
    register_setting('zineps_api_options_group', 'zineps_api_custom_url', [
        'sanitize_callback' => function ($value) {
            $url = esc_url_raw((string) $value);
            return $url === '' ? '' : trailingslashit($url);
        }
    ]);

    add_settings_section('zineps_api_section', __('API Credentials', 'zineps-shipping-for-woocommerce'), 'zineps_api_section_callback', 'zineps_api_settings');
    add_settings_field('zineps_client_id', __('Client ID', 'zineps-shipping-for-woocommerce'), 'zineps_generic_input_callback', 'zineps_api_settings', 'zineps_api_section', ['name' => 'zineps_client_id', 'type' => 'text']);
    add_settings_field('zineps_client_secret', __('Client Secret', 'zineps-shipping-for-woocommerce'), 'zineps_generic_input_callback', 'zineps_api_settings', 'zineps_api_section', ['name' => 'zineps_client_secret', 'type' => 'password']);
    add_settings_field('zineps_shop_name', __('Shop Name', 'zineps-shipping-for-woocommerce'), 'zineps_generic_input_callback', 'zineps_api_settings', 'zineps_api_section', ['name' => 'zineps_shop_name', 'type' => 'text']);
    add_settings_field('zineps_api_mode', __('API Mode', 'zineps-shipping-for-woocommerce'), 'zineps_api_mode_callback', 'zineps_api_settings', 'zineps_api_section');
    if (zineps_is_custom_api_mode_allowed()) {
        add_settings_field('zineps_api_custom_url', __('Custom API URL', 'zineps-shipping-for-woocommerce'), 'zineps_api_custom_url_callback', 'zineps_api_settings', 'zineps_api_section');
    }

    // Default Label Settings Tab
    register_setting('zineps_default_label_options_group', 'zineps_default_country_from', ['sanitize_callback' => 'zineps_sanitize_country_code_option']);
    register_setting('zineps_default_label_options_group', 'zineps_default_country_to', ['sanitize_callback' => 'zineps_sanitize_country_code_option']);
    register_setting('zineps_default_label_options_group', 'zineps_default_carrier', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('zineps_default_label_options_group', 'zineps_default_method', ['sanitize_callback' => 'sanitize_text_field']);
    // NEW: Register the new setting for completing the order.
    register_setting('zineps_default_label_options_group', 'zineps_default_complete_order', ['sanitize_callback' => 'sanitize_text_field']);


    add_settings_section('zineps_default_label_section', __('Default Selections', 'zineps-shipping-for-woocommerce'), 'zineps_default_label_section_callback', 'zineps_default_label_settings');
    add_settings_field('zineps_default_country_from', __('Country from', 'zineps-shipping-for-woocommerce'), 'zineps_country_dropdown_callback', 'zineps_default_label_settings', 'zineps_default_label_section', ['name' => 'zineps_default_country_from', 'label_for' => 'zineps_default_country_from']);
    add_settings_field('zineps_default_country_to', __('Country to', 'zineps-shipping-for-woocommerce'), 'zineps_country_dropdown_callback', 'zineps_default_label_settings', 'zineps_default_label_section', ['name' => 'zineps_default_country_to', 'label_for' => 'zineps_default_country_to']);
    add_settings_field('zineps_default_carrier', __('Default Contract', 'zineps-shipping-for-woocommerce'), 'zineps_default_carrier_callback', 'zineps_default_label_settings', 'zineps_default_label_section');
    add_settings_field('zineps_default_method', __('Default Method', 'zineps-shipping-for-woocommerce'), 'zineps_default_method_callback', 'zineps_default_label_settings', 'zineps_default_label_section');
    // NEW: Add the settings field for the new option.
    add_settings_field('zineps_default_complete_order', __('Auto-Complete Order', 'zineps-shipping-for-woocommerce'), 'zineps_default_complete_order_callback', 'zineps_default_label_settings', 'zineps_default_label_section');
}
/**
 * Renders the description for the API Credentials section.
 */
function zineps_api_section_callback()
{
    echo '<p>' . __('Enter your API credentials from your Zineps account to connect your store. <a href="https://app.zineps.com/Account/Register" target="_blank">You can create a new account and a new API key here.</a>', 'zineps-shipping-for-woocommerce') . '</p>';
}

/**
 * Renders the description for the Default Label Settings section.
 */
function zineps_default_label_section_callback()
{
    echo '<p>' . esc_html__('Choose origin and destination for loading carriers and methods from the Zineps API (used on this page, shipping zone setup, and as fallback when no order address applies). Carrier and method lists refresh automatically when you change a country; click Save Settings to store these defaults.', 'zineps-shipping-for-woocommerce') . '</p>';
}

/**
 * All WooCommerce selling-locations countries for Zineps Country from / to dropdowns.
 * Order: NL, BE, DE first, then remaining countries A–Z by name.
 *
 * @return array<string, string> ISO code => localized country name.
 */
function zineps_get_shipping_country_choices()
{
    $priority = ['NL', 'BE', 'DE'];
    if (!function_exists('WC') || !WC()->countries) {
        return [
            'NL' => __('Netherlands', 'zineps-shipping-for-woocommerce'),
            'BE' => __('Belgium', 'zineps-shipping-for-woocommerce'),
            'DE' => __('Germany', 'zineps-shipping-for-woocommerce'),
        ];
    }

    $all = WC()->countries->get_countries();
    if (!is_array($all) || $all === []) {
        return [
            'NL' => __('Netherlands', 'zineps-shipping-for-woocommerce'),
            'BE' => __('Belgium', 'zineps-shipping-for-woocommerce'),
            'DE' => __('Germany', 'zineps-shipping-for-woocommerce'),
        ];
    }

    $ordered = [];
    foreach ($priority as $code) {
        if (isset($all[$code])) {
            $ordered[$code] = $all[$code];
            unset($all[$code]);
        }
    }

    asort($all, SORT_NATURAL | SORT_FLAG_CASE);

    return $ordered + $all;
}

/**
 * Sanitizes country code for Zineps settings against WooCommerce countries (default NL).
 *
 * @param mixed $value Raw submitted value.
 * @return string Two-letter uppercase country code.
 */
function zineps_sanitize_country_code_option($value)
{
    $value = strtoupper(sanitize_text_field((string) $value));
    if (strlen($value) !== 2) {
        return 'NL';
    }
    if (function_exists('WC') && WC()->countries) {
        $countries = WC()->countries->get_countries();
        if (is_array($countries) && !isset($countries[$value])) {
            return 'NL';
        }
    }
    return $value;
}

/**
 * Renders a country select for Zineps default label settings.
 *
 * @param array $args Keys: name (option name), label_for (HTML id).
 */
function zineps_country_dropdown_callback($args)
{
    $name = $args['name'];
    $label_id = isset($args['label_for']) ? $args['label_for'] : $name;
    $current = strtoupper((string) get_option($name, 'NL'));
    $countries = zineps_get_shipping_country_choices();
    if (!isset($countries[$current])) {
        $current = 'NL';
    }

    printf('<select name="%1$s" id="%2$s" class="regular-text">', esc_attr($name), esc_attr($label_id));
    foreach ($countries as $code => $country_label) {
        printf(
            '<option value="%1$s" %2$s>%3$s (%1$s)</option>',
            esc_attr($code),
            selected($current, $code, false),
            esc_html($country_label)
        );
    }
    echo '</select>';
}

/**
 * Generic callback for rendering text and password input fields. Keeps code DRY.
 */
function zineps_generic_input_callback($args)
{
    $option_name = $args['name'];
    $option_type = $args['type'];
    printf(
        '<input type="%s" name="%s" value="%s" class="regular-text" />',
        esc_attr($option_type),
        esc_attr($option_name),
        esc_attr(get_option($option_name, ''))
    );
}

/**
 * Renders the radio buttons for selecting the API mode (Sandbox/Live).
 */
function zineps_api_mode_callback()
{
    $current = get_option('zineps_api_mode', 'sandbox');
    $show_custom_mode = zineps_is_custom_api_mode_allowed();
    ?>
    <label>
        <input type="radio" name="zineps_api_mode" value="sandbox" <?php checked($current, 'sandbox'); ?>>
        Sandbox (Test Environment)
    </label><br>
    <label>
        <input type="radio" name="zineps_api_mode" value="live" <?php checked($current, 'live'); ?>>
        Live (Production)
    </label>
    <?php if ($show_custom_mode): ?>
        <br>
        <label>
            <input type="radio" name="zineps_api_mode" value="custom" <?php checked($current, 'custom'); ?>>
            Custom URL
        </label>
    <?php endif; ?>
    <?php
}

/**
 * Renders the custom API URL field shown when custom mode is selected.
 */
function zineps_api_custom_url_callback()
{
    $value = (string) get_option('zineps_api_custom_url', '');
    ?>
    <input
        type="url"
        id="zineps_api_custom_url"
        name="zineps_api_custom_url"
        value="<?php echo esc_attr($value); ?>"
        class="regular-text"
        placeholder="https://api.zineps.com/" />
    <p class="description"><?php esc_html_e('Used only when API Mode is set to Custom URL.', 'zineps-shipping-for-woocommerce'); ?></p>
    <script>
        (function() {
            function zinepsToggleCustomApiUrl() {
                var customField = document.getElementById('zineps_api_custom_url');
                if (!customField) return;
                var selected = document.querySelector('input[name="zineps_api_mode"]:checked');
                var isCustom = selected && selected.value === 'custom';
                customField.disabled = !isCustom;
                customField.closest('tr').style.opacity = isCustom ? '1' : '0.55';
            }

            document.addEventListener('change', function(event) {
                if (event.target && event.target.name === 'zineps_api_mode') {
                    zinepsToggleCustomApiUrl();
                }
            });
            zinepsToggleCustomApiUrl();
        })();
    </script>
    <?php
}

/**
 * Renders the dropdown for selecting the default contract.
 */
function zineps_default_carrier_callback()
{
    $current_contract = (string) get_option('zineps_default_carrier');
    $contracts = zineps_fetch_contracts();
    ?>
    <select name="zineps_default_carrier" id="zineps_default_carrier" onchange="zinepsRefreshMethods(this)">
        <option value=""><?php esc_html_e('-- Select a Contract --', 'zineps-shipping-for-woocommerce'); ?></option>
        <?php foreach ($contracts as $id => $contract): ?>
            <option value="<?php echo esc_attr((string) $id); ?>" data-carrier="<?php echo esc_attr($contract['carrierCode']); ?>" <?php selected($current_contract, (string) $id); ?>>
                <?php echo esc_html($contract['label']); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php
}

/**
 * Renders the dropdown for selecting the default shipping method (dynamically populated).
 */
function zineps_default_method_callback()
{
    $current_method = get_option('zineps_default_method');
    ?>
    <select name="zineps_default_method" id="zineps_default_method"
        data-selected="<?php echo esc_attr($current_method); ?>">
        <option value=""><?php esc_html_e('-- Select a carrier first --', 'zineps-shipping-for-woocommerce'); ?></option>
    </select>
    <?php
}

// NEW: Callback function to render the "auto-complete order" checkbox in settings.
function zineps_default_complete_order_callback()
{
    $option = get_option('zineps_default_complete_order', 'no');
    ?>
    <label>
        <input type="checkbox" name="zineps_default_complete_order" value="yes" <?php checked('yes', $option, true); ?> />
        <?php esc_html_e('Check this to have the "Complete order" box checked by default in the label creation modal.', 'zineps-shipping-for-woocommerce'); ?>
    </label>
    <?php
}


/*
================================================================================
SECTION IV: ADMIN ASSETS & SCRIPTS
--------------------------------------------------------------------------------
This section handles enqueueing and generating CSS and JavaScript for the
admin area, including the settings page, order list, and order edit pages.
================================================================================
*/

/**
 * Enqueues admin scripts and styles on the appropriate pages.
 */
add_action('admin_enqueue_scripts', 'zineps_add_order_list_assets', 20); // Higher priority
function zineps_add_order_list_assets($hook)
{
    $screen = get_current_screen();
    if (!$screen)
        return;

    $is_orders_list_screen = ($screen->id === 'edit-shop_order' || $screen->id === 'woocommerce_page_wc-orders');
    $is_settings_page = (strpos($screen->id, 'zineps_settings') !== false);
    $is_order_edit_screen = ($screen->id === 'shop_order' || (isset($_GET['page']) && $_GET['page'] === 'wc-orders' && isset($_GET['action']) && $_GET['action'] === 'edit'));

    // Load assets for the Orders List or Order Edit screen (for the print modal)
    if ($is_orders_list_screen || $is_order_edit_screen) {
        add_action('admin_footer', 'zineps_print_label_modal_html');

        $is_legacy_screen = ($screen->id === 'edit-shop_order' || $screen->id === 'shop_order');
        $is_hpos_screen = ($screen->id === 'woocommerce_page_wc-orders');

        wp_add_inline_style('wp-admin', zineps_get_modal_css($is_legacy_screen, $is_hpos_screen));
        wp_add_inline_script('jquery-core', zineps_get_modal_javascript($is_legacy_screen, $is_hpos_screen));
    }

    // Load general admin JS (for dynamic dropdowns) on settings & shipping pages
    if ($is_settings_page || strpos($screen->id, 'wc-settings') !== false) {
        wp_add_inline_script('jquery-core', zineps_get_admin_js());
    }

    // Load custom CSS for our settings page
    if ($is_settings_page) {
        wp_add_inline_style('wp-admin', zineps_get_settings_page_css());
        wp_add_inline_script('jquery-core', zineps_get_settings_country_refresh_js(), 'after');
    }
}

/**
 * Generates the CSS for the admin settings page.
 */
function zineps_get_settings_page_css()
{
    return "
        .wrap.zineps-settings-wrap { margin-top: 20px; }
        .zineps-settings-wrap #poststuff{ padding-top:0px !important; }   
        .zineps-settings-wrap #post-body{ padding:20px; }
        .zineps-settings-wrap .nav-tab-wrapper { border-bottom: 2px solid #0073aa; padding-bottom: 0; margin-bottom: 20px; }
        .zineps-settings-wrap .nav-tab { background: #f0f0f1; border: 1px solid #ccc; border-bottom: none; border-radius: 6px 6px 0 0; padding: 10px 20px; font-size: 14px; font-weight: 600; color: #50575e; margin-right: 5px; transition: all 0.2s ease-in-out; }
        .zineps-settings-wrap .nav-tab:hover { background: #e0e0e1; color: #000; }
        .zineps-settings-wrap .nav-tab-active, .zineps-settings-wrap .nav-tab-active:hover { background: #0073aa; color: #fff; border-color: #0073aa; }
        .zineps-settings-wrap .postbox { border: 1px solid #e5e5e5; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 4px; padding:20px; }
        .zineps-settings-wrap .postbox .hndle { background: #f9f9f9; border-bottom: 1px solid #e5e5e5; font-size: 16px; padding: 12px 15px; }
        .zineps-settings-wrap .postbox .inside { padding: 15px; }
        .zineps-settings-wrap .form-table th { width: 200px; font-weight: 600; }
        .zineps-settings-wrap .form-table td { padding: 15px 10px; }
        .zineps-settings-wrap .regular-text, .zineps-settings-wrap select { padding: 8px 12px; border-radius: 4px; border: 1px solid #8c8f94; }
        .zineps-settings-wrap p.description { color: #646970; font-style: italic; }
        .zineps-settings-wrap #postbox-container-1 .postbox .hndle { background: #2271b1; color: #fff; border-color: #2271b1; }
        .zineps-settings-wrap #postbox-container-1 .postbox .inside ul { list-style: disc; padding-left: 20px; }
        .zineps-settings-wrap #postbox-container-1 .postbox .inside li { margin-bottom: 8px; }
    ";
}

/**
 * Generates the JavaScript for dynamic Carrier/Method dropdowns in the admin area.
 */
// MODIFIED: Add JS to handle showing/hiding the free shipping threshold field
function zineps_get_admin_js()
{
    $methods = zineps_fetch_methods();
    $contract_map = zineps_get_contract_carrier_map(zineps_fetch_contracts());
    $default_country_from = zineps_get_default_country_from();
    $default_country_to = zineps_get_default_country_to();
    $country_name_to_code = [];
    if (function_exists('WC') && WC()->countries) {
        foreach ((array) WC()->countries->get_countries() as $code => $name) {
            $normalized = strtolower(preg_replace('/[^a-z]/', '', remove_accents((string) $name)));
            if ($normalized !== '') {
                $country_name_to_code[$normalized] = strtoupper((string) $code);
            }
        }
    }
    $json = json_encode($methods);
    $contract_map_json = wp_json_encode($contract_map);
    $country_map_json = wp_json_encode($country_name_to_code);
    $country_from_js = esc_js($default_country_from);
    $country_to_js = esc_js($default_country_to);
    $methods_nonce = esc_js(wp_create_nonce('zineps-admin-methods-nonce'));
    $rest_root = esc_js(untrailingslashit(zineps_rest_url()));
    $rest_nonce = esc_js(wp_create_nonce('wp_rest'));

    // The original JS code remains the same.
    $original_js = "
    window.zinepsRestRoot = '{$rest_root}';
    window.zinepsRestNonce = '{$rest_nonce}';
    function zinepsRestPost(route, data) {
        return jQuery.ajax({
            url: window.zinepsRestRoot + route,
            type: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(data || {}),
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-WP-Nonce', window.zinepsRestNonce);
            }
        });
    }
    window.zinepsMethods = $json;
    window.zinepsContractCarrierMap = $contract_map_json;
    window.zinepsCountryNameToCode = $country_map_json;
    window.zinepsDefaultCountryFrom = '$country_from_js';
    window.zinepsDefaultCountryTo = '$country_to_js';
    window.zinepsAdminMethodsNonce = '$methods_nonce';
    window.zinepsMethodFetchTokens = window.zinepsMethodFetchTokens || {};
    window.zinepsCurrentZoneLocations = Array.isArray(window.shippingZoneMethodsLocalizeScript?.locations)
        ? window.shippingZoneMethodsLocalizeScript.locations.slice()
        : [];
    window.zinepsZoneLocationsChanged = false;
    document.addEventListener('wc_region_picker_update', function(event) {
        window.zinepsCurrentZoneLocations = Array.isArray(event.detail) ? event.detail.slice() : [];
        window.zinepsZoneLocationsChanged = true;
    }, true);

    function zinepsGetMethodSelectKey(selectEl) {
        return selectEl.name || selectEl.id || 'zineps-method-select';
    }

    function zinepsPopulateMethodSelect(finalMethodSelect, payload, selectedMethod, placeholderText) {
        finalMethodSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.innerText = placeholderText || ' -- Select a Method -- ';
        finalMethodSelect.appendChild(placeholder);
        if (!payload) {
            delete finalMethodSelect.dataset.zinepsLoading;
            return;
        }
        Object.entries(payload).forEach(([val, label]) => {
            const opt = document.createElement('option');
            opt.value = val;
            opt.innerText = label;
            if (val === selectedMethod) {
                opt.selected = true;
            }
            finalMethodSelect.appendChild(opt);
        });
        delete finalMethodSelect.dataset.zinepsLoading;
    }

    function zinepsPollEmptyCarrierMethods() {
        document.querySelectorAll('select[name$=\"_zineps_carrier\"]').forEach(carrierSelect => {
            const methodFieldName = carrierSelect.name.replace('_zineps_carrier', '_zineps_method');
            const methodSelect = document.querySelector('select[name=\"' + methodFieldName + '\"]');
            if (methodSelect && methodSelect.children.length <= 1 && methodSelect.dataset.zinepsLoading !== '1') {
                zinepsRefreshMethods(carrierSelect);
            }
        });
    }

    let zinepsCarrierPollTimer = null;
    function zinepsScheduleCarrierPoll() {
        clearTimeout(zinepsCarrierPollTimer);
        zinepsCarrierPollTimer = setTimeout(zinepsPollEmptyCarrierMethods, 500);
    }

    function zinepsResolveCarrierCode(carrierSelect) {
        const value = carrierSelect.value || '';
        if (window.zinepsContractCarrierMap && window.zinepsContractCarrierMap[value]) {
            return window.zinepsContractCarrierMap[value];
        }
        const selectedOption = carrierSelect.options[carrierSelect.selectedIndex];
        if (selectedOption) {
            const fromData = selectedOption.getAttribute('data-carrier');
            if (fromData) return fromData;
        }
        return value;
    }

    function zinepsExtractCountryCode(raw) {
        if (!raw) return '';
        const value = String(raw).trim().toUpperCase();
        if (/^COUNTRY:[A-Z]{2}$/.test(value)) return value.split(':')[1];
        if (/^[A-Z]{2}:.+$/.test(value)) return value.split(':')[0];
        if (/^COUNTRY:[A-Z]{2}:.+$/.test(value)) return value.split(':')[1];
        if (/^[A-Z]{2}$/.test(value)) return value;

        // Try resolving by visible country label from select2 chips.
        const normalized = value
            .normalize('NFD')
            .replace(/[\\u0300-\\u036f]/g, '')
            .replace(/[^A-Z]/g, '')
            .toLowerCase();
        if (normalized && window.zinepsCountryNameToCode && window.zinepsCountryNameToCode[normalized]) {
            return window.zinepsCountryNameToCode[normalized];
        }
        return '';
    }

    function zinepsGetCurrentZoneId() {
        const configuredZoneId = window.shippingZoneMethodsLocalizeScript?.zone_id;
        if (configuredZoneId) return configuredZoneId;
        const zoneInput = document.querySelector('input[name=\"zone_id\"]');
        if (zoneInput && zoneInput.value) return zoneInput.value;
        const match = window.location.search.match(/[?&]zone_id=(\\d+)/);
        return match ? match[1] : '';
    }

    function zinepsCollectZoneLocations() {
        const configuredLocations = !window.zinepsZoneLocationsChanged
            && Array.isArray(window.shippingZoneMethodsLocalizeScript?.locations)
            ? window.shippingZoneMethodsLocalizeScript.locations
            : window.zinepsCurrentZoneLocations;
        const values = Array.isArray(configuredLocations)
            ? configuredLocations.slice()
            : [];
        const optionSelectors = [
            '.wc-shipping-zone-region .select2-selection__choice',
            '#zone_locations option:checked',
            'select[name=\"zone_locations[]\"] option:checked'
        ];
        optionSelectors.forEach(selector => {
            document.querySelectorAll(selector).forEach(node => {
                const raw = (node.getAttribute?.('title') || node.value || node.textContent || '').trim();
                if (raw) values.push(raw);
            });
        });
        document.querySelectorAll('input[name=\"zone_locations[]\"], select[name=\"zone_locations[]\"]').forEach(field => {
            const raw = (field.value || '').trim();
            if (raw) values.push(raw);
        });
        return Array.from(new Set(values));
    }

    function zinepsGetZoneRegionDisplayText() {
        const selectors = [
            '.wc-shipping-zone-region .select2-selection__rendered',
            '.wc-shipping-zone-region [class*=\"select2-selection__rendered\"]',
            '#zone_locations + .select2 .select2-selection__rendered',
            '.wc-shipping-zone-region'
        ];
        for (const selector of selectors) {
            const el = document.querySelector(selector);
            if (el) {
                const txt = String(el.textContent || '').trim();
                if (txt) return txt;
            }
        }
        return '';
    }

    function zinepsDetectZoneDestinationCountry() {
        for (const location of zinepsCollectZoneLocations()) {
            const code = zinepsExtractCountryCode(location);
            if (code) return code;
        }

        return window.zinepsDefaultCountryTo || 'NL';
    }

    function zinepsFetchMethodsForZone(carrierSelect, finalMethodSelect, selectedMethod) {
        if (!carrierSelect) return;
        const carrierCode = zinepsResolveCarrierCode(carrierSelect);
        const contractId = parseInt(carrierSelect.value || '0', 10) || 0;
        finalMethodSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.innerText = ' -- Select a Method -- ';
        finalMethodSelect.appendChild(placeholder);

        if (!carrierCode) return;

        const countryTo = zinepsDetectZoneDestinationCountry();
        function zinepsSetMethodLabel(code) {
            const methodLabelSelectors = [];
            if (finalMethodSelect.id) {
                methodLabelSelectors.push('label[for=\"' + finalMethodSelect.id + '\"]');
            }
            methodLabelSelectors.push('label[for=\"zineps-modal-method\"]');
            methodLabelSelectors.push('label[for$=\"_zineps_method\"]');

            let methodLabel = null;
            for (const selector of methodLabelSelectors) {
                const found = document.querySelector(selector);
                if (found) {
                    methodLabel = found;
                    break;
                }
            }
            if (!methodLabel) {
                const formField = finalMethodSelect.closest('.form-field');
                if (formField) {
                    methodLabel = formField.querySelector('label');
                }
            }
            if (!methodLabel) {
                const methodRow = finalMethodSelect.closest('tr');
                if (methodRow) {
                    methodLabel = methodRow.querySelector('th label, th');
                }
            }
            if (methodLabel) {
                methodLabel.textContent = 'Verzendmethode (' + code + ')';
            }
        }

        zinepsSetMethodLabel(countryTo);
        const zoneLocations = zinepsCollectZoneLocations();
        const fetchKey = zinepsGetMethodSelectKey(finalMethodSelect);
        const fetchToken = Date.now() + Math.random();
        window.zinepsMethodFetchTokens[fetchKey] = fetchToken;
        finalMethodSelect.dataset.zinepsLoading = '1';
        zinepsPopulateMethodSelect(finalMethodSelect, null, selectedMethod, ' -- Select a Method -- ');
        zinepsRestPost('/admin/methods/contract-country', {
            contract_or_carrier: carrierSelect.value,
            contract_id: contractId,
            carrier_code: carrierCode,
            country_to: countryTo,
            country_from: window.zinepsDefaultCountryFrom || 'NL',
            zone_id: zinepsGetCurrentZoneId(),
            zone_locations: zoneLocations,
            zone_regions_text: zinepsGetZoneRegionDisplayText(),
            _wpnonce: window.zinepsAdminMethodsNonce
        }).done(function(response) {
            if (window.zinepsMethodFetchTokens[fetchKey] !== fetchToken) {
                return;
            }
            if (!response || !response.success || !response.data) {
                delete finalMethodSelect.dataset.zinepsLoading;
                return;
            }
            const payload = response.data.methods ? response.data.methods : response.data;
            const resolvedCountry = response.data.country_to || countryTo;
            zinepsSetMethodLabel(resolvedCountry);
            zinepsPopulateMethodSelect(finalMethodSelect, payload, selectedMethod, ' -- Select a Method -- ');
        }).fail(function() {
            if (window.zinepsMethodFetchTokens[fetchKey] === fetchToken) {
                delete finalMethodSelect.dataset.zinepsLoading;
            }
        });
    }

    function zinepsRefreshMethods(carrierSelect) {
        const methodSelectId = carrierSelect.id.replace('carrier', 'method');
        const methodSelect = document.getElementById(methodSelectId);

        let finalMethodSelect = methodSelect;
        if (!finalMethodSelect) {
            const carrierFieldName = carrierSelect.name;
            const methodFieldName = carrierFieldName.replace('_zineps_carrier', '_zineps_method');
            finalMethodSelect = document.querySelector('select[name=\"' + methodFieldName + '\"]');
        }

        if (!finalMethodSelect) return;

        const selected = finalMethodSelect.getAttribute('data-selected');

        // Shipping-zone settings (everything except default label settings) uses country-aware loading.
        if (carrierSelect.id !== 'zineps_default_carrier') {
            zinepsFetchMethodsForZone(carrierSelect, finalMethodSelect, selected);
            return;
        }

        const carrier = zinepsResolveCarrierCode(carrierSelect);
        const contractId = parseInt(carrierSelect.value || '0', 10) || 0;
        const countryToField = document.getElementById('zineps_default_country_to');
        const countryFromField = document.getElementById('zineps_default_country_from');
        const countryTo = countryToField ? (countryToField.value || '') : '';
        const countryFrom = countryFromField ? (countryFromField.value || '') : '';

        finalMethodSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.innerText = ' -- Select a Method -- ';
        finalMethodSelect.appendChild(placeholder);

        const fetchKey = zinepsGetMethodSelectKey(finalMethodSelect);
        const fetchToken = Date.now() + Math.random();
        window.zinepsMethodFetchTokens[fetchKey] = fetchToken;
        finalMethodSelect.dataset.zinepsLoading = '1';

        zinepsRestPost('/admin/methods/contract-country', {
            contract_or_carrier: carrierSelect.value,
            contract_id: contractId,
            carrier_code: carrier,
            country_to: countryTo,
            country_from: countryFrom,
            _wpnonce: window.zinepsAdminMethodsNonce
        }).done(function(response) {
            if (window.zinepsMethodFetchTokens[fetchKey] !== fetchToken) {
                return;
            }
            if (!response || !response.success || !response.data) {
                delete finalMethodSelect.dataset.zinepsLoading;
                return;
            }
            const payload = response.data.methods ? response.data.methods : response.data;
            zinepsPopulateMethodSelect(finalMethodSelect, payload, selected, ' -- Select a Method -- ');
        }).fail(function() {
            if (window.zinepsMethodFetchTokens[fetchKey] === fetchToken) {
                delete finalMethodSelect.dataset.zinepsLoading;
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        const defaultCarrierSelect = document.getElementById('zineps_default_carrier');
        if (defaultCarrierSelect && defaultCarrierSelect.value) {
            zinepsRefreshMethods(defaultCarrierSelect);
        }
        zinepsScheduleCarrierPoll();
    });

    if (typeof jQuery !== 'undefined') {
        // Bind on document, not document.body: this inline script runs in the head
        // before <body> exists, so document.body would be null and the handler lost.
        jQuery(document).on('wc_backbone_modal_loaded wc_backbone_modal_response', zinepsScheduleCarrierPoll);
    }
    ";

    // NEW: JS for the free shipping fields
    $free_shipping_js = "
    jQuery(function($) {
        function zinepsToggleFreeShippingField() {
            // Find all toggle checkboxes on the page
            $('.zineps-free-shipping-toggle').each(function() {
                var isChecked = $(this).is(':checked');
                var thresholdField = $(this).closest('tr').next('tr').find('.zineps-free-shipping-threshold-field');
                
                if (isChecked) {
                    thresholdField.closest('tr').show();
                } else {
                    thresholdField.closest('tr').hide();
                }
            });
        }

        // Use event delegation for elements loaded via AJAX (like in the shipping modal)
        $('body').on('change', '.zineps-free-shipping-toggle', zinepsToggleFreeShippingField);

        // Run on document ready and a short delay for AJAX-loaded content
        zinepsToggleFreeShippingField();
        setTimeout(zinepsToggleFreeShippingField, 500);
    });
    ";

    return $original_js . $free_shipping_js;
}

/**
 * Inline script: on Default Label Settings, refetch carriers/methods when Country from/to change.
 */
function zineps_get_settings_country_refresh_js()
{
    $nonce = esc_js(wp_create_nonce('zineps-settings-shipping-nonce'));
    $rest_root = esc_js(untrailingslashit(zineps_rest_url()));
    $rest_nonce = esc_js(wp_create_nonce('wp_rest'));
    return "
    jQuery(function($) {
        window.zinepsRestRoot = window.zinepsRestRoot || '{$rest_root}';
        window.zinepsRestNonce = window.zinepsRestNonce || '{$rest_nonce}';
        if (typeof window.zinepsRestPost !== 'function') {
            window.zinepsRestPost = function(route, data) {
                return $.ajax({
                    url: window.zinepsRestRoot + route,
                    type: 'POST',
                    contentType: 'application/json',
                    dataType: 'json',
                    data: JSON.stringify(data || {}),
                    beforeSend: function(xhr) {
                        xhr.setRequestHeader('X-WP-Nonce', window.zinepsRestNonce);
                    }
                });
            };
        }
        var fromSel = $('#zineps_default_country_from');
        var toSel = $('#zineps_default_country_to');
        if (!fromSel.length || !toSel.length) {
            return;
        }
        var refreshTimer = null;
        function refreshShippingOptions() {
            var carrierSelect = $('#zineps_default_carrier');
            var methodSelect = $('#zineps_default_method');
            if (!carrierSelect.length || !methodSelect.length) {
                return;
            }
            var prevContract = carrierSelect.val();
            var prevMethod = methodSelect.val();
            carrierSelect.prop('disabled', true);
            methodSelect.prop('disabled', true);
            zinepsRestPost('/admin/settings/shipping-options', {
                country_from: fromSel.val(),
                country_to: toSel.val(),
                _wpnonce: '{$nonce}'
            }).done(function(res) {
                if (!res || !res.success || !res.data) {
                    return;
                }
                var contracts = res.data.contracts || {};
                var methods = res.data.methods || {};
                window.zinepsMethods = methods;
                carrierSelect.empty().append($('<option>', { value: '', text: ' -- Select a Contract -- ' }));
                $.each(contracts, function(id, data) {
                    carrierSelect.append($('<option>', { value: id, text: data.label, 'data-carrier': data.carrierCode }));
                });
                if (prevContract && Object.prototype.hasOwnProperty.call(contracts, prevContract)) {
                    carrierSelect.val(prevContract);
                } else {
                    carrierSelect.val('');
                }
                methodSelect.attr('data-selected', (prevContract && Object.prototype.hasOwnProperty.call(contracts, prevContract)) ? prevMethod : '');
                if (typeof zinepsRefreshMethods === 'function' && carrierSelect[0]) {
                    zinepsRefreshMethods(carrierSelect[0]);
                }
            }).always(function() {
                carrierSelect.prop('disabled', false);
                methodSelect.prop('disabled', false);
            });
        }
        function scheduleRefresh() {
            clearTimeout(refreshTimer);
            refreshTimer = setTimeout(refreshShippingOptions, 250);
        }
        fromSel.on('change', scheduleRefresh);
        toSel.on('change', scheduleRefresh);
    });
    ";
}


/*
================================================================================
SECTION V: FRONTEND CHECKOUT FUNCTIONALITY (PICKUP POINTS)
--------------------------------------------------------------------------------
This section handles all logic for displaying and managing pickup point
selection on the WooCommerce checkout page.
================================================================================
*/

/**
 * Returns Zineps shipping instance IDs that have pickup points enabled.
 *
 * @return int[]
 */
function zineps_get_pickup_enabled_instance_ids()
{
    if (!class_exists('WC_Shipping_Zones')) {
        return [];
    }

    $ids = [];
    $zones = WC_Shipping_Zones::get_zones();
    $zones[] = ['zone_id' => 0];

    foreach ($zones as $zone_data) {
        $zone_id = isset($zone_data['zone_id']) ? (int) $zone_data['zone_id'] : (int) ($zone_data['id'] ?? 0);
        $zone = WC_Shipping_Zones::get_zone($zone_id);
        foreach ($zone->get_shipping_methods(true) as $method) {
            if ($method->id !== 'zineps_shipping' || empty($method->instance_id)) {
                continue;
            }
            if ($method->get_option('zineps_pickup_point') === 'yes') {
                $ids[] = (int) $method->instance_id;
            }
        }
    }

    return array_values(array_unique($ids));
}

/**
 * Enqueues and localizes the pickup point script on the checkout page.
 */
add_action('wp_enqueue_scripts', 'zineps_enqueue_frontend_pickup_script');
function zineps_enqueue_frontend_pickup_script()
{
    if (!is_checkout()) {
        return;
    }

    wp_register_script('zineps-pickup-js', '', ['jquery'], null, true);
    wp_enqueue_script('zineps-pickup-js');

    wp_register_style('zineps-pickup-css', false);
    wp_enqueue_style('zineps-pickup-css');
    wp_add_inline_style(
        'zineps-pickup-css',
        '.zineps-pickup-loading{display:flex;align-items:center;gap:8px;margin:8px 0;}'
        . '.zineps-pickup-spinner{width:16px;height:16px;border:2px solid #ccc;border-top-color:#2271b1;border-radius:50%;animation:zineps-pickup-spin .8s linear infinite;}'
        . '@keyframes zineps-pickup-spin{to{transform:rotate(360deg);}}'
        . '.zineps-pickup-placeholder{margin-top:6px;}'
        // Don't set color/background so the dropdown inherits the theme's styling.
        . '.zineps-pickup-placeholder select.zineps-pickup-point{width:100%;max-width:100%;}'
        . '.wc-block-components-radio-control__option .zineps-pickup-placeholder{padding-left:32px;}'
    );

    wp_localize_script(
        'zineps-pickup-js',
        'zineps_pickup',
        [
            'rest_url' => untrailingslashit(zineps_rest_url()),
            'rest_nonce' => wp_create_nonce('wp_rest'),
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('zineps-pickup-nonce'),
            'pickup_instances' => zineps_get_pickup_enabled_instance_ids(),
            'checkout_fields' => zineps_pickup_checkout_field_names(),
            'i18n_notes_restore_failed' => __('Your order note could not be restored. Please enter it again before placing your order:', 'zineps-shipping-for-woocommerce'),
            'saved_order_notes' => WC()->session ? WC()->session->get('zineps_pickup_checkout_notes') : null,
            'i18n_loading' => __('Loading pickup points…', 'zineps-shipping-for-woocommerce'),
            'i18n_error' => __('Could not load pickup points. Please try again.', 'zineps-shipping-for-woocommerce'),
            'i18n_retry' => __('Try again', 'zineps-shipping-for-woocommerce'),
            'i18n_pickup_required' => __('Please select a pickup point for your chosen shipping method.', 'zineps-shipping-for-woocommerce'),
        ]
    );

    wp_add_inline_script('zineps-pickup-js', zineps_get_pickup_js());
}

/**
 * Generates the JavaScript for the frontend pickup point selection logic.
 */
function zineps_get_pickup_js()
{
    return <<<'JS'
jQuery(function($) {
    var pickupRequest = null;
    var pickupClearRequest = null;
    var pickupRefreshVersion = 0;
    var refreshTimer = null;
    var blockSyncTimer = null;
    var lastFetchKey = '';
    var lastRefreshSignature = '';
    var pickupLaunching = false;
    var pickupSessionClearRequired = false;
    var lastClassicMethodId = null;
    var addressDebounceTimer = null;
    var ADDRESS_DEBOUNCE_MS = 800;
    var pickupInstances = (zineps_pickup.pickup_instances || []).map(String);

    function readFormField(selectors) {
        for (var i = 0; i < selectors.length; i++) {
            var $el = $(selectors[i]).first();
            if ($el.length && $el.val()) {
                return String($el.val());
            }
        }
        return '';
    }

    function isBlockCheckout() {
        return $('.wc-block-checkout').length > 0;
    }

    function isPickupInstance(methodId) {
        return pickupInstances.indexOf(String(methodId)) !== -1;
    }

    function parseZinepsInstanceId(value) {
        var match = String(value || '').match(/zineps_shipping[:_](\d+)/i);
        return match ? match[1] : null;
    }

    function getSelectedBlockRate() {
        var cart = window.wp && wp.data && wp.data.select ? wp.data.select('wc/store/cart') : null;
        var packages = cart && cart.getShippingRates ? cart.getShippingRates() || [] : [];
        for (var i = 0; i < packages.length; i++) {
            var rates = packages[i].shipping_rates || [];
            for (var j = 0; j < rates.length; j++) {
                if (rates[j].selected) return rates[j];
            }
        }
        return null;
    }

    function getSelectedMethodId() {
        if (isBlockCheckout()) {
            var rate = getSelectedBlockRate();
            if (!rate) return null;
            return rate.method_id === 'zineps_shipping' && rate.instance_id
                ? String(rate.instance_id) : parseZinepsInstanceId(rate.rate_id);
        }
        var resolved = null;
        if (!resolved) {
            var classic = $('input[type="radio"][id*="zineps_shipping_"]:checked');
            if (classic.length) {
                var classicMatch = (classic.attr('id') || '').match(/zineps_shipping_(\d+)/);
                if (classicMatch) {
                    resolved = classicMatch[1];
                }
            }
        }
        if (!resolved) {
            // Scope to the shipping-methods block (payment uses the same radio markup) and
            // iterate: reading only the first checked radio missed the selected shipping
            // method when another radio-control came first in the DOM.
            var $blockScope = $('.wc-block-components-shipping-rates-control, .wp-block-woocommerce-checkout-shipping-methods-block');
            if (!$blockScope.length) {
                $blockScope = $(document);
            }
            $blockScope.find('.wc-block-components-radio-control__input:checked, input[name^="radio-control"]:checked').each(function() {
                if (resolved) {
                    return;
                }
                var parsed = parseZinepsInstanceId($(this).val());
                if (parsed) {
                    resolved = parsed;
                }
            });
        }
        // Return only the method that is actually selected right now. Falling back to a
        // remembered id made the pickup dropdown re-appear under a previously selected
        // pickup method after switching to another method (Bug 2: wrong/unpredictable
        // method), because re-renders briefly clear the live selection.
        return resolved || null;
    }

    function normalizePostcode(value) {
        return String(value || '').replace(/\s+/g, '').toUpperCase();
    }

    function getShippingAddressPayload() {
        var address = {};
        var blocks = isBlockCheckout();
        if (blocks) {
            var cart = window.wp && wp.data && wp.data.select ? wp.data.select('wc/store/cart') : null;
            address = cart && cart.getCustomerData ? (cart.getCustomerData().shippingAddress || {}) : {};
        }
        var prefix = $('#ship-to-different-address-checkbox, input[name="ship_to_different_address"]').first().is(':checked') ? 'shipping' : 'billing';
        var payload = {};
        ['country', 'city', 'postcode', 'state', 'address_1', 'address_2'].forEach(function(field) {
            payload['shipping_' + field] = blocks ? String(address[field] || '')
                : readFormField(['#' + prefix + '_' + field, '[name="' + prefix + '_' + field + '"]']);
        });
        payload.shipping_postcode = normalizePostcode(payload.shipping_postcode);
        return payload;
    }

    function zinepsPickupRestPost(route, data) {
        var payload = $.extend({ security: zineps_pickup.nonce }, data || {});
        // Fall back to the (still registered) admin-ajax endpoints when the REST call is
        // blocked: a stale wp_rest nonce from page caching, disabled REST, or a custom/
        // classic checkout where REST does not reach us. This is what stopped pickup points
        // from loading for shops that moved from admin-ajax (<=1.3.22) to REST.
        var ajaxAction = {
            '/pickup/status': 'zineps_check_pickup_status',
            '/pickup/session': 'zineps_save_pickup_to_session',
            '/pickup/launch': 'zineps_launch_pickup'
        }[route];
        var deferred = $.Deferred();
        var active = null;

        function runAjaxFallback() {
            active = $.ajax({
                url: zineps_pickup.ajax_url,
                method: 'POST',
                dataType: 'json',
                data: $.extend({ action: ajaxAction }, payload)
            });
            active.done(deferred.resolve).fail(deferred.reject);
        }

        active = $.ajax({
            url: zineps_pickup.rest_url + route,
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(payload),
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-WP-Nonce', zineps_pickup.rest_nonce);
            }
        });
        active.done(deferred.resolve).fail(function(xhr, status) {
            if (status === 'abort') {
                deferred.reject(xhr, status);
            } else if (ajaxAction && zineps_pickup.ajax_url && (route !== '/pickup/launch'
                || ['rest_cookie_invalid_nonce', 'rest_no_route'].indexOf(xhr.responseJSON && xhr.responseJSON.code) !== -1)) {
                runAjaxFallback();
            } else {
                deferred.reject(xhr, status);
            }
        });

        // Preserve the jqXHR-like interface the callers rely on (.done/.fail + abort/readyState).
        var promise = deferred.promise();
        promise.abort = function() {
            if (active && typeof active.abort === 'function') {
                active.abort();
            }
        };
        promise.readyState = 1;
        deferred.always(function() {
            promise.readyState = 4;
        });
        return promise;
    }
    $(document).on('click', '.zineps-retry-pickup', function() {
        lastFetchKey = '';
        schedulePickupRefresh(false);
    });

    $(document).on('click', '.zineps-launch-pickup', function() {
        if (pickupLaunching) return;
        pickupLaunching = true;
        var button = $(this);
        var fields = { ship_to_different_address: '0' };
        $('form.checkout').serializeArray().forEach(function(field) {
            if (zineps_pickup.checkout_fields.indexOf(field.name) !== -1) {
                fields[field.name] = field.value;
            }
        });
        if (isBlockCheckout()) {
            var cart = wp.data.select('wc/store/cart');
            var customer = cart.getCustomerData();
            ['billing', 'shipping'].forEach(function(type) {
                var address = customer[type + 'Address'] || {};
                Object.keys(address).forEach(function(key) { fields[type + '_' + key] = address[key]; });
            });
            fields.ship_to_different_address = '1';
            var checkout = wp.data.select('wc/store/checkout');
            if (checkout && checkout.getOrderNotes) fields.order_comments = checkout.getOrderNotes();
        }
        button.prop('disabled', true);
        button.closest('.zineps-hosted-pickup').find('.zineps-pickup-error').text('');
        zinepsPickupRestPost('/pickup/launch', { checkout_fields: fields, method_id: getSelectedMethodId() }).done(function(response) {
            if (response.success && response.data.launchUrl) {
                window.location.assign(response.data.launchUrl);
                return;
            }
            button.closest('.zineps-hosted-pickup').find('.zineps-pickup-error').text(response.data && response.data.message || zineps_pickup.i18n_error);
        }).fail(function() {
            button.closest('.zineps-hosted-pickup').find('.zineps-pickup-error').text(zineps_pickup.i18n_error);
        }).always(function() { pickupLaunching = false; button.prop('disabled', false); });
    });

    function getPickupAjaxData(methodId, payload) {
        return $.extend({ method_id: methodId }, payload);
    }

    function getAddressKey(payload) {
        return (payload.shipping_postcode || '') + '|' + (payload.shipping_city || '') + '|' + (payload.shipping_country || '') + '|' + (payload.shipping_state || '') + '|' + (payload.shipping_address_1 || '') + '|' + (payload.shipping_address_2 || '');
    }

    function getRefreshSignature(methodId, payload) {
        return String(methodId || '') + '|' + getAddressKey(payload);
    }

    function loadingHtml() {
        return '<p class="zineps-pickup-loading"><span class="zineps-pickup-spinner" aria-hidden="true"></span><span>' + zineps_pickup.i18n_loading + '</span></p>';
    }

    function getSelectedRateOption(methodId) {
        // Scope to the shipping-methods block only. Payment methods and other block
        // controls reuse the same radio-control markup, so an unscoped lookup could
        // attach the pickup dropdown under the wrong control when more than one
        // Zineps method is present.
        var $scope = $('.wc-block-components-shipping-rates-control, .wp-block-woocommerce-checkout-shipping-methods-block');
        if (!$scope.length) {
            $scope = $(document);
        }
        // Prefer the option whose radio matches the resolved pickup method id so the
        // dropdown always lands under the pickup method, not whichever radio is first.
        if (methodId) {
            var $match = $scope.find('.wc-block-components-radio-control__input, input[name^="radio-control"]').filter(function() {
                return parseZinepsInstanceId($(this).val()) === String(methodId);
            }).first();
            if ($match.length) {
                return $match.closest('.wc-block-components-radio-control__option');
            }
        }
        var $checked = $scope.find('.wc-block-components-radio-control__input:checked, input[name^="radio-control"]:checked').first();
        if (!$checked.length) {
            return $();
        }
        return $checked.closest('.wc-block-components-radio-control__option');
    }

    function removePickupMount() {
        $('#zineps-pickup-mount').remove();
    }

    function getOrCreatePlaceholder(methodId) {
        if (isBlockCheckout()) {
            if (!methodId || !isPickupInstance(methodId)) {
                removePickupMount();
                return $();
            }
            var $option = getSelectedRateOption(methodId);
            if (!$option.length) {
                return $();
            }
            var $mount = $option.find('#zineps-pickup-mount');
            if (!$mount.length) {
                removePickupMount();
                $option.append('<div id="zineps-pickup-mount" class="placeholdershipping zineps-pickup-placeholder"></div>');
                $mount = $option.find('#zineps-pickup-mount');
            }
            return $mount;
        }
        var placeholderId = 'zineps_pickup_place_' + methodId;
        if (!$('#' + placeholderId).length) {
            // Classic checkout renders labels as for="shipping_method_0_zineps_shipping_28",
            // so match by suffix; an exact "zineps_shipping_28" label still matches too.
            var label = $('label[for$="zineps_shipping_' + methodId + '"]').first();
            if (label.length) {
                label.after('<div class="placeholdershipping zineps-pickup-placeholder" id="' + placeholderId + '"></div>');
            }
        }
        return $('#' + placeholderId);
    }

    function clearPickupSession() {
        if (!pickupClearRequest || pickupClearRequest.readyState === 4) {
            pickupClearRequest = zinepsPickupRestPost('/pickup/session', { pickup_point: '' });
        }
        return pickupClearRequest;
    }

    function isAddressComplete(payload) {
        return !!(payload.shipping_country && payload.shipping_postcode && payload.shipping_city);
    }

    function scheduleAddressPickupRefresh(clearSession) {
        // The outer timer is the debounce; refreshPickupPoints then runs promptly.
        // Passing ADDRESS_DEBOUNCE_MS to both stacked two full debounces on top of each
        // other (~3.6s+), which made the block-checkout list feel like it never updated.
        clearTimeout(addressDebounceTimer);
        addressDebounceTimer = setTimeout(function() {
            refreshPickupPoints(clearSession, 150);
        }, ADDRESS_DEBOUNCE_MS);
    }

    function schedulePickupRefresh(clearSession) {
        refreshPickupPoints(clearSession, 300);
    }

    function refreshPickupPoints(clearSession, delay) {
        if (typeof delay !== 'number') {
            delay = 300;
        }
        var version = ++pickupRefreshVersion;
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(function() {
            if (pickupRequest && pickupRequest !== pickupClearRequest && pickupRequest.readyState !== 4) {
                pickupRequest.abort();
            }

            if (clearSession) {
                pickupSessionClearRequired = true;
                setPickupExtensionData('');
                $('.zineps-pickup-placeholder').empty().hide();
            }

            var clearRequest = null;
            if (pickupSessionClearRequired) {
                clearRequest = clearPickupSession();
                pickupRequest = clearRequest;
                clearRequest.done(function() {
                    pickupSessionClearRequired = false;
                });
            }

            var methodId = getSelectedMethodId();
            if (!methodId || !isPickupInstance(methodId)) {
                removePickupMount();
                return;
            }

            var payload = getShippingAddressPayload();
            if (!isAddressComplete(payload)) {
                return;
            }

            var fetchKey = getRefreshSignature(methodId, payload);
            // Still re-inject if a checkout re-render removed the dropdown, otherwise it
            // never re-opens when returning to the same method/address.
            if (fetchKey === lastFetchKey && $('.zineps-pickup-point').length) {
                return;
            }

            var $placeholder = getOrCreatePlaceholder(methodId);
            if (!$placeholder.length) {
                return;
            }

            lastFetchKey = fetchKey;
            $placeholder.html(loadingHtml()).show();

            function fetchPickupStatus() {
                if (version !== pickupRefreshVersion) return;
                pickupRequest = zinepsPickupRestPost('/pickup/status', getPickupAjaxData(methodId, payload))
                    .done(function(response) {
                        if (version !== pickupRefreshVersion || getSelectedMethodId() !== methodId) return;
                        var $ph = getOrCreatePlaceholder(methodId);
                        if (!$ph.length) {
                            return;
                        }
                        if (response.success && response.data.pickup_point && response.data.html) {
                            $ph.html(response.data.html).show();
                            syncPickupExtensionData();
                        } else {
                            $ph.empty().hide();
                        }
                    })
                    .fail(showPickupRequestError);
            }

            function showPickupRequestError(xhr, status) {
                if (version === pickupRefreshVersion && status !== 'abort') {
                    var $ph = getOrCreatePlaceholder(methodId);
                    if ($ph.length) {
                        $ph.html('<p class="woocommerce-error">' + zineps_pickup.i18n_error + '</p><button type="button" class="button zineps-retry-pickup">' + zineps_pickup.i18n_retry + '</button>').show();
                    }
                }
            }

            if (clearRequest) {
                clearRequest.done(fetchPickupStatus).fail(showPickupRequestError);
            } else {
                fetchPickupStatus();
            }
        }, delay);
    }

    function initBlockWatcher() {
        if (!isBlockCheckout() || !window.wp || !wp.data || !wp.data.subscribe) {
            return;
        }

        wp.data.subscribe(function() {
            clearTimeout(blockSyncTimer);
            blockSyncTimer = setTimeout(function() {
                var rate = getSelectedBlockRate();
                if (!rate) return;
                var methodId = getSelectedMethodId();
                var payload = getShippingAddressPayload();

                // React to the settled store state for BOTH the selected method and the
                // address. The previous address-only gate ignored method changes, so
                // selecting the pickup method did not reliably show the dropdown.
                var signature = getRefreshSignature(rate.rate_id || rate.method_id + ':' + rate.instance_id, payload);
                if (signature === lastRefreshSignature) {
                    return;
                }
                lastRefreshSignature = signature;

                if (!methodId || !isPickupInstance(methodId)) {
                    pickupSessionClearRequired = true;
                    refreshPickupPoints(false, 0);
                    setPickupExtensionData('');
                    removePickupMount();
                    return;
                }
                if (!isAddressComplete(payload)) {
                    return;
                }
                refreshPickupPoints(false, 150);
            }, 350);
        });

        var ratesContainer = document.querySelector('.wc-block-components-shipping-rates-control, .wp-block-woocommerce-checkout-shipping-methods-block');
        if (ratesContainer && !ratesContainer.__zinepsObserved) {
            ratesContainer.__zinepsObserved = true;
            var domTimer = null;
            var observer = new MutationObserver(function() {
                clearTimeout(domTimer);
                domTimer = setTimeout(function() {
                    var mount = document.getElementById('zineps-pickup-mount');
                    if (mount && mount.querySelector('.zineps-pickup-point')) {
                        return;
                    }
                    if (!mount && getSelectedMethodId() && isPickupInstance(getSelectedMethodId())) {
                        refreshPickupPoints(false, 500);
                    }
                }, 400);
            });
            observer.observe(ratesContainer, { childList: true, subtree: true });
        }
    }

    function restorePickupOrderNotes(attempt) {
        var notes = zineps_pickup.saved_order_notes;
        if (notes === null || notes === '') return;
        var checkout = wp.data.dispatch('wc/store/checkout');
        var checkbox = document.querySelector('.wc-block-checkout__add-note input[type="checkbox"]');
        if (checkout && typeof checkout.__internalSetOrderNotes === 'function') {
            if ((!checkbox || checkbox.disabled) && (attempt || 0) < 40) {
                setTimeout(function() { restorePickupOrderNotes((attempt || 0) + 1); }, 250);
                return;
            }
            // WooCommerce initializes visibility only on mount; checking first also clears its hidden note state.
            if (checkbox && !checkbox.disabled && !checkbox.checked) {
                checkbox.click();
            }
            checkout.__internalSetOrderNotes(notes);
            if (checkbox && !checkbox.disabled) return;
        }
        $('<div class="woocommerce-info" role="alert"></div>')
            .text(zineps_pickup.i18n_notes_restore_failed + ' ' + notes).prependTo('.wc-block-checkout');
    }

    function initWhenReady() {
        if (isBlockCheckout()) {
            var attempts = 0;
            (function waitForCart() {
                var cart = window.wp && wp.data && wp.data.select ? wp.data.select('wc/store/cart') : null;
                if (!cart || !cart.getShippingRates) {
                    if (++attempts < 40) {
                        setTimeout(waitForCart, 250);
                    }
                    return;
                }
                restorePickupOrderNotes();
                initBlockWatcher();
                var rate = getSelectedBlockRate();
                lastRefreshSignature = rate ? getRefreshSignature(rate.rate_id || rate.method_id + ':' + rate.instance_id, getShippingAddressPayload()) : '';
                refreshPickupPoints(false);
            })();
            return;
        }
        lastClassicMethodId = getSelectedMethodId();
        refreshPickupPoints(false);
    }

    window.zinepsCheckPickup = function() {
        schedulePickupRefresh(false);
    };

    function setPickupExtensionData(value) {
        var pickupId = String(value === undefined || value === null ? '' : value).trim();
        try {
            var dispatch = wp.data.dispatch('wc/store/checkout');
            if (dispatch && typeof dispatch.setExtensionData === 'function') {
                dispatch.setExtensionData('zineps-shipping-for-woocommerce', {
                    pickup_point: pickupId
                });
            }
        } catch (e) {}
    }
    window.zinepsSetPickupExtensionData = setPickupExtensionData;

    function syncPickupExtensionData() {
        setPickupExtensionData($('.zineps-pickup-point').first().val());
    }

    function pickupSelectionIsMissing() {
        var pickup = String($('.zineps-pickup-point').first().val() || '').trim();
        return !pickup;
    }

    function runPickupCheckoutValidation() {
        var methodId = getSelectedMethodId();
        if (!methodId || !isPickupInstance(methodId)) {
            return true;
        }
        if (pickupSelectionIsMissing()) {
            return {
                errorMessage: zineps_pickup.i18n_pickup_required
            };
        }
        syncPickupExtensionData();
        return true;
    }

    function initCheckoutValidation() {
        var attempts = 0;
        (function waitForBlocksCheckout() {
            if (window.wc && wc.blocksCheckoutEvents && typeof wc.blocksCheckoutEvents.onCheckoutValidation === 'function') {
                wc.blocksCheckoutEvents.onCheckoutValidation(runPickupCheckoutValidation);
                if (typeof wc.blocksCheckoutEvents.onCheckoutFail === 'function') {
                    wc.blocksCheckoutEvents.onCheckoutFail(refreshRejectedPickup);
                }
                return;
            }
            if (++attempts < 40) {
                setTimeout(waitForBlocksCheckout, 250);
            }
        })();
    }

    initWhenReady();
    initCheckoutValidation();

    function refreshRejectedPickup() {
        if (!isPickupInstance(getSelectedMethodId())) {
            return true;
        }
        lastFetchKey = '';
        $('.zineps-pickup-point').blur();
        refreshPickupPoints(false, 0);
        return true;
    }

    $(document.body).on('checkout_error', refreshRejectedPickup);

    $(document).on('change blur', '#shipping-postcode, #shipping_postcode, #shipping-city, #shipping_city, input[name="shipping_postcode"], input[name="shipping_city"]', function() {
        scheduleAddressPickupRefresh(false);
    });

    $(document.body).on('updated_checkout', function() {
        schedulePickupRefresh(false);
    });
    $(document).on('change', 'input[type="radio"][id*="zineps_shipping_"], input.shipping_method, .wc-block-components-radio-control__input, input[name^="radio-control"]', function() {
        var methodId = getSelectedMethodId();
        if (!isBlockCheckout() && methodId !== lastClassicMethodId) {
            lastClassicMethodId = methodId;
            pickupSessionClearRequired = true;
            setPickupExtensionData('');
            $('.zineps-pickup-placeholder').empty().hide();
        }
        lastRefreshSignature = '';
        schedulePickupRefresh(false);
    });
    $(document.body).on('change', '#shipping-country, #shipping_country, #shipping_city, #shipping_postcode, #shipping_address_1, #shipping_address_2, #shipping_state, #billing_address_1, #billing_address_2, #billing_state, #billing-country, #billing_country, #billing_city, #billing_postcode, #ship-to-different-address-checkbox, input[name="ship_to_different_address"]', function() {
        lastRefreshSignature = '';
        scheduleAddressPickupRefresh(false);
    });
});

JS;
}

/**
 * AJAX handler to check if a selected shipping method is a pickup point method.
 * If it is, it returns the HTML for the pickup point selector.
 */
add_action('wp_ajax_zineps_check_pickup_status', 'zineps_check_pickup_status');
add_action('wp_ajax_nopriv_zineps_check_pickup_status', 'zineps_check_pickup_status');
function zineps_sync_checkout_shipping_address_from_request()
{
    if (!function_exists('WC') || !WC()->customer) {
        return;
    }

    $before = [
        'country' => (string) WC()->customer->get_shipping_country(),
        'city' => (string) WC()->customer->get_shipping_city(),
        'postcode' => preg_replace('/\s+/', '', (string) WC()->customer->get_shipping_postcode()),
    ];

    $map = [
        'shipping_country' => 'set_shipping_country',
        'shipping_city' => 'set_shipping_city',
        'shipping_postcode' => 'set_shipping_postcode',
    ];

    foreach ($map as $post_key => $setter) {
        if (!empty($_POST[$post_key])) {
            $value = sanitize_text_field(wp_unslash($_POST[$post_key]));
            if ($post_key === 'shipping_postcode') {
                $value = preg_replace('/\s+/', '', $value);
            }
            WC()->customer->{$setter}($value);
        }
    }

    if (empty($_POST['shipping_postcode']) && !empty($_POST['shipping_first_name'])) {
        $first_name = sanitize_text_field(wp_unslash($_POST['shipping_first_name']));
        if (zineps_looks_like_nl_postcode($first_name)) {
            WC()->customer->set_shipping_postcode(zineps_normalize_nl_postcode($first_name));
        }
    }

    if (!WC()->session) {
        return;
    }

    if (!empty($_POST['shipping_country'])) {
        WC()->session->set('customer_shipping_country', sanitize_text_field(wp_unslash($_POST['shipping_country'])));
    }
    if (!empty($_POST['shipping_city'])) {
        WC()->session->set('customer_shipping_city', sanitize_text_field(wp_unslash($_POST['shipping_city'])));
    }
    if (!empty($_POST['shipping_postcode'])) {
        WC()->session->set(
            'customer_shipping_postcode',
            preg_replace('/\s+/', '', sanitize_text_field(wp_unslash($_POST['shipping_postcode'])))
        );
    }

    $after = [
        'country' => (string) WC()->customer->get_shipping_country(),
        'city' => (string) WC()->customer->get_shipping_city(),
        'postcode' => preg_replace('/\s+/', '', (string) WC()->customer->get_shipping_postcode()),
    ];

    if ($before !== $after) {
        WC()->session->set('zineps_cache_api', null);
    }
}

function zineps_normalize_nl_postcode($value)
{
    return strtoupper(preg_replace('/\s+/', '', (string) $value));
}

function zineps_looks_like_nl_postcode($value)
{
    $normalized = zineps_normalize_nl_postcode($value);

    return $normalized !== '' && preg_match('/^[1-9][0-9]{3}[A-Z]{2}$/', $normalized);
}

function zineps_resolve_postcode_for_pickup_address(array $address)
{
    if (!empty($address['postcode']) && zineps_looks_like_nl_postcode($address['postcode'])) {
        return zineps_normalize_nl_postcode($address['postcode']);
    }

    $candidates = [];
    if (!empty($_POST['shipping_first_name'])) {
        $candidates[] = sanitize_text_field(wp_unslash($_POST['shipping_first_name']));
    }
    if (function_exists('WC') && WC()->customer) {
        $candidates[] = (string) WC()->customer->get_shipping_first_name();
    }

    foreach ($candidates as $candidate) {
        if (zineps_looks_like_nl_postcode($candidate)) {
            return zineps_normalize_nl_postcode($candidate);
        }
    }

    return zineps_normalize_nl_postcode($address['postcode'] ?? '');
}

/**
 * Looks up a Dutch city name for a postcode via PDOK Locatieserver (cached).
 *
 * @param string $postcode Normalized NL postcode.
 * @return string City name or empty string.
 */
function zineps_lookup_nl_city_by_postcode($postcode)
{
    $postcode = zineps_normalize_nl_postcode($postcode);
    if (!zineps_looks_like_nl_postcode($postcode)) {
        return '';
    }

    $cache_key = 'zineps_nl_city_' . strtolower($postcode);
    $cached = get_transient($cache_key);
    if (is_string($cached)) {
        return $cached;
    }

    $response = wp_remote_get(
        add_query_arg(
            [
                'q' => $postcode,
                'fq' => 'type:postcode',
                'rows' => 1,
            ],
            'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free'
        ),
        ['timeout' => 8]
    );
    if (is_wp_error($response)) {
        return '';
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    $city = '';
    if (is_array($body) && !empty($body['response']['docs'][0]['woonplaatsnaam'])) {
        $city = sanitize_text_field((string) $body['response']['docs'][0]['woonplaatsnaam']);
    }

    set_transient($cache_key, $city, WEEK_IN_SECONDS);

    return $city;
}

/**
 * Resolves city for parcel shop API calls.
 *
 * @param array $address Address with country, city, postcode keys.
 * @return string
 */
function zineps_resolve_city_for_pickup_address(array $address)
{
    $city = sanitize_text_field((string) ($address['city'] ?? ''));
    if ($city !== '') {
        return $city;
    }

    if (isset($_POST['billing_country'])) {
        return strtoupper((string) ($address['country'] ?? '')) === 'NL'
            ? zineps_lookup_nl_city_by_postcode($address['postcode'] ?? '')
            : '';
    }

    if (!empty($_POST['shipping_city'])) {
        $city = sanitize_text_field(wp_unslash($_POST['shipping_city']));
        if ($city !== '') {
            return $city;
        }
    }

    if (function_exists('WC') && WC()->customer) {
        $city = (string) WC()->customer->get_shipping_city();
        if ($city !== '') {
            return $city;
        }
    }

    if (function_exists('WC') && WC()->session && WC()->session->get('customer_shipping_city')) {
        $city = (string) WC()->session->get('customer_shipping_city');
        if ($city !== '') {
            return $city;
        }
    }

    $postcode = zineps_resolve_postcode_for_pickup_address($address);
    if ($postcode !== '' && strtoupper((string) ($address['country'] ?? 'NL')) === 'NL') {
        return zineps_lookup_nl_city_by_postcode($postcode);
    }

    return '';
}

function zineps_get_pickup_address_for_api()
{
    if (isset($_POST['billing_country'])) {
        $prefix = !empty($_POST['ship_to_different_address']) && !wc_ship_to_billing_address_only()
            ? 'shipping_' : 'billing_';
        $address = [];
        foreach (['country', 'city', 'postcode'] as $field) {
            $address[$field] = sanitize_text_field(wp_unslash($_POST[$prefix . $field] ?? ''));
        }
        $address['country'] = strtoupper(preg_replace('/\s+/', '', $address['country']));
        $address['postcode'] = zineps_normalize_nl_postcode($address['postcode']);
        $address['city'] = zineps_resolve_city_for_pickup_address($address);

        return $address;
    }

    $address = [
        'country' => 'NL',
        'city' => '',
        'postcode' => '',
    ];

    if (function_exists('WC') && WC()->customer) {
        $address['country'] = (string) WC()->customer->get_shipping_country();
        $address['city'] = (string) WC()->customer->get_shipping_city();
        $address['postcode'] = preg_replace('/\s+/', '', (string) WC()->customer->get_shipping_postcode());
    }

    if (function_exists('WC') && WC()->session) {
        if (WC()->session->get('customer_shipping_country')) {
            $address['country'] = (string) WC()->session->get('customer_shipping_country');
        }
        if (WC()->session->get('customer_shipping_city')) {
            $address['city'] = (string) WC()->session->get('customer_shipping_city');
        }
        if (WC()->session->get('customer_shipping_postcode')) {
            $address['postcode'] = preg_replace('/\s+/', '', (string) WC()->session->get('customer_shipping_postcode'));
        }
    }

    $post_map = [
        'shipping_country' => 'country',
        'shipping_city' => 'city',
        'shipping_postcode' => 'postcode',
    ];
    foreach ($post_map as $post_key => $field) {
        if (empty($_POST[$post_key])) {
            continue;
        }
        $value = sanitize_text_field(wp_unslash($_POST[$post_key]));
        if ($field === 'postcode') {
            $value = preg_replace('/\s+/', '', $value);
        }
        if ($field === 'country') {
            $value = strtoupper(preg_replace('/\s+/', '', $value));
        }
        $address[$field] = $value;
    }

    if ($address['country'] === '') {
        $address['country'] = 'NL';
    }
    $address['postcode'] = zineps_resolve_postcode_for_pickup_address($address);
    $address['city'] = zineps_resolve_city_for_pickup_address($address);

    return $address;
}

function zineps_get_pickup_status_data()
{
    zineps_sync_checkout_shipping_address_from_request();

    $method_id = absint($_POST['method_id'] ?? 0);
    $pickup_enabled = false;
    $html = '';

    $shipping_methods = WC()->shipping()->get_shipping_methods();

    if (isset($shipping_methods['zineps_shipping'])) {
        $instance = new $shipping_methods['zineps_shipping']($method_id);
        if ($instance->get_option('zineps_pickup_point') === 'yes') {
            $pickup_enabled = true;
            return zineps_hosted_pickup_status($instance);
        }
    }

    return ['pickup_point' => $pickup_enabled, 'html' => $html];
}

function zineps_check_pickup_status()
{
    check_ajax_referer('zineps-pickup-nonce', 'security');
    wp_send_json_success(zineps_get_pickup_status_data());
}

/**
 * AJAX handler to save the customer's chosen pickup point to the session.
 */
add_action('wp_ajax_zineps_save_pickup_to_session', 'zineps_save_pickup_to_session');
add_action('wp_ajax_nopriv_zineps_save_pickup_to_session', 'zineps_save_pickup_to_session');
function zineps_save_pickup_to_session_data($pickup_point)
{
    if ($pickup_point === '' && !isset($_POST['pickup_point'])) {
        return false;
    }

    if (!function_exists('WC') || !WC()->session) {
        return false;
    }

    if ($pickup_point !== '') {
        return false;
    }
    zineps_clear_verified_pickup();

    return [];
}

function zineps_save_pickup_to_session()
{
    check_ajax_referer('zineps-pickup-nonce', 'security');

    if (!isset($_POST['pickup_point'])) {
        wp_send_json_error(['message' => 'Missing pickup_point']);
    }

    $pickup_point = sanitize_text_field(wp_unslash($_POST['pickup_point']));
    zineps_save_pickup_to_session_data($pickup_point);
    wp_send_json_success();
}

/**
 * Registers pickup point data with the WooCommerce Blocks Store API checkout endpoint.
 */
add_action('woocommerce_blocks_loaded', 'zineps_register_checkout_store_api_extension');
function zineps_register_checkout_store_api_extension()
{
    if (!function_exists('woocommerce_store_api_register_endpoint_data')) {
        return;
    }
    woocommerce_store_api_register_endpoint_data([
        'endpoint' => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
        'namespace' => 'zineps-shipping-for-woocommerce',
        'schema_callback' => 'zineps_extend_checkout_schema',
        'schema_type' => ARRAY_A,
    ]);
}

/**
 * @return array<string, array<string, mixed>>
 */
function zineps_extend_checkout_schema()
{
    return [
        'pickup_point' => [
            'description' => __('Selected Zineps pickup point ID', 'zineps-shipping-for-woocommerce'),
            'type' => 'string',
            'context' => ['view', 'edit'],
            'readonly' => false,
            'optional' => true,
        ],
    ];
}

/**
 * Persists pickup point from block checkout request extensions on the order and in the session.
 *
 * @param WC_Order        $order   Order being created.
 * @param WP_REST_Request $request Checkout request.
 */
add_action('woocommerce_store_api_checkout_update_order_from_request', 'zineps_sync_pickup_from_checkout_request', 5, 2);
function zineps_sync_pickup_from_checkout_request($order, $request)
{
    if (!$request instanceof WP_REST_Request) {
        return;
    }

    $pickup = zineps_extract_pickup_point_from_request($request);
    zineps_set_checkout_request_pickup_point($pickup);


    if (!$order instanceof WC_Order) {
        return;
    }

    $shipping_methods = WC()->shipping()->get_shipping_methods();
    if (!isset($shipping_methods['zineps_shipping'])) {
        return;
    }

    $order_point = [];
    foreach ($order->get_items('shipping') as $item) {
        if ($item->get_method_id() !== 'zineps_shipping') {
            continue;
        }

        $method = new $shipping_methods['zineps_shipping'](absint($item->get_instance_id()));
        $valid = $method->get_option('zineps_pickup_point') === 'yes' && zineps_pickup_matches_method($method, $pickup);
        $verified = $valid ? zineps_verified_pickup($method) : null;
        $item->update_meta_data('zineps_pickup', $valid ? $pickup : '');
        $item->update_meta_data('_zineps_pickup_details', $verified ? $verified['point'] : []);
        $item->update_meta_data('_zineps_pickup_reference', $verified ? $verified['reference'] : '');
        zineps_write_pickup_delivery_meta($item, $verified ? $verified['point'] : null);
        if ($valid && $verified) {
            $order_point = $verified['point'];
        }
    }

    zineps_write_pickup_order_address($order, $order_point);
}

/**
 * Remembers pickup point from the current Store API checkout request.
 *
 * @param string|null $pickup Optional pickup point ID; null clears the cached value.
 */
function zineps_set_checkout_request_pickup_point($pickup = null)
{
    $GLOBALS['zineps_checkout_request_pickup_point'] = is_string($pickup) ? $pickup : '';
}

/**
 * @param WP_REST_Request|null $request Optional checkout request.
 * @return string
 */
function zineps_extract_pickup_point_from_request($request = null)
{
    if ($request instanceof WP_REST_Request) {
        $extensions = $request->get_param('extensions');
        if (is_array($extensions) && array_key_exists('pickup_point', $extensions['zineps-shipping-for-woocommerce'] ?? [])) {
            $raw = $extensions['zineps-shipping-for-woocommerce']['pickup_point'];
            if (is_scalar($raw)) {
                return sanitize_text_field((string) $raw);
            }
        }
    }

    return '';
}

/**
 * Parses a WooCommerce shipping rate key into a Zineps instance ID.
 *
 * @param string $method_id Rate key such as zineps_shipping_5 or zineps_shipping:5.
 * @return int
 */
function zineps_parse_zineps_shipping_instance_id($method_id)
{
    if (preg_match('/zineps_shipping[_:](\d+)/i', (string) $method_id, $matches)) {
        return absint($matches[1]);
    }

    return 0;
}

/**
 * Returns the active Zineps shipping instance when the chosen method requires a pickup point.
 *
 * @return WC_Zineps_Shipping_Method|null
 */
function zineps_get_chosen_pickup_shipping_instance()
{
    if (!WC()->session) {
        return null;
    }

    $chosen_methods = WC()->session->get('chosen_shipping_methods');
    if (empty($chosen_methods) || !is_array($chosen_methods)) {
        return null;
    }

    $shipping_methods = WC()->shipping()->get_shipping_methods();
    if (!isset($shipping_methods['zineps_shipping'])) {
        return null;
    }

    foreach ($chosen_methods as $chosen_method_id) {
        $instance_id = zineps_parse_zineps_shipping_instance_id($chosen_method_id);
        if (!$instance_id) {
            continue;
        }

        $instance = new $shipping_methods['zineps_shipping']($instance_id);

        if ($instance && $instance->get_option('zineps_pickup_point') === 'yes') {
            return $instance;
        }
    }

    return null;
}

/**
 * Whether the current checkout requires a pickup point selection.
 *
 * @param WC_Order|null $order Optional order being validated (block checkout).
 * @return bool
 */
function zineps_checkout_requires_pickup_point($order = null)
{
    $shipping_methods = WC()->shipping()->get_shipping_methods();
    if (!isset($shipping_methods['zineps_shipping'])) {
        return false;
    }

    if ($order && is_a($order, 'WC_Order')) {
        foreach ($order->get_items('shipping') as $item) {
            if ($item->get_method_id() !== 'zineps_shipping') {
                continue;
            }
            $instance = new $shipping_methods['zineps_shipping'](absint($item->get_instance_id()));
            if ($instance && $instance->get_option('zineps_pickup_point') === 'yes') {
                return true;
            }
        }
    }

    return (bool) zineps_get_chosen_pickup_shipping_instance();
}

/**
 * Reads the pickup point submitted at checkout from POST data, session, or request extensions.
 *
 * @return string
 */
function zineps_get_submitted_pickup_point()
{
    if (array_key_exists('zineps_checkout_request_pickup_point', $GLOBALS)) {
        return sanitize_text_field((string) $GLOBALS['zineps_checkout_request_pickup_point']);
    }

    if (isset($_POST['zineps_pickup_point'])) {
        return sanitize_text_field(wp_unslash($_POST['zineps_pickup_point']));
    }

    if (isset($_POST['pickup_point'])) {
        return sanitize_text_field(wp_unslash($_POST['pickup_point']));
    }

    if (WC()->session) {
        $session_value = WC()->session->get('zineps_pickup_point');
        if (is_string($session_value)) {
            return sanitize_text_field($session_value);
        }
    }

    return '';
}

function zineps_pickup_matches_method($method, $pickup)
{
    if ($pickup === '') {
        return false;
    }
    $selection = zineps_verified_pickup($method);
    return $selection && hash_equals($selection['point']['id'], $pickup);
}

/**
 * Validates that a pickup point was selected when required.
 *
 * @param WP_Error        $errors Error object to append validation messages to.
 * @param WC_Order|null   $order  Optional order for block checkout validation.
 */
function zineps_validate_pickup_point_selection($errors, $order = null)
{
    if (!is_a($errors, 'WP_Error')) {
        return;
    }
    if (!zineps_checkout_requires_pickup_point($order)) {
        zineps_clear_verified_pickup();
        return;
    }
    if (count((array) WC()->session->get('chosen_shipping_methods')) !== 1) {
        $errors->add('zineps_pickup_point', __('Pickup selection requires a single shipping package.', 'zineps-shipping-for-woocommerce'));
        return;
    }

    $methods = [];
    if ($order instanceof WC_Order) {
        $shipping_methods = WC()->shipping()->get_shipping_methods();
        foreach ($order->get_items('shipping') as $item) {
            if ($item->get_method_id() === 'zineps_shipping') {
                $method = new $shipping_methods['zineps_shipping'](absint($item->get_instance_id()));
                if ($method->get_option('zineps_pickup_point') === 'yes') {
                    $methods[] = $method;
                }
            }
        }
    } else {
        $methods[] = zineps_get_chosen_pickup_shipping_instance();
    }

    foreach ($methods as $method) {
        if ($method && zineps_pickup_matches_method($method, zineps_get_submitted_pickup_point())) {
            continue;
        }
        $errors->add(
            'zineps_pickup_point',
            __('Please select a pickup point for your chosen shipping method.', 'zineps-shipping-for-woocommerce')
        );
        break;
    }
}

add_action('woocommerce_after_checkout_validation', 'zineps_validate_pickup_point_classic_checkout', 10, 2);
function zineps_validate_pickup_point_classic_checkout($data, $errors)
{
    zineps_validate_pickup_point_selection($errors);
}

add_action('woocommerce_checkout_validate_order_before_payment', 'zineps_validate_pickup_point_block_checkout', 10, 2);
function zineps_validate_pickup_point_block_checkout($order, $errors)
{
    zineps_validate_pickup_point_selection($errors, $order);
}


/*
================================================================================
SECTION VI: ORDER PROCESSING & DATA HANDLING
--------------------------------------------------------------------------------
These functions handle saving Zineps data when an order is created and
displaying that data in the admin order view.
================================================================================
*/

/**
 * Saves Zineps-specific metadata (carrier, method, pickup point) to the order's
 * shipping item when the order is created at checkout.
 */
add_action('woocommerce_checkout_create_order_shipping_item', function ($item) {
    if ($item->get_method_id() !== 'zineps_shipping') {
        return;
    }

    $instance_id = absint($item->get_instance_id());
    if (!$instance_id) {
        return;
    }

    $shipping_methods = WC()->shipping()->get_shipping_methods();

    if (isset($shipping_methods['zineps_shipping'])) {
        $method = new $shipping_methods['zineps_shipping']($instance_id);
        if ($method && is_object($method)) {
            $carrier_selection = $method->get_option('zineps_carrier');
            $carrier = zineps_get_carrier_code_for_instance($method);
            $shipping_method = $method->get_option('zineps_method');
            $is_pickup_method = $method->get_option('zineps_pickup_point');
            $pickup_point_id = zineps_get_submitted_pickup_point();
            $contract_id = ctype_digit((string) $carrier_selection) ? (string) $carrier_selection : '';

            if (!empty($carrier))
                $item->add_meta_data('zineps_carrier', $carrier, true);
            if (!empty($contract_id))
                $item->add_meta_data('zineps_contract', $contract_id, true);
            if (!empty($shipping_method))
                $item->add_meta_data('zineps_method', $shipping_method, true);
            if (!empty($item->get_name()))
                $item->add_meta_data('zineps_method_title', $item->get_name(), true);
            if ($is_pickup_method === "yes" && zineps_pickup_matches_method($method, $pickup_point_id)) {
                $item->add_meta_data('zineps_pickup', $pickup_point_id, true);
                $verified = zineps_verified_pickup($method);
                $item->add_meta_data('_zineps_pickup_details', $verified['point'], true);
                $item->add_meta_data('_zineps_pickup_reference', $verified['reference'], true);
                zineps_write_pickup_delivery_meta($item, $verified['point']);
            }
        }
    }
});


/**
 * Displays the saved Zineps shipping data on the admin order edit screen and adds the print button.
 */
add_action('woocommerce_admin_order_data_after_shipping_address', function ($order) {
    foreach ($order->get_items('shipping') as $item_id => $item) {
        $carrier = $item->get_meta('zineps_carrier');
        $contract = $item->get_meta('zineps_contract');
        $method = $item->get_meta('zineps_method');
        $methodtitle = $item->get_meta('zineps_method_title');
        $pickup = $item->get_meta('zineps_pickup');

        if ($carrier)
            echo '<p><strong>Method title:</strong> ' . esc_html($methodtitle) . '</p>';
        if ($carrier)
            echo '<p><strong>Selected Carrier:</strong> ' . esc_html($carrier) . '</p>';
        if ($contract)
            echo '<p><strong>Selected Contract:</strong> ' . esc_html($contract) . '</p>';
        if ($method)
            echo '<p><strong>Selected Method:</strong> ' . esc_html($method) . '</p>';
        if ($pickup) {
            echo zineps_admin_pickup_point_html($pickup, $item->get_meta('_zineps_pickup_details'));
        }

        echo '<p class="form-field form-field-wide"><button type="button" class="button button-primary zineps-print-button" data-order-id="' . $order->get_id() . '">
            <span class="dashicons dashicons-printer" style="margin-top: 4px;"></span>
                 ' . __('Print / Generate Zineps Label', 'zineps-shipping-for-woocommerce') . '     
        </button></p>';
    }
});


/*
================================================================================
SECTION VII: PRINT LABEL FUNCTIONALITY (MODAL)
--------------------------------------------------------------------------------
This large, self-contained section manages the entire "Print Label" feature,
including the UI buttons, the modal window, AJAX handlers, and API calls for
creating and fetching labels.
================================================================================
*/

/*
 * -----------------------------------------------------------------------------
 * 7.1. UI - Buttons, Modal HTML, and Scripts
 * -----------------------------------------------------------------------------
 */

/**
 * Adds the "Print Zineps Label" button to the order actions on the legacy orders list.
 */
add_filter('woocommerce_admin_order_actions', 'zineps_add_legacy_order_action_button', 10, 2);
function zineps_add_legacy_order_action_button($actions, $order)
{
    $actions['zineps_print_label'] = [
        'url' => sprintf('#zineps-order-%d', $order->get_id()),
        'name' => __('Print Zineps Label', 'zineps-shipping-for-woocommerce'),
        'action' => 'zineps-print-button',
    ];
    return $actions;
}

/**
 * Adds the "Print Zineps Label" button to the order actions on the HPOS orders list.
 */
add_filter('woocommerce_orders_list_table_row_actions', 'zineps_add_hpos_order_action_button', 10, 2);
function zineps_add_hpos_order_action_button($actions, $order)
{
    $actions['zineps_print_label'] = sprintf(
        '<a href="#" class="button zineps-print-button" data-order-id="%d" aria-label="%s" title="%s"></a>',
        $order->get_id(),
        esc_attr__('Print Zineps Label', 'zineps-shipping-for-woocommerce'),
        esc_attr__('Print Zineps Label', 'zineps-shipping-for-woocommerce')
    );
    return $actions;
}

/**
 * Renders the main HTML structure for the label printing modal in the admin footer.
 */
// MODIFIED: Added the new checkbox to the modal HTML.
function zineps_print_label_modal_html()
{
    ?>
    <div class="zineps-modal-overlay" id="zineps-label-modal-overlay">
        <div class="zineps-modal-content">
            <div class="zineps-modal-header">
                <h2>Zineps Shipping Label</h2>
                <button class="zineps-modal-close-btn" aria-label="Close">×</button>
            </div>
            <div class="zineps-modal-body" id="zineps-modal-body">
                <p style="font-size: 12px; color: #666; margin: 0 0 10px 0;">First save the shipping method if you have changed the country.</p>
                <div class="dashicons dashicons-update zineps-modal-spinner"></div>
                <div class="zineps-modal-error notice notice-error"
                    style="display:none; padding: 10px; margin-bottom: 15px;"></div>
                <div class="zineps-view zineps-selection-view">
                    <p>Select the contract and method for this label. The original customer selection is pre-filled.</p>
                    <p id="zineps-modal-pickup-context"></p>
                    <p id="zineps-modal-saved-pickup"></p>
                    <div class="form-field">
                        <label for="zineps-modal-carrier">Contract</label>
                        <select id="zineps-modal-carrier" name="zineps_modal_carrier"></select>
                    </div>
                    <div class="form-field">
                        <label for="zineps-modal-method">Method</label>
                        <select id="zineps-modal-method" name="zineps_modal_method"></select>
                    </div>
                    <div class="form-field" id="zineps-modal-pickup-field" style="display:none;">
                        <label for="zineps-modal-pickup"><?php esc_html_e('Select Pickup Point', 'zineps-shipping-for-woocommerce'); ?></label>
                        <select id="zineps-modal-pickup" name="zineps_modal_pickup"></select>
                    </div>
                    <div class="form-field">
                        <label for="zineps-modal-complete-order"
                            style="font-weight: normal; display: inline-flex; align-items: center;">
                            <input type="checkbox" id="zineps-modal-complete-order" name="zineps_modal_complete_order"
                                style="width: auto; margin-right: 8px;">
                            <?php esc_html_e('Complete order when generating the label', 'zineps-shipping-for-woocommerce'); ?>
                        </label>
                    </div>
                </div>
                <div class="zineps-view zineps-label-view">
                    <iframe id="zineps-label-iframe"></iframe>
                </div>
            </div>
            <div class="zineps-modal-footer">
                <button type="button" class="button zineps-modal-cancel-btn">Cancel</button>
                <button type="button" class="button" id="zineps-modal-regenerate-btn">Regenerate</button>
                <button type="button" class="button button-primary" id="zineps-modal-generate-btn">Generate Label</button>
                <button type="button" class="button button-primary" id="zineps-modal-print-btn">Print Label</button>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Generates the inline CSS for the label printing modal and its buttons.
 */
function zineps_get_modal_css($is_legacy, $is_hpos)
{
    $css = "
        .zineps-modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 100000; align-items: center; justify-content: center; }
        .zineps-modal-content { background: #fff; padding: 20px; border-radius: 5px; width: 90%; max-width: 850px; min-height: 300px; height: 90vh; box-shadow: 0 5px 15px rgba(0,0,0,0.3); display: flex; flex-direction: column; }
        .zineps-modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #ddd; padding-bottom: 10px; }
        .zineps-modal-header h2 { margin: 0; }
        .zineps-modal-close-btn { font-size: 28px; line-height: 1; border: none; background: none; cursor: pointer; }
        .zineps-modal-body { flex-grow: 1; margin-top: 15px; }
        .zineps-view { display: none; height: 100%; }
        .zineps-label-view { display: flex; flex-direction: column; }
        #zineps-label-iframe { width: 100%; flex-grow: 1; border: 1px solid #ccc; }
        .zineps-selection-view .form-field { padding: 8px 0; } .zineps-selection-view label { font-weight: bold; display: block; margin-bottom: 5px; } .zineps-selection-view select { width: 100%; }
        .zineps-modal-spinner { display: none; text-align: center; font-size: 40px; color: #888; margin-top: 20%; animation: spin 1s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        .zineps-modal-footer { border-top: 1px solid #ddd; padding-top: 15px; margin-top: 15px; text-align: right; }
        .zineps-modal-footer .button { margin-left: 8px; }
    ";
    if ($is_legacy) {
        $css .= '.wc-action-button-zineps-print-button::after { font-family: "Dashicons"; content: "\f193"; }';
    } elseif ($is_hpos) {
        $css .= '.zineps-print-button::after { font-family: "Dashicons"; content: "\f193"; font-size: 1.3em; line-height: 1.3em; }';
    }
    return $css;
}

/**
 * Generates the inline JavaScript for all modal interactions.
 */
function zineps_get_modal_javascript($is_legacy, $is_hpos)
{
    $js_force_column = '';
    if ($is_legacy) {
        $js_force_column = "$('#woocommerce_actions-hide').filter(':not(:checked)').prop('checked', true); $('.column-woocommerce_actions').show();";
    } elseif ($is_hpos) {
        $js_force_column = "$('#wc_actions-hide').filter(':not(:checked)').prop('checked', true); $('.wc_actions, #wc_actions').show();";
    }

    $pickup_required = wp_json_encode(__('Please select a pickup point for your chosen shipping method.', 'zineps-shipping-for-woocommerce'));
    $pickup_error = wp_json_encode(__('Could not determine pickup points', 'zineps-shipping-for-woocommerce'));
    $pickup_label = wp_json_encode(__('Select Pickup Point', 'zineps-shipping-for-woocommerce'));
    $method_error = wp_json_encode(__('Could not load shipping methods. Please try again.', 'zineps-shipping-for-woocommerce'));
    $saved_pickup_label = wp_json_encode(__('Saved pickup point:', 'zineps-shipping-for-woocommerce'));
    $pickup_unavailable = wp_json_encode(__('Saved pickup point is not in these results. Verify the order address before choosing a replacement.', 'zineps-shipping-for-woocommerce'));
    $ajax_nonce = wp_create_nonce('zineps-print-label-nonce');
    $rest_root = esc_js(untrailingslashit(zineps_rest_url()));
    $rest_nonce = esc_js(wp_create_nonce('wp_rest'));
    return "
        jQuery(function($) {
            try { {$js_force_column} } catch(e) { console.error('Zineps Column Visibility Error:', e); }

            window.zinepsRestRoot = window.zinepsRestRoot || '{$rest_root}';
            window.zinepsRestNonce = window.zinepsRestNonce || '{$rest_nonce}';
            if (typeof window.zinepsRestPost !== 'function') {
                window.zinepsRestPost = function(route, data) {
                    return $.ajax({
                        url: window.zinepsRestRoot + route,
                        type: 'POST',
                        contentType: 'application/json',
                        dataType: 'json',
                        data: JSON.stringify(data || {}),
                        beforeSend: function(xhr) {
                            xhr.setRequestHeader('X-WP-Nonce', window.zinepsRestNonce);
                        }
                    });
                };
            }

            var modal = $('#zineps-label-modal-overlay');
            var spinner = modal.find('.zineps-modal-spinner');
            var selectionView = modal.find('.zineps-selection-view');
            var labelView = modal.find('.zineps-label-view');
            var errorView = modal.find('.zineps-modal-error');
            var carrierSelect = $('#zineps-modal-carrier');
            var methodSelect = $('#zineps-modal-method');
            var iframe = $('#zineps-label-iframe');
            var completeOrderCheckbox = $('#zineps-modal-complete-order'); // NEW: Reference to the new checkbox
            var currentOrderId = 0;
            var currentContractCarrierMap = {};
            var methodDetails = {};
            var pendingCheckoutPickup = '';
            var pickupSelect = $('#zineps-modal-pickup');
            var pickupField = $('#zineps-modal-pickup-field');
            var generateButton = $('#zineps-modal-generate-btn');
            var selectionRequest = 0;
            var pickupRequest = 0;

            function showView(view) {
                spinner.hide();
                modal.find('.zineps-view, .zineps-modal-error').hide();
                view.show();
                $('#zineps-modal-generate-btn').toggle(view.is(selectionView));
                $('#zineps-modal-print-btn, #zineps-modal-regenerate-btn').toggle(view.is(labelView));
            }

            function showError(message) {
                spinner.hide();
                modal.find('.zineps-view').hide();
                errorView.html(message).show();
                modal.find('.zineps-modal-footer .button:not(.zineps-modal-cancel-btn)').hide();
                closeModal();
            }

            function openModal(orderId) {
                currentOrderId = orderId;
                pendingCheckoutPickup = '';
                $('#zineps-modal-pickup-context, #zineps-modal-saved-pickup').text('');
                var requestId = ++selectionRequest;
                ++pickupRequest;
                generateButton.prop('disabled', true);
                modal.css('display', 'flex');
                spinner.show();
                modal.find('.zineps-view, .zineps-modal-error').hide();

                zinepsRestPost('/admin/labels/modal-data', { order_id: orderId, _wpnonce: '{$ajax_nonce}' }).done(function(response) {
                        if (requestId !== selectionRequest) return;
                        if (response.success) {
                            if(response.data.label_id) {
                                iframe.attr('src', 'data:application/pdf;base64,' + response.data.pdf_base64);
                                showView(labelView);
                            } else {
                                $('#zineps-modal-pickup-context').text('#' + currentOrderId + ' — ' + (response.data.pickup_search_address || ''));
                                $('#zineps-modal-saved-pickup').text(response.data.current_parcel_shop ? {$saved_pickup_label} + ' ' + response.data.current_parcel_shop : '');
                                currentContractCarrierMap = response.data.contract_carrier_map || {};
                                populateCarriers(response.data.contracts, response.data.current_contract);
                                var selectedContract = carrierSelect.val();
                                if (selectedContract && currentContractCarrierMap[selectedContract]) {
                                    fetchMethods(selectedContract, currentContractCarrierMap[selectedContract], response.data.current_method, response.data.current_parcel_shop);
                                }
                                // NEW: Set the checkbox state based on the default from settings.
                                completeOrderCheckbox.prop('checked', response.data.default_complete_order);
                                showView(selectionView);
                            }
                        } else {
                            showError(response.data.message);
                        }
                    }).fail(function() {
                        if (requestId !== selectionRequest) return;
                        showError('An unexpected AJAX error occurred.');
                    });
            }

            function closeModal() { ++selectionRequest; ++pickupRequest; modal.fadeOut(); }
            function populateCarriers(contracts, selectedContract) {
                carrierSelect.empty().append('<option value=\"\">-- Select Contract --</option>');
                $.each(contracts, function(contractId, row) { carrierSelect.append($('<option>', { value: contractId, text: row.label })); });
                if(selectedContract) carrierSelect.val(String(selectedContract));
            }
            function fetchMethods(contractId, carrierCode, selectedMethod, selectedPoint) {
                var requestId = ++selectionRequest;
                pendingCheckoutPickup = '';
                ++pickupRequest;
                methodDetails = {};
                pickupField.hide(); pickupSelect.empty();
                generateButton.prop('disabled', true);
                methodSelect.prop('disabled', true).empty();
                zinepsRestPost('/admin/labels/methods', { carrier: carrierCode, contract_id: contractId, order_id: currentOrderId, include_pickup: true, _wpnonce: '{$ajax_nonce}' }).done(function(response) {
                    if (requestId !== selectionRequest) return;
                    methodSelect.prop('disabled', false).empty().append($('<option>', { value: '', text: '-- Select Method --' }));
                    if (response.success && Object.keys(response.data || {}).length) {
                        methodDetails = response.data;
                        $.each(methodDetails, function(code, method) { methodSelect.append($('<option>', { value: code, text: method.name })); });
                        if (selectedMethod) methodSelect.val(selectedMethod);
                        pendingCheckoutPickup = selectedPoint || '';
                        loadPickupPoints(selectedPoint || '');
                    } else {
                        errorView.text({$method_error}).show();
                    }
                }).fail(function() {
                    if (requestId === selectionRequest) errorView.text({$method_error}).show();
                });
            }

            function loadPickupPoints(selectedPoint) {
                var requestId = ++pickupRequest;
                var method = methodDetails[methodSelect.val()];
                pickupSelect.empty(); errorView.hide();
                pickupField.toggle(!!(method && method.isPickupPoint));
                generateButton.prop('disabled', !method || method.isPickupPoint);
                if (!method || !method.isPickupPoint) return;
                selectedPoint = selectedPoint || pendingCheckoutPickup;
                pendingCheckoutPickup = '';
                pickupSelect.prop('disabled', true);
                zinepsRestPost('/admin/labels/pickup-points', { order_id: currentOrderId, contract_id: carrierSelect.val(), _wpnonce: '{$ajax_nonce}' }).done(function(response) {
                    if (requestId !== pickupRequest) return;
                    pickupSelect.prop('disabled', false).append($('<option>', { value: '', text: {$pickup_label} }));
                    if (response.success && response.data.length) {
                        $.each(response.data, function(_, point) {
                            pickupSelect.append($('<option>', { value: point.id, text: point.name + ' - ' + point.street + ' ' + point.houseNumber + ', ' + point.city + ' (' + point.id + ')' }));
                        });
                        pickupSelect.val(selectedPoint);
                        if (!pickupSelect.val()) pickupSelect.val('');
                        generateButton.prop('disabled', !pickupSelect.val());
                        if (selectedPoint && !pickupSelect.val()) errorView.text({$pickup_unavailable}).show();
                    } else {
                        errorView.text({$pickup_error}).show();
                    }
                }).fail(function() {
                    if (requestId === pickupRequest) errorView.text({$pickup_error}).show();
                });
            }

            methodSelect.on('change', function() {
                if (!methodDetails[methodSelect.val()] || !methodDetails[methodSelect.val()].isPickupPoint) pendingCheckoutPickup = '';
                loadPickupPoints(pickupSelect.val() || '');
            });
            pickupSelect.on('change', function() {
                generateButton.prop('disabled', !pickupSelect.val());
                if (pickupSelect.val()) errorView.hide();
            });

            $('#wpbody-content').on('click', '.zineps-print-button', function(e) {
                e.preventDefault();
                var orderId = $(this).data('order-id') || $(this).attr('href').split('-').pop();
                if (orderId) openModal(orderId); else alert('Zineps Error: Could not determine Order ID.');
            });
            carrierSelect.on('change', function() {
                var contractId = $(this).val();
                var carrierCode = contractId ? currentContractCarrierMap[contractId] : '';
                if (carrierCode) {
                    fetchMethods(contractId, carrierCode);
                } else {
                    ++selectionRequest; ++pickupRequest;
                    methodDetails = {};
                    methodSelect.empty(); pickupSelect.empty(); pickupField.hide();
                    generateButton.prop('disabled', true);
                }
            });
            
            // MODIFIED: Send the state of the \"complete order\" checkbox with the AJAX request.
            $('#zineps-modal-generate-btn').on('click', function() {
                var contractId = carrierSelect.val();
                var carrier = contractId ? currentContractCarrierMap[contractId] : '';
                var method = methodSelect.val();
                var completeOrder = completeOrderCheckbox.is(':checked'); // NEW: Get checkbox state.

                if (!contractId || !carrier || !method) { alert('Please select a contract and a method.'); return; }
                if (methodDetails[method] && methodDetails[method].isPickupPoint && !pickupSelect.val()) { alert({$pickup_required}); return; }
                
                spinner.show(); selectionView.hide();
                zinepsRestPost('/admin/labels/generate', {
                        order_id: currentOrderId,
                        contract_id: contractId,
                        carrier_code: carrier,
                        method_code: method,
                        parcel_shop_id: pickupSelect.val() || '',
                        complete_order: completeOrder,
                        _wpnonce: '{$ajax_nonce}'
                    }).done(function(response) {
                        if (response.success) {
                            iframe.attr('src', 'data:application/pdf;base64,' + response.data.pdf_base64);
                            showView(labelView);
                        }
                        else { alert('Error: ' + response.data.message); showView(selectionView); }
                    }).fail(function() { alert('Failed to generate label.'); showView(selectionView); });
            });

            $('#zineps-modal-regenerate-btn').on('click', function() {
                if (!confirm('Are you sure you want to delete the existing label and regenerate it?')) return;
                spinner.show(); labelView.hide();
                zinepsRestPost('/admin/labels/regenerate', { order_id: currentOrderId, _wpnonce: '{$ajax_nonce}' })
                    .done(function(response) { if (response.success) openModal(currentOrderId); else { alert('Error: ' + response.data.message); closeModal(); } });
            });

            $('#zineps-modal-print-btn').on('click', function() { try { iframe[0].contentWindow.focus(); iframe[0].contentWindow.print(); } catch(e) { alert('Could not open print dialog.'); } });
            $('.zineps-modal-close-btn, .zineps-modal-cancel-btn').on('click', closeModal);
        });
    ";
}

/*
 * -----------------------------------------------------------------------------
 * 7.2. Backend - AJAX Handlers
 * -----------------------------------------------------------------------------
 */

/**
 * AJAX: Gets initial data for the modal (existing label or selection options).
 */
add_action('wp_ajax_zineps_get_modal_initial_data', 'zineps_get_modal_initial_data_callback');
function zineps_get_modal_initial_data($order_id)
{
    $order = wc_get_order($order_id);
    if (!$order || !current_user_can('edit_shop_orders', $order_id)) {
        return ['error' => ['message' => __('Permission denied.', 'zineps-shipping-for-woocommerce')]];
    }

    if (get_option('zineps_working_api') !== '1') {
        $settings_url = esc_url(admin_url('admin.php?page=zineps_settings'));
        $error_message = sprintf(
            wp_kses(__('API connection is not working. Please <a href="%s">check your credentials</a>.', 'zineps-shipping-for-woocommerce'), ['a' => ['href' => []]]),
            $settings_url
        );
        return ['error' => ['message' => $error_message]];
    }

    $label_id = $order->get_meta('_zineps_label_id');
    if ($label_id) {
        try {
            $label_data = zineps_api_get_label_data($label_id);
            $base64_string = strpos($label_data, ',') !== false ? explode(',', $label_data, 2)[1] : $label_data;
            if (empty($base64_string) && strpos($label_data, 'data:application/pdf;base64,') === 0) {
                $base64_string = substr($label_data, strlen('data:application/pdf;base64,'));
            }
            if (empty($base64_string)) {
                throw new Exception(__('API response was empty or invalid.', 'zineps-shipping-for-woocommerce'));
            }
            $base64_string = str_replace('"', '', $base64_string);
            return ['label_id' => $label_id, 'pdf_base64' => $base64_string];
        } catch (Exception $e) {
            $order->delete_meta_data('_zineps_label_id');
            $order->save();
        }
    }

    $shipping_data = zineps_get_label_generation_data($order);
    $default_contract = (string) get_option('zineps_default_carrier', '');
    $default_method = get_option('zineps_default_method', '');
    $contracts = zineps_fetch_contracts();
    $contract_carrier_map = zineps_get_contract_carrier_map($contracts);
    $default_carrier = isset($contract_carrier_map[$default_contract]) ? $contract_carrier_map[$default_contract] : '';
    $manual_contract = (string) $order->get_meta('_zineps_manual_contract');
    $current_contract = $manual_contract !== '' ? $manual_contract : (string) ($shipping_data['carrierContractId'] ?? '');
    if ($current_contract === '' || !isset($contracts[$current_contract])) {
        $current_contract = zineps_find_contract_id_by_carrier($shipping_data['carrierCode'], $contracts);
    }
    if ($current_contract === '' && $default_contract !== '' && isset($contracts[$default_contract])) {
        $current_contract = $default_contract;
    }

    $current_carrier = !empty($shipping_data['carrierCode']) ? $shipping_data['carrierCode'] : $default_carrier;
    $current_method = !empty($shipping_data['productCode']) ? $shipping_data['productCode'] : $default_method;
    $default_complete_order = (get_option('zineps_default_complete_order', 'no') === 'yes');

    return [
        'label_id' => null,
        'contracts' => $contracts,
        'contract_carrier_map' => $contract_carrier_map,
        'current_contract' => $current_contract,
        'current_carrier' => $current_carrier,
        'current_method' => $current_method,
        'current_parcel_shop' => $shipping_data['parcelShopId'],
        'pickup_search_address' => sprintf(__('Pickup search address: %s', 'zineps-shipping-for-woocommerce'), implode(', ', zineps_get_label_pickup_address($order))),
        'default_complete_order' => $default_complete_order,
    ];
}

function zineps_get_modal_initial_data_callback()
{
    check_ajax_referer('zineps-print-label-nonce');
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $result = zineps_get_modal_initial_data($order_id);
    if (isset($result['error'])) {
        wp_send_json_error($result['error']);
    }
    wp_send_json_success($result);
}

/**
 * AJAX: Get available shipping methods for a selected carrier.
 */
function zineps_get_label_methods($carrier, $country, $contract_id)
{
    $methods = [];
    $data = zineps_get_shipping_data_from_api($carrier, $country, null, $contract_id);
    if (!is_array($data)) {
        return [];
    }
    foreach ($data as $carrier_data) {
        if (!is_object($carrier_data) || ($carrier_data->code ?? '') !== $carrier) {
            continue;
        }
        foreach ($carrier_data->shippingMethods ?? [] as $method) {
            $methods[$method->code] = ['name' => $method->productName, 'isPickupPoint' => !empty($method->isPickupPoint)];
        }
    }
    return $methods;
}

function zineps_get_label_pickup_address($order)
{
    return [
        'country' => $order->get_shipping_country() ?: $order->get_billing_country(),
        'city' => $order->get_shipping_city() ?: $order->get_billing_city(),
        'postcode' => $order->get_shipping_postcode() ?: $order->get_billing_postcode(),
    ];
}

function zineps_get_label_pickup_points($order, $carrier)
{
    $points = zineps_get_api_pickuppoint($carrier, zineps_get_label_pickup_address($order));
    return is_array($points) ? array_values(array_filter($points, static function ($point) use ($carrier) {
        return is_array($point) && !empty($point['id']) && ($point['carrierCode'] ?? '') === $carrier;
    })) : [];
}

function zineps_get_label_pickup_points_data()
{
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $order = wc_get_order($order_id);
    $contract_id = isset($_POST['contract_id']) ? absint($_POST['contract_id']) : 0;
    $contracts = zineps_fetch_contracts();
    if (!$order || !current_user_can('edit_shop_orders', $order_id) || !isset($contracts[$contract_id])) {
        return ['error' => ['message' => __('Permission denied.', 'zineps-shipping-for-woocommerce')]];
    }
    return zineps_get_label_pickup_points($order, $contracts[$contract_id]['carrierCode']);
}

add_action('wp_ajax_zineps_get_methods_for_carrier', 'zineps_get_methods_for_carrier_callback');
function zineps_get_methods_for_carrier_data()
{
    if (!current_user_can('edit_shop_orders')) {
        return [];
    }
    $carrier = isset($_POST['carrier']) ? sanitize_text_field(wp_unslash($_POST['carrier'])) : '';
    $contract_id = isset($_POST['contract_id']) ? absint($_POST['contract_id']) : 0;
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $country_to = null;
    if ($order_id) {
        $order_for_methods = wc_get_order($order_id);
        if ($order_for_methods && current_user_can('edit_shop_orders', $order_id)) {
            $country_to = $order_for_methods->get_shipping_country() ?: $order_for_methods->get_billing_country() ?: null;
        }
    }
    $methods = zineps_get_label_methods($carrier, $country_to, $contract_id);
    return !empty($_POST['include_pickup']) ? $methods : array_map(static function ($method) { return $method['name']; }, $methods);
}

function zineps_get_methods_for_carrier_callback()
{
    check_ajax_referer('zineps-print-label-nonce');
    if (!current_user_can('edit_shop_orders')) {
        wp_send_json_error();
    }
    wp_send_json_success(zineps_get_methods_for_carrier_data());
}

/**
 * AJAX: Get methods by selected contract/carrier and destination country for WC shipping-zone modal.
 */
add_action('wp_ajax_zineps_get_methods_for_contract_country', 'zineps_get_methods_for_contract_country_callback');
function zineps_get_methods_for_contract_country_data()
{
    if (!current_user_can('manage_woocommerce') && !current_user_can('manage_options')) {
        return ['error' => ['message' => __('Permission denied.', 'zineps-shipping-for-woocommerce')]];
    }

    $selection = isset($_POST['contract_or_carrier']) ? sanitize_text_field(wp_unslash($_POST['contract_or_carrier'])) : '';
    $contract_id = isset($_POST['contract_id']) ? absint($_POST['contract_id']) : 0;
    $carrier_code = isset($_POST['carrier_code']) ? sanitize_text_field(wp_unslash($_POST['carrier_code'])) : '';
    $country_from = isset($_POST['country_from']) ? zineps_sanitize_country_code_option(wp_unslash($_POST['country_from'])) : zineps_get_default_country_from();
    $zone_id = isset($_POST['zone_id']) ? absint($_POST['zone_id']) : 0;
    $source = 'default';
    $country_to = null;
    if ($country_to === null && isset($_POST['zone_locations'])) {
        $zone_locations = wp_unslash($_POST['zone_locations']);
        if (!is_array($zone_locations)) {
            $zone_locations = [$zone_locations];
        }
        $from_zone_payload = zineps_get_country_from_locations($zone_locations);
        if (!empty($from_zone_payload)) {
            $country_to = $from_zone_payload;
            $source = 'zone_locations_payload';
        }
    }
    if ($country_to === null && $zone_id > 0) {
        $zone_country = zineps_get_zone_destination_country($zone_id);
        if (!empty($zone_country)) {
            $country_to = $zone_country;
            $source = 'saved_zone';
        }
    }
    if ($country_to === null && isset($_POST['country_to'])) {
        $country_to = zineps_parse_country_code(wp_unslash($_POST['country_to']));
        if ($country_to !== null) {
            $source = 'client_country_to';
        }
    }
    if ($country_to === null && !empty($_SERVER['HTTP_REFERER'])) {
        $ref_zone_id = zineps_extract_zone_id_from_url(wp_unslash($_SERVER['HTTP_REFERER']));
        if ($ref_zone_id > 0) {
            $country_to = zineps_get_zone_destination_country($ref_zone_id);
            if ($country_to !== null) {
                $source = 'referer_zone';
            }
        }
    }
    if ($country_to === null && isset($_POST['zone_regions_text'])) {
        $country_to = zineps_get_country_from_free_text(wp_unslash($_POST['zone_regions_text']));
        if ($country_to !== null) {
            $source = 'zone_regions_text';
        }
    }
    if ($country_to === null) {
        $country_to = zineps_get_default_country_to();
        $source = 'default_country_setting';
    }

    if ($carrier_code === '') {
        $carrier_code = zineps_resolve_carrier_code($selection);
    }
    if ($contract_id <= 0 && ctype_digit($selection)) {
        $contract_id = absint($selection);
    }
    if ($carrier_code === '') {
        return [];
    }

    $methods = zineps_fetch_methods($country_to, $country_from, $contract_id);
    $carrier_methods = $methods[$carrier_code] ?? [];

    // Country-aware filtering can legitimately return nothing (zone country could not be
    // resolved, or the contract has no product for it), leaving the admin method dropdown
    // empty. Fall back to the unfiltered method list so it is never blank.
    if (empty($carrier_methods)) {
        $fallback = zineps_fetch_methods(null, $country_from, $contract_id);
        $carrier_methods = $fallback[$carrier_code] ?? [];
    }

    return [
        'methods' => $carrier_methods,
        'country_to' => $country_to,
        'source' => $source,
    ];
}

function zineps_get_methods_for_contract_country_callback()
{
    check_ajax_referer('zineps-admin-methods-nonce');
    $result = zineps_get_methods_for_contract_country_data();
    if (isset($result['error'])) {
        wp_send_json_error($result['error']);
    }
    wp_send_json_success($result);
}

/**
 * Resolve first country code from zone location payload items.
 *
 * @param array $locations
 * @return string|null
 */
function zineps_get_country_from_locations($locations)
{
    if (!is_array($locations)) {
        return null;
    }
    foreach ($locations as $location) {
        $raw = (string) $location;
        $code = zineps_parse_country_code($raw);
        if ($code === null) {
            $code = zineps_get_country_from_free_text($raw);
        }
        if ($code !== null) {
            return $code;
        }
    }
    return null;
}

/**
 * Resolve country code from free text (e.g. "Belgium × Start typing...").
 *
 * @param string $text
 * @return string|null
 */
function zineps_get_country_from_free_text($text)
{
    $raw = sanitize_text_field((string) $text);
    if ($raw === '') {
        return null;
    }
    $direct = zineps_parse_country_code($raw);
    if ($direct !== null) {
        return $direct;
    }
    if (!function_exists('WC') || !WC()->countries) {
        return null;
    }
    $normalized_text = strtolower(preg_replace('/[^a-z]/', '', remove_accents($raw)));
    foreach ((array) WC()->countries->get_countries() as $code => $name) {
        $normalized_name = strtolower(preg_replace('/[^a-z]/', '', remove_accents((string) $name)));
        if ($normalized_name !== '' && strpos($normalized_text, $normalized_name) !== false) {
            return strtoupper((string) $code);
        }
    }
    return null;
}

/**
 * Parses country code from WC zone location values like BE, COUNTRY:BE, BE:*.
 *
 * @param string $raw Raw location string.
 * @return string|null
 */
function zineps_parse_country_code($raw)
{
    $value = strtoupper(sanitize_text_field((string) $raw));
    if (preg_match('/^([A-Z]{2})$/', $value, $m)) {
        return $m[1];
    }
    if (preg_match('/^COUNTRY:([A-Z]{2})$/', $value, $m)) {
        return $m[1];
    }
    if (preg_match('/^([A-Z]{2}):.+$/', $value, $m)) {
        return $m[1];
    }
    if (preg_match('/^COUNTRY:([A-Z]{2}):.+$/', $value, $m)) {
        return $m[1];
    }
    // Resolve plain country names (e.g. "Belgium") to ISO.
    if (function_exists('WC') && WC()->countries) {
        $normalized_input = strtolower(preg_replace('/[^a-z]/', '', remove_accents($value)));
        if ($normalized_input !== '') {
            foreach ((array) WC()->countries->get_countries() as $code => $name) {
                $normalized_name = strtolower(preg_replace('/[^a-z]/', '', remove_accents((string) $name)));
                if ($normalized_name === $normalized_input) {
                    return strtoupper((string) $code);
                }
            }
        }
    }
    return null;
}

/**
 * Returns first country code configured on a WooCommerce shipping zone.
 *
 * @param int $zone_id
 * @return string|null
 */
function zineps_get_zone_destination_country($zone_id)
{
    if (!class_exists('WC_Shipping_Zone')) {
        return null;
    }
    $zone = new WC_Shipping_Zone($zone_id);
    if (!$zone) {
        return null;
    }
    $locations = $zone->get_zone_locations();
    if (!is_array($locations)) {
        return null;
    }
    foreach ($locations as $location) {
        if (is_object($location) && isset($location->type, $location->code) && $location->type === 'country') {
            return zineps_parse_country_code((string) $location->code);
        }
        if (is_array($location) && isset($location['type'], $location['code']) && $location['type'] === 'country') {
            return zineps_parse_country_code((string) $location['code']);
        }
    }
    return null;
}

/**
 * AJAX: Refetch carriers and methods on Default Label Settings when countries change (no save required).
 */
add_action('wp_ajax_zineps_refresh_default_shipping_options', 'zineps_refresh_default_shipping_options_callback');
function zineps_refresh_default_shipping_options_data()
{
    if (!current_user_can('manage_options')) {
        return ['error' => ['message' => __('Permission denied.', 'zineps-shipping-for-woocommerce')]];
    }
    if (get_option('zineps_working_api') !== '1') {
        return ['error' => ['message' => __('Zineps API is not connected. Check API settings and save.', 'zineps-shipping-for-woocommerce')]];
    }

    $from = isset($_POST['country_from']) ? zineps_sanitize_country_code_option(wp_unslash($_POST['country_from'])) : 'NL';
    $to = isset($_POST['country_to']) ? zineps_sanitize_country_code_option(wp_unslash($_POST['country_to'])) : 'NL';

    $contracts = zineps_fetch_contracts();

    return [
        'contracts' => $contracts,
        'contract_carrier_map' => zineps_get_contract_carrier_map($contracts),
        'methods' => zineps_fetch_methods($to, $from),
    ];
}

function zineps_refresh_default_shipping_options_callback()
{
    check_ajax_referer('zineps-settings-shipping-nonce');
    $result = zineps_refresh_default_shipping_options_data();
    if (isset($result['error'])) {
        wp_send_json_error($result['error']);
    }
    wp_send_json_success($result);
}

/**
 * AJAX: Generate a new label based on selections from the modal.
 */
add_action('wp_ajax_zineps_generate_label_from_modal', 'zineps_generate_label_from_modal_callback');
function zineps_generate_label_from_modal_data()
{
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $order = wc_get_order($order_id);
    if (!$order || !current_user_can('edit_shop_orders', $order_id)) {
        return ['error' => ['message' => 'Permission denied.']];
    }

    $carrier_code = isset($_POST['carrier_code']) ? sanitize_text_field(wp_unslash($_POST['carrier_code'])) : '';
    $contract_id = isset($_POST['contract_id']) ? absint($_POST['contract_id']) : 0;
    $method_code = isset($_POST['method_code']) ? sanitize_text_field(wp_unslash($_POST['method_code'])) : '';
    $complete_order = isset($_POST['complete_order'])
        && filter_var(wp_unslash($_POST['complete_order']), FILTER_VALIDATE_BOOLEAN);

    $contracts = zineps_fetch_contracts();
    if (!isset($contracts[$contract_id]) || $contracts[$contract_id]['carrierCode'] !== $carrier_code) {
        return ['error' => ['message' => __('Permission denied.', 'zineps-shipping-for-woocommerce')]];
    }
    $country = $order->get_shipping_country() ?: $order->get_billing_country();
    $methods = zineps_get_label_methods($carrier_code, $country, $contract_id);
    if (!isset($methods[$method_code])) {
        return ['error' => ['message' => __('Please select a contract and a method.', 'zineps-shipping-for-woocommerce')]];
    }
    $pickup = '';
    if ($methods[$method_code]['isPickupPoint']) {
        $shipping_data = zineps_get_label_generation_data($order);
        $pickup = isset($_POST['parcel_shop_id']) ? sanitize_text_field(wp_unslash($_POST['parcel_shop_id']))
            : ($shipping_data['carrierCode'] === $carrier_code ? $shipping_data['parcelShopId'] : '');
        if (!$pickup || !in_array($pickup, array_column(zineps_get_label_pickup_points($order, $carrier_code), 'id'), true)) {
            return ['error' => ['message' => __('Please select a pickup point for your chosen shipping method.', 'zineps-shipping-for-woocommerce')]];
        }
    }

    $order->update_meta_data('_zineps_pickup', $pickup);
    $order->update_meta_data('_zineps_manual_carrier', $carrier_code);
    $order->update_meta_data('_zineps_manual_method', $method_code);
    $order->update_meta_data('_zineps_manual_contract', $contract_id > 0 ? (string) $contract_id : '');
    $order->delete_meta_data('_zineps_label_id');
    $order->save();

    try {
        $label_id = zineps_api_create_label($order);
        $order->update_meta_data('_zineps_label_id', $label_id);
        $order->add_order_note("Zineps label manually generated. Contract ID: $contract_id, Carrier: $carrier_code, Method: $method_code, Label ID: $label_id");

        if ($complete_order) {
            $order->update_status('completed', __('Order status set to complete upon Zineps label generation.', 'zineps-shipping-for-woocommerce'));
        }

        $order->save();

        $label_data = zineps_api_get_label_data($label_id);
        $base64_string = strpos($label_data, ',') !== false ? explode(',', $label_data, 2)[1] : $label_data;

        return ['pdf_base64' => $base64_string];
    } catch (Exception $e) {
        return ['error' => ['message' => 'API Error: ' . $e->getMessage()]];
    }
}

function zineps_generate_label_from_modal_callback()
{
    check_ajax_referer('zineps-print-label-nonce');
    $result = zineps_generate_label_from_modal_data();
    if (isset($result['error'])) {
        wp_send_json_error($result['error']);
    }
    wp_send_json_success($result);
}

/**
 * AJAX: Resets label data on an order to allow for regeneration.
 */
add_action('wp_ajax_zineps_regenerate_label_reset', 'zineps_regenerate_label_reset_callback');
function zineps_regenerate_label_reset_data($order_id)
{
    $order = wc_get_order($order_id);
    if (!$order || !current_user_can('edit_shop_orders', $order_id)) {
        return ['error' => ['message' => 'Permission denied.']];
    }

    $order->delete_meta_data('_zineps_label_id');
    $order->delete_meta_data('_zineps_manual_carrier');
    $order->delete_meta_data('_zineps_manual_method');
    $order->delete_meta_data('_zineps_manual_contract');
    $order->delete_meta_data('_zineps_pickup');
    $order->add_order_note('Zineps label regeneration initiated. Manual settings have been reset.');
    $order->save();

    return [];
}

function zineps_regenerate_label_reset_callback()
{
    check_ajax_referer('zineps-print-label-nonce');
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $result = zineps_regenerate_label_reset_data($order_id);
    if (isset($result['error'])) {
        wp_send_json_error($result['error']);
    }
    wp_send_json_success();
}


/*
 * -----------------------------------------------------------------------------
 * 7.3. Core Logic & API Communication for Labels
 * -----------------------------------------------------------------------------
 */

/**
 * Calls the Zineps API to create a new shipping label.
 *
 * @throws Exception If API connection is down, credentials are missing, or API returns an error.
 */
function zineps_api_create_label($order)
{
    if (get_option('zineps_working_api') !== '1') {
        throw new Exception(__('API connection is not working. Please check your credentials.', 'zineps-shipping-for-woocommerce'));
    }
    $creds = zineps_get_api_credentials();
    if (empty($creds['client_id']) || empty($creds['client_secret']) || empty($creds['shop_name'])) {
        throw new Exception(__('Zineps API credentials are not configured.', 'zineps-shipping-for-woocommerce'));
    }

    $shipping_data = zineps_get_label_generation_data($order);
    $address_components = zineps_get_order_address_components($order);

    $payload = [
        'firstname' => $order->get_shipping_first_name() ?: $order->get_billing_first_name(),
        'lastname' => $order->get_shipping_last_name() ?: $order->get_billing_last_name(),
        'streetname' => $address_components['street'],
        'houseNumber' => $address_components['number'],
        'houseNumberAddition' => $address_components['suffix'],
        'zipcode' => $order->get_shipping_postcode() ?: $order->get_billing_postcode(),
        'city' => $order->get_shipping_city() ?: $order->get_billing_city(),
        'countryCode' => $order->get_shipping_country() ?: $order->get_billing_country(),
        'email' => $order->get_billing_email(),
        'telephone' => $order->get_billing_phone(),
        'companyName' => $order->get_shipping_company(),
        'senderId' => null,
        'parcelShopId' => $shipping_data['parcelShopId'],
        'carrierCode' => $shipping_data['carrierCode'],
        'productCode' => $shipping_data['productCode'],
        'reference' => $order->get_order_number(),
        'addReturnLabel' => false,
        'isReturnLabel' => false,
        'quantity'=> 1,
        //'customsInfo'=>array(),
        //'order'=>array(),
        'carrierContractId'=> $shipping_data['carrierContractId']
    ];
    //echo '<pre>';
   // echo json_encode($payload);
   // echo '</pre>';
//die();
    $api_url = ZINEPS_API_BASE . 'CreateLabel';
    $auth = base64_encode(trim($creds['client_id']) . ':' . trim($creds['client_secret']));
    $response = wp_remote_post($api_url, [
        'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json', 'Authorization' => 'Basic ' . $auth, 'Shopname' => trim($creds['shop_name'])],
        'body' => json_encode($payload),
        'timeout' => 45,
    ]);
    if (is_wp_error($response)) {
        throw new Exception('Request failed: ' . esc_html($response->get_error_message()));
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) >= 300) {
        throw new Exception("API returned status " . esc_html(wp_remote_retrieve_response_code($response)) . ". " . esc_html(implode('; ', $data['error_messages'] ?? [$data['message'] ?? 'Unknown API error.'])));
    }
    if (empty($data['labelId'])) {
        throw new Exception('Could not find labelId in the API response.');
    }
    return sanitize_text_field($data['labelId']);
}

/**
 * Calls the Zineps API to download the data for an existing label.
 *
 * @throws Exception If the API request fails or returns an error.
 * @return string The raw response body (a base64 encoded PDF Data URL).
 */
function zineps_api_get_label_data($label_id)
{
    $creds = zineps_get_api_credentials();
    $auth = base64_encode(trim($creds['client_id']) . ':' . trim($creds['client_secret']));
    $api_url = ZINEPS_API_BASE . 'DownloadLabel/' . urlencode($label_id);
    $response = wp_remote_post($api_url, [
        'headers' => ['Authorization' => 'Basic ' . $auth, 'Shopname' => trim($creds['shop_name'])],
        'timeout' => 45,
    ]);
    //echo '<pre>';
    //print_r( $response);
    //echo '</pre>';
    //echo '
    //dssadsadsa';
    //die();
    if (is_wp_error($response)) {
        throw new Exception('Download request failed: ' . esc_attr($response->get_error_message()));
    }
    if (wp_remote_retrieve_response_code($response) !== 200) {
        throw new Exception("API returned status " . esc_attr(wp_remote_retrieve_response_code($response)) . " during download.");
    }
    return $base64_string = str_replace('"','',wp_remote_retrieve_body($response));
}


/*
================================================================================
SECTION VIII: CORE API & DATA HELPER FUNCTIONS
--------------------------------------------------------------------------------
This section contains general-purpose helper functions for API communication
and data manipulation that are used by various other parts of the plugin.
================================================================================
*/

/**
 * Retrieves the stored API credentials from the database.
 */
function zineps_get_api_credentials()
{
    return [
        'client_id' => get_option('zineps_client_id', ''),
        'client_secret' => get_option('zineps_client_secret', ''),
        'shop_name' => get_option('zineps_shop_name', ''),
    ];
}

/**
 * Origin country for Zineps GetAllShippingMethods (settings: Country from, default NL).
 */
function zineps_get_default_country_from()
{
    $c = get_option('zineps_default_country_from', 'NL');
    $c = strtoupper((string) $c);
    return strlen($c) === 2 ? $c : 'NL';
}

/**
 * Default destination when no order-specific country is passed (settings: Country to, default NL).
 */
function zineps_get_default_country_to()
{
    $c = get_option('zineps_default_country_to', 'NL');
    $c = strtoupper((string) $c);
    return strlen($c) === 2 ? $c : 'NL';
}

/**
 * Returns current shipping-zone country from admin context (?zone_id=) when available.
 *
 * @return string|null
 */
function zineps_get_current_admin_zone_country()
{
    $zone_id = isset($_REQUEST['zone_id']) ? absint($_REQUEST['zone_id']) : 0;
    if ($zone_id <= 0 && !empty($_SERVER['HTTP_REFERER'])) {
        $zone_id = zineps_extract_zone_id_from_url(wp_unslash($_SERVER['HTTP_REFERER']));
    }
    if ($zone_id <= 0) {
        return null;
    }
    return zineps_get_zone_destination_country($zone_id);
}

/**
 * Extract zone_id query arg from an URL string.
 *
 * @param string $url
 * @return int
 */
function zineps_extract_zone_id_from_url($url)
{
    $parts = wp_parse_url((string) $url);
    if (!is_array($parts) || empty($parts['query'])) {
        return 0;
    }
    parse_str($parts['query'], $query_args);
    return isset($query_args['zone_id']) ? absint($query_args['zone_id']) : 0;
}

/**
 * Performs a lightweight API call to test if the credentials are valid.
 *
 * @return bool True on success (200 OK), false on failure.
 */
function zineps_test_api_connection($creds = [])
{
    if (empty($creds)) {
        $creds = zineps_get_api_credentials();
    }
    if (empty($creds['client_id']) || empty($creds['client_secret']) || empty($creds['shop_name'])) {
        return false;
    }

    $api_url = add_query_arg([
        'countryfrom' => zineps_get_default_country_from(),
        'countryto' => zineps_get_default_country_to(),
    ], ZINEPS_API_BASE . 'GetAllShippingMethods');
    $auth = base64_encode(trim($creds['client_id']) . ':' . trim($creds['client_secret']));
    $response = wp_remote_get($api_url, array(
        'timeout' => 15,
        'headers' => array('Accept' => 'application/json', 'Authorization' => 'Basic ' . $auth, 'Shopname' => trim($creds['shop_name'])),
    ));
    return (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200);
}

/**
 * Fetches all available carriers and their shipping methods from the API.
 * Includes a guard clause to prevent API calls if credentials are not verified.
 *
 * @param string $carrier Optional carrier filter for the API.
 * @param string|null $country_to Destination ISO code (e.g. BE). If empty/null, uses Country to from settings.
 * @param string|null $country_from_override Origin ISO code; if empty/null, uses Country from settings.
 */
function zineps_get_shipping_data_from_api($carrier = '', $country_to = null, $country_from_override = null, $carrier_contract_id = null)
{
    if (get_option('zineps_working_api') !== '1') {
        return [];
    }
    $creds = zineps_get_api_credentials();
    if (empty($creds['client_id']) || empty($creds['client_secret']) || empty($creds['shop_name'])) {
        return [];
    }

    $client_id = trim($creds['client_id']);
    $client_secret = trim($creds['client_secret']);
    $shop_name = trim($creds['shop_name']);
    $countryfrom = ($country_from_override !== null && $country_from_override !== '')
        ? strtoupper((string) $country_from_override)
        : zineps_get_default_country_from();
    $destination = ($country_to !== null && $country_to !== '') ? strtoupper((string) $country_to) : zineps_get_default_country_to();

    $query_args = [
        'countryfrom' => $countryfrom,
        'carrier' => $carrier,
        'countryto' => $destination,
    ];
    if (!empty($carrier_contract_id)) {
        $query_args['carriercontractid'] = absint($carrier_contract_id);
    }
    $api_url = add_query_arg($query_args, ZINEPS_API_BASE . 'GetAllShippingMethods');

    $auth = base64_encode("$client_id:$client_secret");
    $response = wp_remote_get($api_url, array(
        'timeout' => 30,
        'headers' => array('Accept' => 'application/json', 'Authorization' => 'Basic ' . $auth, 'Shopname' => $shop_name),
    ));

    return json_decode(wp_remote_retrieve_body($response));
}

/**
 * Fetches available pickup points from the API based on carrier and customer address.
 * Includes a guard clause and session caching.
 *
 * @param string $carrier Carrier code as configured in Zineps (e.g. PostNL).
 * @param array|null $address Optional address override with country, city, postcode keys.
 */
function zineps_get_api_pickuppoint($carrier, $address = null)
{
    if (get_option('zineps_working_api') !== '1') {
        return [];
    }
    $creds = zineps_get_api_credentials();
    if (empty($creds['client_id']) || empty($creds['client_secret']) || empty($creds['shop_name'])) {
        return [];
    }

    if (!is_array($address)) {
        $address = zineps_get_pickup_address_for_api();
    }

    $countryto = strtoupper(preg_replace('/\s+/', '', (string) ($address['country'] ?? 'NL')));
    $postcodeto = strtoupper(preg_replace('/\s+/', '', (string) ($address['postcode'] ?? '')));
    $cityto = zineps_resolve_city_for_pickup_address($address);
    $carrier = sanitize_text_field((string) $carrier);
    if ($carrier === '' || $postcodeto === '' || $cityto === '') {
        return [];
    }

    $api_url = ZINEPS_API_BASE . 'GetParcelShopsByCarrierAndPostCode/'
        . rawurlencode($countryto) . '/'
        . rawurlencode($cityto) . '/'
        . rawurlencode($postcodeto) . '/'
        . rawurlencode($carrier);

    // Session Caching
    global $zineps_cachedata;
    if (empty($zineps_cachedata)) {
        $zineps_cachedata = (function_exists('WC') && WC()->session)
            ? WC()->session->get('zineps_cache_api', [])
            : [];
    }
    if (isset($zineps_cachedata[$api_url]))
        return $zineps_cachedata[$api_url];

    $auth = base64_encode(trim($creds['client_id']) . ':' . trim($creds['client_secret']));
    $response = wp_remote_get($api_url, array(
        'timeout' => 30,
        'headers' => array('Accept' => 'application/json', 'Authorization' => 'Basic ' . $auth, 'Shopname' => trim($creds['shop_name'])),
    ));

    $pickups = json_decode(wp_remote_retrieve_body($response), true);
    if (is_array($pickups)) {
        $zineps_cachedata[$api_url] = $pickups;
        if (WC()->session)
            WC()->session->set('zineps_cache_api', $zineps_cachedata);
    }
    return $pickups;
}

/**
 * Extracts and formats a simple list of carriers [code => name] from the full API data.
 */
function zineps_fetch_carriers($country_to = null, $country_from = null)
{
    $carriers = [];
    $data = zineps_get_shipping_data_from_api('', $country_to, $country_from);
    if (is_array($data)) {
        foreach ($data as $value) {
            $carriers[$value->code] = $value->name;
        }
    }
    return $carriers;
}

/**
 * Builds select options for contracts [id => label].
 *
 * @return array<string, string>
 */
function zineps_fetch_contract_options()
{
    $options = [];
    $contracts = zineps_fetch_contracts();
    foreach ($contracts as $id => $contract) {
        $options[(string) $id] = isset($contract['label']) ? $contract['label'] : (string) $id;
    }
    return $options;
}

/**
 * Builds a transient cache key for contract API responses.
 *
 * @return string
 */
function zineps_get_contracts_transient_key()
{
    $creds = zineps_get_api_credentials();
    $mode = (string) get_option('zineps_api_mode', 'sandbox');

    return 'zineps_contracts_v1_' . md5(
        $mode . '|' . ($creds['shop_name'] ?? '') . '|' . ($creds['client_id'] ?? '')
    );
}

/**
 * Fetches all contracts from the Zineps API.
 *
 * @return array<string, array{carrierCode:string,label:string,id:int}>
 */
function zineps_fetch_contracts()
{
    static $request_cache = null;
    if ($request_cache !== null) {
        return $request_cache;
    }

    if (get_option('zineps_working_api') !== '1') {
        $request_cache = [];
        return $request_cache;
    }

    $transient_key = zineps_get_contracts_transient_key();
    $cached = get_transient($transient_key);
    if (is_array($cached)) {
        $request_cache = $cached;
        return $request_cache;
    }

    $creds = zineps_get_api_credentials();
    if (empty($creds['client_id']) || empty($creds['client_secret']) || empty($creds['shop_name'])) {
        $request_cache = [];
        return $request_cache;
    }

    $auth = base64_encode(trim($creds['client_id']) . ':' . trim($creds['client_secret']));
    $response = wp_remote_get(ZINEPS_API_BASE . 'GetAllContracts', [
        'timeout' => 30,
        'headers' => ['Accept' => 'application/json', 'Authorization' => 'Basic ' . $auth, 'Shopname' => trim($creds['shop_name'])],
    ]);
    if (is_wp_error($response)) {
        $request_cache = [];
        return $request_cache;
    }

    $rows = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($rows)) {
        $request_cache = [];
        return $request_cache;
    }

    $is_sandbox_mode = (get_option('zineps_api_mode', 'sandbox') === 'sandbox');
    $contracts = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = isset($row['id']) ? (int) $row['id'] : 0;
        $carrier_code = isset($row['carrierCode']) ? sanitize_text_field((string) $row['carrierCode']) : '';
        if ($id <= 0 || $carrier_code === '') {
            continue;
        }
        if (array_key_exists('isSandbox', $row)) {
            $row_is_sandbox = filter_var($row['isSandbox'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($row_is_sandbox !== null && $row_is_sandbox !== $is_sandbox_mode) {
                continue;
            }
        }
        $carrier_name = isset($row['carrierName']) ? sanitize_text_field((string) $row['carrierName']) : $carrier_code;
        $title = isset($row['title']) ? sanitize_text_field((string) $row['title']) : '';
        $label = $title !== '' ? $title . ' (' . $carrier_name . ')' : $carrier_name . ' #' . $id;
        $contracts[(string) $id] = [
            'id' => $id,
            'carrierCode' => $carrier_code,
            'label' => $label,
        ];
    }
    set_transient($transient_key, $contracts, 30 * MINUTE_IN_SECONDS);
    $request_cache = $contracts;
    return $request_cache;
}

/**
 * Converts contracts array to contractId => carrierCode map.
 *
 * @param array<string, array{carrierCode:string}> $contracts
 * @return array<string, string>
 */
function zineps_get_contract_carrier_map($contracts)
{
    $map = [];
    foreach ($contracts as $id => $row) {
        if (isset($row['carrierCode']) && $row['carrierCode'] !== '') {
            $map[(string) $id] = (string) $row['carrierCode'];
        }
    }
    return $map;
}

/**
 * Find first contract id matching a carrier code.
 *
 * @param string|null $carrier_code
 * @param array<string, array{carrierCode:string}> $contracts
 * @return string
 */
function zineps_find_contract_id_by_carrier($carrier_code, $contracts)
{
    $needle = strtoupper((string) $carrier_code);
    if ($needle === '') {
        return '';
    }
    foreach ($contracts as $id => $row) {
        if (isset($row['carrierCode']) && strtoupper((string) $row['carrierCode']) === $needle) {
            return (string) $id;
        }
    }
    return '';
}

/**
 * Resolves carrier code from raw instance settings (contract id / method code).
 *
 * @param string $contract_selection Contract id or legacy carrier code.
 * @param string $method_code Zineps product/method code.
 * @return string Carrier code (e.g. PostNL) or empty string.
 */
function zineps_resolve_carrier_code_for_instance_settings($contract_selection, $method_code = '')
{
    $contract_selection = sanitize_text_field((string) $contract_selection);
    $method_code = sanitize_text_field((string) $method_code);

    if ($contract_selection !== '' && !ctype_digit($contract_selection)) {
        return $contract_selection;
    }

    if ($contract_selection !== '') {
        $carrier = zineps_resolve_carrier_code($contract_selection);
        if ($carrier !== '') {
            return $carrier;
        }
    }

    if ($method_code !== '') {
        return zineps_get_carrier_code_for_method(
            $method_code,
            ctype_digit($contract_selection) ? $contract_selection : ''
        );
    }

    return '';
}

/**
 * Resolves a carrier code from a selected contract id or falls back to provided carrier code.
 *
 * @param string $selection Contract id or carrier code.
 * @return string Carrier code.
 */
function zineps_resolve_carrier_code($selection)
{
    $selection = sanitize_text_field((string) $selection);
    if ($selection === '') {
        return '';
    }

    $contracts = zineps_fetch_contracts();
    if (isset($contracts[$selection]) && !empty($contracts[$selection]['carrierCode'])) {
        return (string) $contracts[$selection]['carrierCode'];
    }

    // Legacy installs may store the carrier code directly (e.g. PostNL).
    if (!ctype_digit($selection)) {
        return $selection;
    }

    return '';
}

/**
 * Finds the carrier code for a Zineps product/method code via GetAllShippingMethods.
 *
 * @param string $method_code Zineps shipping method product code.
 * @param string $contract_id Optional contract id filter for the API.
 * @return string Uppercase carrier code or empty string.
 */
function zineps_get_carrier_code_for_method($method_code, $contract_id = '')
{
    $method_code = sanitize_text_field((string) $method_code);
    if ($method_code === '') {
        return '';
    }

    $country_to = '';
    if (function_exists('WC') && WC()->customer) {
        $country_to = (string) WC()->customer->get_shipping_country();
    }
    if ($country_to === '' && function_exists('WC') && WC()->session) {
        $country_to = (string) WC()->session->get('customer_shipping_country');
    }

    $contract_filter = ctype_digit((string) $contract_id) ? (string) $contract_id : null;
    $methods = zineps_fetch_methods($country_to !== '' ? $country_to : null, null, $contract_filter);
    foreach ($methods as $carrier_code => $carrier_methods) {
        if (is_array($carrier_methods) && isset($carrier_methods[$method_code])) {
            return (string) $carrier_code;
        }
    }

    return '';
}

/**
 * Resolves the API carrier code (e.g. POSTNL) configured on a shipping method instance.
 *
 * @param WC_Shipping_Method|object $instance Zineps shipping method instance.
 * @return string Uppercase carrier code or empty string.
 */
function zineps_get_carrier_code_for_instance($instance)
{
    if (!$instance || !is_object($instance) || !method_exists($instance, 'get_option')) {
        return '';
    }

    // Older installs store the carrier code directly in zineps_carrier; trust it over the cache (v21 behaviour).
    $selection = trim((string) $instance->get_option('zineps_carrier'));
    if ($selection !== '' && !ctype_digit($selection)) {
        return $selection;
    }

    $stored = trim((string) $instance->get_option('zineps_carrier_code'));
    $carrier = zineps_resolve_carrier_code_for_instance_settings(
        $selection,
        (string) $instance->get_option('zineps_method')
    );

    if ($carrier === '') {
        return $selection === '' ? $stored : '';
    }

    if ($carrier !== $stored && !empty($instance->instance_id) && method_exists($instance, 'get_instance_option_key')) {
        $settings = get_option($instance->get_instance_option_key(), []);
        if (is_array($settings)) {
            $settings['zineps_carrier_code'] = $carrier;
            update_option($instance->get_instance_option_key(), $settings);
        }
    }

    return $carrier;
}

/**
 * Extracts and formats a nested list of methods [carrier_code => [method_code => name]] from the API.
 */
function zineps_fetch_methods($country_to = null, $country_from = null, $carrier_contract_id = null)
{
    $methods = [];
    $data = zineps_get_shipping_data_from_api('', $country_to, $country_from, $carrier_contract_id);
    if (is_array($data)) {
        foreach ($data as $carrier_data) {
            if (isset($carrier_data->shippingMethods) && is_array($carrier_data->shippingMethods)) {
                foreach ($carrier_data->shippingMethods as $method_data) {
                    $methods[$carrier_data->code][$method_data->code] = $method_data->productName;
                }
            }
        }
    }
    return $methods;
}

/**
 * Gets the correct carrier/method data for label generation, prioritizing a manual
 * selection saved on the order over the original data from checkout.
 */
function zineps_get_label_generation_data($order)
{
    $shipping_data = zineps_get_order_shipping_meta($order);
    $manual_carrier = $order->get_meta('_zineps_manual_carrier');
    $manual_method = $order->get_meta('_zineps_manual_method');
    $manual_contract = $order->get_meta('_zineps_manual_contract');

    if ($manual_carrier && $manual_method) {
        return [
            'carrierCode' => $manual_carrier,
            'productCode' => $manual_method,
            'parcelShopId' => $order->meta_exists('_zineps_pickup') ? $order->get_meta('_zineps_pickup')
                : ($manual_carrier === $shipping_data['carrierCode'] ? $shipping_data['parcelShopId'] : ''),
            'carrierContractId' => $manual_contract ? absint($manual_contract)
                : ($manual_carrier === $shipping_data['carrierCode'] ? $shipping_data['carrierContractId'] : null),
        ];
    }
    return $shipping_data;
}

/**
 * Helper to retrieve the original Zineps shipping metadata from a WC_Order's shipping items.
 */
function zineps_get_order_shipping_meta($order)
{
    foreach ($order->get_items('shipping') as $item) {
        if ($carrier = $item->get_meta('zineps_carrier')) {
            return [
                'carrierCode' => $carrier,
                'productCode' => $item->get_meta('zineps_method'),
                'parcelShopId' => $item->get_meta('zineps_pickup'),
                'carrierContractId' => absint($item->get_meta('zineps_contract')) ?: null
            ];
        }
    }
    return ['carrierCode' => null, 'productCode' => null, 'parcelShopId' => null, 'carrierContractId' => null];
}
