<?php

/**
 * Plugin Name: Pasts Courier & Locker
 * Description: Official Pasts Courier & Locker plugin for WooCommerce
 * Author: Latvijas Pasts
 * Author URI: https://pasts.lv
 * Version: 1.5.4
 * Domain Path: /languages
 * Text Domain: pasts-expresspasts
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.3
 * Tested up to: 7.0
 * WC requires at least: 3.0.0
 * WC tested up to: 10.7
 * Requires PHP: 7.2
 * Requires Plugins: woocommerce
 */

if (!defined('WPINC')) {
    die;
}

define('PASTS_EXPRESS_VERSION', '1.5.4');
define('PASTS_EXPRESS_DIR', plugin_dir_path(__FILE__));
define('PASTS_EXPRESS_URL', plugin_dir_url(__FILE__));
define('PASTS_EXPRESS_BASENAME', plugin_basename(__FILE__));
define('PASTS_EXPRESS_CUSTOM_CHANGES', array()); //If plugin have custom changes, add changes descriptions to this array

function pasts_express_configs($section_name = false)
{
    $params = array();

    $params['shipping_sets'] = array(
        'baltic' => array(
            'pt pt'        => 'PA',
            'pt po'        => 'PK',
            'po pt'        => 'PU',
            'po po'        => 'QH',
            'pt ck'        => 'PC',
            'ck ck'        => 'CC',
            'po ck'        => 'OC',
            'ck pt'        => 'CP',
            'ck po'        => 'CO',
            'pt c'         => 'PK',
            'c pt'         => 'PU',
            'c c'          => 'QH',
            'courier_call' => 'QH',
        ),
    );

    /*
   * Every shipping method params. Array key is sender country. All bellow array fields is required.
   * title - Country name
   * shipping_sets - Array of destination countries, other services and sets for them
   * comment_lang - Identifier for terminals map
   */
    $countries = WC()->countries->get_countries();
    $params['shipping_params']['LV'] = array(
        'title'         => $countries['LV'],
        'methods'       => array('pickup', 'post'),
        'shipping_sets' => ['LV' => 'baltic', 'LT' => 'baltic', 'EE' => 'baltic'],
        'comment_lang'  => 'lat',
    );
    $params['shipping_params']['LT'] = array(
        'title'         => $countries['LT'],
        'methods'       => array('pickup', 'post'),
        'shipping_sets' => ['LV' => 'baltic', 'LT' => 'baltic', 'EE' => 'baltic'],
        'comment_lang'  => 'lit',
    );
    $params['shipping_params']['EE'] = array(
        'title'         => $countries['EE'],
        'methods'       => array('pickup'),
        'shipping_sets' => ['LV' => 'baltic', 'LT' => 'baltic', 'EE' => 'baltic'],
        'comment_lang'  => 'est',
    );

    /*
   * Params for every shipping method
   *
   * Required values:
   * key (string) - Method key
   * title (string) - Method title
   * is_shipping_method (boolean) - If this method is shipping method. Using to exclude methods which using only in "send off" parameter.
   */
    $params['method_params'] = array(
        'terminal' => array(
            'key'                => 'pt',
            'title'              => __('Pasts parcel locker', 'pasts-expresspasts'),
            'is_shipping_method' => true,
            'description'        => __('Activate this service, when you want to send parcels to parcel terminals.', 'pasts-expresspasts'),
            'sizes'              => array(
                'min' => array(2, 9, 14),
                'S'   => array(9, 38, 64),
                'M'   => array(19, 38, 64),
                'L'   => array(39, 38, 64),
            ),
            'titles'             => array(
                'S' => _x('Small', 'Box size', 'pasts-expresspasts'),
                'M' => _x('Medium', 'Box size', 'pasts-expresspasts'),
                'L' => _x('Large', 'Box size', 'pasts-expresspasts'),
            ),
            'weight'             => array(
                'default' => 30,
            ),
        ),
        'post'     => array(
            'key'                => 'po',
            'title'              => __('Post Customer Service Locations', 'pasts-expresspasts'),
            'is_shipping_method' => true,
            'description'        => __('Activate this service, when you want to send parcels within Latvia and Lithuania.', 'pasts-expresspasts'),
            'weight'             => array(
                'default' => 100,
            ),
        ),
        'circle'   => array(
            'key'                => 'ck',
            'title'              => __('CircleK gas station', 'pasts-expresspasts'),
            'is_shipping_method' => true,
            'description'        => __('Activate this service, when you want to send parcels within Latvia and Lithuania.', 'pasts-expresspasts'),
            'weight'             => array(
                'default' => 100,
            ),
        ),
    );

    /*
    * Post Customer Service Locations and terminals params
    */
    $params['post_countries'] = array(
        'source_url' => 'https://express.pasts.lv/countriesApi',
    );
    $params['locations'] = array(
        'source_url'      => 'https://express.pasts.lv/stationApi/index',
        'test_source_url' => 'https://expresstest.pasts.lv/stationApi/index',
    );
    $params['locations_lt'] = array(
        'source_url'      => 'https://express.pasts.lv/terminalApi/index',
        'test_source_url' => 'https://expresstest.pasts.lv/terminalApi/index',
    );
    $params['office_locations'] = array(
        'source_url'      => 'https://express.pasts.lv/postOfficeApi',
        'test_source_url' => 'https://expresstest.pasts.lv/postOfficeApi',
    );
    $params['office_locations_lt'] = array(
        'source_url'      => 'https://express.pasts.lv/postOfficeApi/lt',
        'test_source_url' => 'https://expresstest.pasts.lv/postOfficeApi/lt',
    );
    $params['circle_locations'] = array(
        'source_url'      => 'https://express.pasts.lv/dusApi/index',
        'test_source_url' => 'https://expresstest.pasts.lv/dusApi/index',
    );
    $params['ext_locations'] = array(
        'source_url'      => 'https://express.pasts.lv/extStationApi/index',
        'test_source_url' => 'https://expresstest.pasts.lv/extStationApi/index',
    );
    /*
   * Params for update
   */

    /*
   * Variables, which using to replace some value in string. Using like {variable_key}.
   */
    $params['text_variables'] = array(
        'order_number' => __('Order number', 'pasts-expresspasts'),
    );

    $params['meta_keys'] = array(
        'manifest_date_old' => '_manifest_generation_date',
    );

    /*
   * Debug params
   *
   * delete_after (integer) - The number of days after which to delete old debug files
   */
    $params['debug'] = array(
        'delete_after' => 30,
    );

    /*
   * Returns
   */
    if (!empty($section_name) && isset($params[$section_name])) {
        return $params[$section_name];
    }

    return $params;
}

/**
 * Plugin loading
 */
require_once PASTS_EXPRESS_DIR . 'core/class-core.php';
$pasts_express_core = new Pasts_Express_Core();
$pasts_express_core->init();

// Run pending data migrations on install/activation; the admin_init hook in
// Pasts_Express_Core covers plugin updates where the activation hook does not fire.
register_activation_hook(__FILE__, 'Pasts_Express_Migrations::maybe_migrate');
add_filter('woocommerce_available_payment_gateways', 'pasts_express_disable_gateway_for_shipping_rate');

function pasts_express_disable_gateway_for_shipping_rate($available_gateways)
{
    if (!is_admin()) {
        if (WC()->session) {
            $chosen_methods = WC()->session->get('chosen_shipping_methods');
            if (is_array($chosen_methods) && !empty($chosen_methods)) {
                $chosen_shipping = explode(':', $chosen_methods[0]);
                $chosen_shipping = $chosen_shipping[0];
                if ((WC()->session->customer['country'] !== 'LV' && WC()->session->customer['country'] !== 'LT') && $chosen_shipping == 'post_c') {
                    unset($available_gateways['cod']);
                }
                if (WC()->session->customer['country'] == 'LT' && $chosen_shipping == 'post_po') {
                    unset($available_gateways['cod']);
                }
            }
        }
    }
    return $available_gateways;
}

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!function_exists('pasts_express_is_woocommerce_active')) {
    function pasts_express_is_woocommerce_active()
    {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active('woocommerce/woocommerce.php');
    }
}

if (pasts_express_is_woocommerce_active()) {

    function pasts_express_courier_shipping_method()
    {
        if (!class_exists('Pasts_Express_Courier_Shipping_Method')) {

            class Pasts_Express_Courier_Shipping_Method extends WC_Shipping_Method
            {
                public function __construct($instance_id = 0)
                {
                    $this->id = 'post_c';
                    $this->instance_id = absint($instance_id);
                    $this->method_title = __('Pasts courier delivery', 'pasts-expresspasts');
                    $this->supports = array(
                        'shipping-zones',
                        'instance-settings',
                        'instance-settings-modal',
                    );

                    $this->init();
                }

                /**
                 * Initialize Launch Simple Shipping.
                 */
                public function init()
                {
                    // Load the settings.
                    $this->init_form_fields();
                    $this->init_settings();
                    if ($this->instance_id) {
                        $this->init_instance_settings();
                    }

                    // Define user set variables.
                    $this->title = $this->get_option('title', __('Pasts courier delivery', 'pasts-expresspasts'));

                    add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
                }

                /**
                 * Init form fields.
                 */
                public function init_form_fields()
                {
                    $this->instance_form_fields = array(
                        'title'     => array(
                            'title'       => __('Title', 'pasts-expresspasts'),
                            'type'        => 'text',
                            'description' => __('This controls the title which the user sees during checkout.', 'pasts-expresspasts'),
                            'default'     => __('Pasts courier delivery', 'pasts-expresspasts'),
                            'desc_tip'    => true,
                        ),
                        'cost'      => array(
                            'title'       => __('Cost', 'pasts-expresspasts'),
                            'type'        => 'text',
                            'default'     => 0,
                            'description' => __('Enter a single number or weight:price pairs, each pair seperated by comma', 'pasts-expresspasts'),
                            'desc_tip'    => true,
                        ),
                        'free_from' => array(
                            'title'             => __('Free from:', 'pasts-expresspasts'),
                            'type'              => 'number',
                            'custom_attributes' => array(
                                'step' => 0.01,
                                'min'  => 0
                            ),
                        ),
                    );
                }

                /**
                 * Get setting form fields for instances of this shipping method within zones.
                 *
                 * @return array
                 */
                public function get_instance_form_fields()
                {
                    return parent::get_instance_form_fields();
                }

                /**
                 * Always return shipping method is available
                 *
                 * @param array $package Shipping package.
                 * @return bool
                 */
                public function is_available($package)
                {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core dynamic hook. Intentionally reused the core hook name so third parties can target it as documented.
                    return apply_filters('woocommerce_shipping_' . $this->id . '_is_available', true, $package, $this);
                }

                /**
                 * Free shipping rate applied for this method.
                 *
                 * @param array $package Shipping package.
                 * @uses WC_Shipping_Method::add_rate()
                 *
                 */
                public function calculate_shipping($package = array())
                {
                    $default_title = __('Pasts courier delivery', 'pasts-expresspasts');
                    $rate_label = $this->get_option('title', $default_title);
                    $cost = (string)$this->get_option('cost', '0');
                    $free_from = (float)$this->get_option('free_from', 0);
                    global $woocommerce;

                    //Calculate cost based on weight
                    $cart_weight = $woocommerce->cart->cart_contents_weight;
                    $rates = explode(',', $cost);

                    foreach ($rates as $rate) {
                        $data = explode(':', $rate);
                        if (isset($data[1])) {
                            if ($data[0] >= $cart_weight) {
                                $cost = $data[1];
                                break;
                            }
                        } else {
                            $cost = $data[0];
                        }
                    }

                    //Free shipping from amount
                    if ($free_from > 0) {
                        $cart_amount = $woocommerce->cart->cart_contents_total + $woocommerce->cart->tax_total;
                        if ($cart_amount >= $free_from) {
                            $cost = 0;
                        }
                    }

                    $this->add_rate(
                        array(
                            'label'   => $rate_label,
                            'cost'    => $cost,
                            'taxes'   => '',
                            'package' => $package,
                        )
                    );
                }
            }
        }
    }

    add_action('woocommerce_shipping_init', 'pasts_express_courier_shipping_method');

    function pasts_express_add_courier_shipping_method($methods)
    {
        $methods['post_c'] = 'pasts_express_courier_shipping_method';
        return $methods;
    }

    add_filter('woocommerce_shipping_methods', 'pasts_express_add_courier_shipping_method');
}
