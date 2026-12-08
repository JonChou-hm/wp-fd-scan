<?php
if (!defined('ABSPATH')) {
    exit; // Prevent direct access
}

/**
 * Class for custom shipping method
 */
class Shipo_WC_Shipping extends WC_Shipping_Method {

    public $instance_id;

    public function __construct($instance_id = 0) {

        parent::__construct($instance_id);

        $this->id = 'shipo';
        $this->title = 'Shipo';
        $this->method_title = __('Shipo', 'shipo');
        $this->method_description = __('Shipo Delivery Options', 'shipo');
        $this->supports = array(
            'settings',
            'shipping-zones',
            'instance-settings',
            'supports_settings_classes',
        );
        $this->enabled = "yes";
        $this->init();
    }

    public function init() {      

        // $this->init_settings();      

        add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
    }
    

    public function admin_options() {
        echo '<h2>' . esc_html($this->get_method_title()) . '</h2>';
        echo '<p>' . esc_html($this->get_method_description()) . '</p>';
        
        // Use wp_kses with allowed HTML tags including form elements
        $allowed_html = array(
            'h3' => array(),
            'h4' => array('style' => array()),
            'p' => array('style' => array()),
            'strong' => array(),
            'br' => array(),
            'div' => array(
                'class' => array(),
                'id' => array(),
                'style' => array(),
                'data-map-type' => array(),
                'data-map-slug' => array(),
                'data-tip' => array(),
            ),
            'table' => array('class' => array()),
            'tr' => array(),
            'th' => array('scope' => array(), 'class' => array()),
            'td' => array('class' => array()),
            'fieldset' => array(),
            'legend' => array('class' => array()),
            'span' => array(
                'class' => array(), 
                'data-tip' => array(), 
                'tabindex' => array()
            ),
            'label' => array(
                'for' => array(),
                'class' => array(),
            ),
            'input' => array(
                'class' => array(),
                'type' => array(),
                'name' => array(),
                'id' => array(),
                'value' => array(),
                'placeholder' => array(),
                'checked' => array(),
                'selected' => array(),
                'min' => array(),
                'max' => array(),
                'step' => array(),
                'maxlength' => array(),
                'disabled' => array(),
            ),
            'select' => array(
                'class' => array(),
                'name' => array(),
                'id' => array(),
                'style' => array(),
                'disabled' => array(),
            ),
            'option' => array(
                'value' => array(),
                'selected' => array(),
            ),
            'button' => array(
                'class' => array(),
                'type' => array(),
                'disabled' => array(),
                'data-map-type' => array(),
                'data-map-slug' => array(),
                'data-map-coord' => array(),
            ),
            'img' => array(
                'src' => array(),
                'alt' => array(),
                'title' => array(),
                'class' => array(),
            ),
            'a' => array(
                'href' => array(),
                'class' => array(),
                'target' => array(),
                'title' => array(),
            ),
        );
            
        // Client Info
        echo wp_kses(Shipo_Settings_Fields::get_client_info(), $allowed_html);
    
        // Default settings
        echo wp_kses(Shipo_Settings_Fields::get_default_fields(), $allowed_html);
        
        // Couriers settings
        echo wp_kses(Shipo_Settings_Fields::get_courier_fields(), $allowed_html);
    }

    public function process_admin_options() {
        parent::process_admin_options();

        Shipo_Settings_Fields::update_field('api_key');
        Shipo_Settings_Fields::update_field('test_mode');
        Shipo_Settings_Fields::update_field('automation_awb');
        Shipo_Settings_Fields::update_field('rewrite_product_weight');
        Shipo_Settings_Fields::update_field('free_shipping');
        Shipo_Settings_Fields::update_field('sender_method');
        Shipo_Settings_Fields::update_field('sender_address');
        Shipo_Settings_Fields::update_field('sender_locker');
        Shipo_Settings_Fields::update_field('selected_courier');
        Shipo_Settings_Fields::update_field('custom_delivery_name');
        Shipo_Settings_Fields::update_field('couriers_show');
        Shipo_Settings_Fields::update_field('couriers_show_services');
        Shipo_Settings_Fields::update_field('couriers_custom_price');
        Shipo_Settings_Fields::update_field('couriers_custom_price_type');
        Shipo_Settings_Fields::update_field('couriers_custom_name');
    }


    public function calculate_shipping($package = array()) {   
        // Try multiple sources for Shipo data
        $shipo_city = '';

        // 1. Try from $_POST (for checkout process)
        // Add nonce verification before processing POST data
        $verify_nonce = false;
        
        // Check for WooCommerce checkout nonce
        if (isset($_POST['woocommerce-process-checkout-nonce'])) {
            $verify_nonce = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce'])), 
                'woocommerce-process_checkout'
            );
        }
        // Also check for pay order nonce
        elseif (isset($_POST['_wpnonce']) && isset($_POST['woocommerce_pay'])) {
            $verify_nonce = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 
                'woocommerce-pay'
            );
        }
        // Check for update shipping method nonce
        elseif (isset($_POST['_wpnonce']) && isset($_POST['shipping_method'])) {
            $verify_nonce = wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 
                'woocommerce-shipping-calculator'
            );
        }
        
        // Only process POST data if nonce is valid or if we're in an AJAX cart calculation
        if ($verify_nonce || (defined('DOING_AJAX') && DOING_AJAX && isset($_POST['calc_shipping']))) {
            if(empty($shipo_city) && isset($_POST['shipping_shipo_city'])) {
                $shipo_city = sanitize_text_field(wp_unslash($_POST['shipping_shipo_city']));
            }
        }

        // 2. Try data from the Shipo checkout AJAX session.
        if(empty($shipo_city) && WC()->session && WC()->session->get('shipo_city')) {
            $shipo_city = WC()->session->get('shipo_city');
        }

        // 3. Try data from package.
        if(empty($shipo_city) && isset($package['destination']['shipo_city'])) {
            $shipo_city = $package['destination']['shipo_city'];
        }

        if(empty($shipo_city) && isset($package['destination']['city'])) {
            $shipo_city = $package['destination']['city'];
        }

        // 4. Try data from current customer as a final fallback.
        // if(empty($shipo_city) && WC()->customer || WC()->customer && !empty($shipo_city) && ($shipo_city != WC()->customer->get_meta('shipping_shipo_city') || $shipo_city != WC()->customer->get_meta('billing_shipo_city'))) {
        if(empty($shipo_city) && WC()->customer) {
            $shipo_city = WC()->customer->get_meta('shipping_shipo_city');

            if(empty($shipo_city)) {
                $shipo_city = WC()->customer->get_meta('billing_shipo_city');
            }
        }
        
        if (!empty($shipo_city)) {
            $package['destination']['shipo_city'] = sanitize_text_field($shipo_city);
            $package['destination']['city'] = sanitize_text_field($shipo_city);
        }

        $api_response = $this->get_shipping_options_from_api($package); // Get shipping options from API
        if (!empty($api_response)) {
            foreach ($api_response as $option) {
                $rate = array(
                    'id'    => $option['id'], // Unique ID for each option
                    'label' => $option['title'], // Option title
                    'cost'  => $option['cost'], // Shipping cost
                    'meta_data' => array(
                        'rate_id' => $option['id'],
                        'courier_logo' => $option['logo'], // Courier logo
                        'courier_slug' => $option['courier_slug'], // Estimated delivery time
                        'delivery_recipient' => $option['recipient_type'], // Recipient type
                    ),
                );

                $this->add_rate($rate);
            }
        }
    }
    
    private function get_shipping_options_from_api($package) {
        // $store_city = get_option('woocommerce_store_city');
        $store_default_country = get_option('woocommerce_default_country');
        list($store_country, $store_state) = explode(':', $store_default_country);
        $states = WC()->countries->get_states($store_country);
        // $state_name = isset($states[$store_state]) ? $states[$store_state] : $store_state;
        $payment_method = WC()->checkout->get_value('payment_method');
        if (empty($payment_method) && WC()->session) {
            $payment_method = WC()->session->get('chosen_payment_method');
        }

        if(!isset($package['destination']['shipo_city']) || isset($package['destination']['shipo_city']) && empty($package['destination']['shipo_city'])) {
            return [];
        }

        $sender_method = get_option('shipo_sender_method');
        $sender_city = get_option('shipo_sender_address');
        if ('locker' === $sender_method) {
            $sender_city = '';
            foreach (Shipo_Settings_Fields::get_sender_lockers() as $locker_key => $locker) {
                if (
                    !is_string($locker_key) ||
                    '_locker' !== substr($locker_key, -7) ||
                    !is_array($locker) ||
                    empty($locker['system_id'])
                ) {
                    continue;
                }

                $sender_city = sanitize_text_field($locker['system_id']);
                break;
            }
        }

        $data = [
            'sender_type' => $sender_method,
            'sender_city' => $sender_city,
            'delivery_city' => $package['destination']['shipo_city'],
            'cod' => 0
        ];

        // The canonical "City, County" label remains compatible with the
        // existing rates API, while the selected static-catalog ID removes
        // ambiguity for duplicate locality names.
        $delivery_city_id = WC()->session ? absint(WC()->session->get('shipo_city_id')) : 0;

        if (!$delivery_city_id && WC()->customer) {
            $delivery_city_id = absint(WC()->customer->get_meta('shipping_shipo_city_id', true));
            if (!$delivery_city_id) {
                $delivery_city_id = absint(WC()->customer->get_meta('billing_shipo_city_id', true));
            }
        }

        if ($delivery_city_id) {
            $data['delivery_city_id'] = $delivery_city_id;
        }

        if($payment_method == 'cod') {
            $chosen_shipping_methods = (array) WC()->session->get('chosen_shipping_methods', array());
            $shipping_packages = (array) WC()->session->get('shipping_for_package_0', array());
            $data['cod'] = WC()->cart->get_cart_contents_total();

            $chosen_shipping_method = !empty($chosen_shipping_methods[0]) ? $chosen_shipping_methods[0] : null;
            $shipping_rate = $chosen_shipping_method && isset($shipping_packages['rates'][$chosen_shipping_method])
                ? $shipping_packages['rates'][$chosen_shipping_method]
                : null;
            if($shipping_rate) {
                $data['cod'] += $shipping_rate->get_cost();
            }
        }

        // Romanian Post insurance is quoted together with the shipping rate.
        // Only pass a server-validated value for the currently selected
        // Romanian Post COD rate; all other carriers keep their existing
        // request payload unchanged.
        $declared_value = Shipo_Insurance::get_session_declared_value();
        if (
            $payment_method == 'cod'
            && Shipo_Insurance::is_romanian_post_courier(Shipo_Insurance::get_selected_courier_slug())
            && false !== $declared_value
        ) {
            $data['insurance'] = true;
            $data['declared_value'] = (float) $declared_value;
        }

        // Check settings if for selected couriers and set to request
        $couriers_selected = [];
        $couriersServices_selected = [];
        $couriers_selected = get_option('shipo_couriers_show');

        if(!empty($couriers_selected)) {
            $couriers_selected = json_decode($couriers_selected, true);
            $couriers_selected = array_filter($couriers_selected, function($courier) {
                return $courier != 'disabled';
            });

            $couriers_slug = array_keys($couriers_selected);
            $data['courier'] = $couriers_slug;
        }

        $couriersServices_selected = get_option('shipo_couriers_show_services');
        if($couriersServices_selected != null) {
            $couriersServices_selected = json_decode($couriersServices_selected, true);
        }

        $parcels = new Shipo_Parcels((WC()->cart->get_cart()));
        $parcelsList = $parcels->prepare();

        $data['parcels'] = $parcelsList['parcels'];
                
        $api = new Shipo_API();
        $rates = $api->request('rates', 'POST', $data);

        if($rates == null || isset($rates['success']) && $rates['success'] == false) {
            return [];
        }

        $result = [];
        foreach ($rates as $rate) {
            if ($payment_method == 'cod' && $rate['is_cod_available'] == false) {
                continue;
            }

            // Check if service is disabled
            $courierServices_selected = $couriersServices_selected[$rate['courier_slug']] ?? null;
            if($courierServices_selected != null) {
                if(!in_array($rate['recipient_address_type'], $courierServices_selected)) {
                    continue;
                }
            }

            $preTitle = __('Home delivery', 'shipo');
            $title = ($rate['rate_type'] != '') ? $preTitle . ' - ' . $rate['courier'] . ' ' . $rate['rate_type'] : $preTitle . ' - ' . $rate['courier'];

            if ($rate['recipient_address_type'] == 'locker' || $rate['recipient_address_type'] == 'pudo') {
                $title = sprintf(
                    /* translators: 1: recipient type label, 2: courier name */
                    __('Delivery to %1$s - %2$s', 'shipo'),
                    ucfirst($rate['recipient_address_type_name']),
                    $rate['courier']
                );
            }

            $couriersCustomName = get_option('shipo_couriers_custom_name');
            if($couriersCustomName != null) {
                $couriersCustomName = json_decode($couriersCustomName, true);
                $courierCustomName = (isset($couriersCustomName[$rate['courier_slug']][$rate['recipient_address_type']]) ? $couriersCustomName[$rate['courier_slug']][$rate['recipient_address_type']] : '');
                $title = $courierCustomName != '' ? $courierCustomName : $title;
            }

            // Price calculation
            $courierCustomPrice = null;
            $couriersCustomPrice = get_option('shipo_couriers_custom_price');
            if($couriersCustomPrice != null) {
                $couriersCustomPrice = json_decode($couriersCustomPrice, true);
                $courierCustomPrice = (isset($couriersCustomPrice[$rate['courier_slug']][$rate['recipient_address_type']]) ? $couriersCustomPrice[$rate['courier_slug']][$rate['recipient_address_type']] : '');
            }

            $courierCustomPriceType = null;
            $couriersCustomPriceType = get_option('shipo_couriers_custom_price_type');
            if($couriersCustomPriceType != null) {
                $couriersCustomPriceType = json_decode($couriersCustomPriceType, true);
                $courierCustomPriceType = (isset($couriersCustomPriceType[$rate['courier_slug']][$rate['recipient_address_type']]) ? $couriersCustomPriceType[$rate['courier_slug']][$rate['recipient_address_type']] : '');
            }

            if ($courierCustomPriceType == 'percentage' && $courierCustomPrice != null) {
                $rate['total_with_tax'] += $rate['total_with_tax'] * $courierCustomPrice / 100;
            } else if ($courierCustomPriceType == 'flat' && $courierCustomPrice != null) {
                $rate['total_with_tax'] += $courierCustomPrice;
            } else if ($courierCustomPriceType == 'fixed' && $courierCustomPrice != null) {
                $rate['total_with_tax'] = $courierCustomPrice;
            }

            // Set free shipping
            $freeShippingAmount = get_option('shipo_free_shipping');
            if(!empty($freeShippingAmount) && WC()->cart->subtotal >= $freeShippingAmount) {
                $rate['total_with_tax'] = 0;
            }

            $result[] = [
                'id' => $rate['rate_id'],
                'title' => $title,
                'cost' => $rate['total_with_tax'],
                'logo' => '',
                'delivery_time' => '',
                'recipient_type' => $rate['recipient_address_type'],
                'courier_slug' => $rate['courier_slug']
            ];
        }

        return $result;

    }
    
}
