<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Handles all AJAX requests
 */
class Shipo_Ajax {

    private static $instance = 'shipo';

    /**
     * Constructor
     */
    public function __construct() {
        add_action('rest_api_init', array($this, 'register_rest_routes'));
     
        add_action('wp_ajax_shipo_generate_awb', array($this, 'generate_awb'));

        add_action('wp_ajax_shipo_get_map', array($this, 'get_map'));

        add_action('wp_ajax_shipo_report_awb', array($this, 'report_awb'));

        add_action('wp_ajax_shipo_print_download_awb', array($this, 'print_download_awb'));
    }

    /**
     * Register REST routes for the plugin
     */
    public function register_rest_routes() {
        // Define route configuration with versioning support
        $routes = [
            'v1' => [
                '/get-map' => [
                    'methods' => 'POST',
                    'callback' => [$this, 'get_map'],
                    'permission_callback' => array($this, 'verify_rest_request'),
                    'args' => [
                        'recipient_slug' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'recipient_type' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'recipient_coord' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'shipo_nonce' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ]
                    ]
                ],
                '/set-checkout-address' => [
                    'methods' => 'POST',
                    'callback' => [$this, 'set_checkout_address'],
                    'permission_callback' => array($this, 'verify_rest_request'),
                    'args' => [
                        'scope' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_key'
                        ],
                        'shipo_nonce' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ]
                    ]
                ],
                '/set-locker-data' => [
                    'methods' => 'POST',
                    'callback' => [$this, 'set_locker_data'],
                    'permission_callback' => array($this, 'verify_rest_request'),
                    'args' => [
                        'locker_data' => [
                            'required' => true,
                        ],
                        'locker_system_id' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'rate_id' => [
                            'required' => false,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'shipo_nonce' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ]
                    ]
                ],
                '/get-shipping-rate-meta' => [
                    'methods' => 'POST',
                    'callback' => [$this, 'get_shipping_rate_meta'],
                    'permission_callback' => array($this, 'verify_rest_request'),
                    'args' => [
                        'rate_id' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'shipo_nonce' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ]
                    ]
                ],
                '/set-intended-rate' => [
                    'methods' => 'POST',
                    'callback' => [$this, 'set_intended_rate'],
                    'permission_callback' => array($this, 'verify_rest_request'),
                    'args' => [
                        'rate_id' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'shipo_nonce' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ]
                    ]
                ],
                '/set-declared-value' => [
                    'methods' => 'POST',
                    'callback' => [$this, 'set_declared_value'],
                    'permission_callback' => array($this, 'verify_rest_request'),
                    'args' => [
                        'declared_value' => [
                            'required' => false,
                            'sanitize_callback' => 'sanitize_text_field'
                        ],
                        'shipo_nonce' => [
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field'
                        ]
                    ]
                ],
            ]
        ];
        
        // Register all routes, handling versions
        foreach ($routes as $version => $version_routes) {
            foreach ($version_routes as $route => $args) {
                $namespace = self::$instance . '/' . $version;
                register_rest_route($namespace, $route, $args);
            }
        }
    }

    /**
     * Authorize public checkout REST requests.
     *
     * Checkout endpoints must work for guests, so a capability check alone
     * is not suitable. The action nonce prevents cross-site requests, while
     * WordPress validates any logged-in cookie through its own REST nonce.
     *
     * @param WP_REST_Request $request REST request.
     * @return true|WP_Error
     */
    public function verify_rest_request($request) {
        $nonce = is_a($request, 'WP_REST_Request') ? $request->get_param('shipo_nonce') : '';

        if (!$this->verify_request_nonce($nonce)) {
            return new WP_Error(
                'shipo_rest_forbidden',
                __('Security check failed.', 'shipo'),
                array('status' => 403)
            );
        }

        return true;
    }

    /**
     * Verify a request nonce without altering the current WordPress user.
     */
    private function verify_request_nonce($nonce) {
        if (!is_scalar($nonce) || '' === (string) $nonce) {
            return false;
        }

        return (bool) wp_verify_nonce(sanitize_text_field((string) $nonce), 'shipo_nonce_action');
    }

    /**
     * Confirm that the current admin user may act on the submitted order.
     *
     * @return array{0:int,1:WC_Order}|false
     */
    private function get_authorized_admin_order($order_id) {
        $order_id = absint($order_id);
        $order = $order_id > 0 ? wc_get_order($order_id) : false;

        if (!$order || !current_user_can('edit_shop_order', $order_id)) {
            wp_send_json_error(array(
                'message' => __('You are not allowed to edit this order.', 'shipo'),
            ), 403);
            return false;
        }

        return array($order_id, $order);
    }

    // phpcs:disable WordPress.Security.NonceVerification.Missing -- REST routes require verify_rest_request(); set_coord verifies the same nonce before using request data.
    /**
     * Get coordinates
     */
    public function get_map() {
        // Get parameters
        $nonce = '';
        if(isset($_POST['shipo_nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['shipo_nonce']));
        }
        
        // Verify nonce
        if (!$this->verify_request_nonce($nonce)) {
            wp_send_json_error(array(
                'invalid_nonce',
                __('Security check failed.', 'shipo'),
                ['status' => 403]
            ));
            exit;
        }
        
        // Properly validate and sanitize server variables
        $is_https = isset($_SERVER['HTTPS']) ? 
            sanitize_text_field(wp_unslash($_SERVER['HTTPS'])) !== 'off' : 
            false;
        
        $ssl = $is_https ? 'https://' : 'http://';
        
        // Properly check if HTTP_HOST exists, and if not, check SERVER_NAME
        if (isset($_SERVER['HTTP_HOST'])) {
            $host = sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST']));
        } elseif (isset($_SERVER['SERVER_NAME'])) {
            $host = sanitize_text_field(wp_unslash($_SERVER['SERVER_NAME']));
        } else {
            $host = '';
        }
        
        $origin = $ssl . $host;
        
        $data = [
            'origin' => $origin,
            'courier_slug' => isset($_POST['recipient_slug']) ? sanitize_text_field(wp_unslash($_POST['recipient_slug'])) : '',
            'recipient_address_type' => isset($_POST['recipient_type']) ? sanitize_text_field(wp_unslash($_POST['recipient_type'])) : '',
            'coord' => isset($_POST['recipient_coord']) ? sanitize_text_field(wp_unslash($_POST['recipient_coord'])) : '',
        ];
        
        // Gets the coordinates
        $api = new Shipo_API();
        $token = $api->get_access_token();
        
        // Ensure token is properly sanitized if it comes from user input
        $token = sanitize_text_field($token);
        
        // Use esc_url to properly format and escape the URL
        $mapUrl = $api->api_url . 'map?token=' . $token . '&' . http_build_query($data);
        
        // If there are coordinates
        if ($mapUrl) {
            wp_send_json_success(array('url' => $mapUrl));
        } else {
            wp_send_json_error(array('message' => __('No coordinates found.', 'shipo')));
        }
    }
    
    /**
     * Saves coordinates
     */
    public function set_coord() {
        // Get parameters
        $nonce = '';
        if(isset($_POST['shipo_nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['shipo_nonce']));
        }
        
        // Verify nonce
        if (!$this->verify_request_nonce($nonce)) {
            wp_send_json_error(array(
                'invalid_nonce',
                __('Security check failed.', 'shipo'),
                ['status' => 403]
            ));
            exit;
        }
        
        // Gets the value entered in the coordinates field
        if (!isset($_POST['coord']) || empty($_POST['coord'])) {
            wp_send_json_error(array('message' => __('Coordinates are not set.', 'shipo')));
        }
        
        $coord = sanitize_text_field(wp_unslash($_POST['coord']));
        
        // Saves the coordinates
        $api = new Shipo_API();
        $api->set_coord($coord);
        
        wp_send_json_success(array('message' => __('Coordinates saved.', 'shipo')));
    }

    /**
     * Persist autocomplete metadata for checkout blocks.
     */
    public function set_checkout_address() {

        // Ensure session + customer exist
        if (null === WC()->session) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook required to honour its configured session handler.
            $session_class = apply_filters('woocommerce_session_handler', 'WC_Session_Handler');
            WC()->session = new $session_class();
            WC()->session->init();
        }

        if (null === WC()->customer) {
            WC()->customer = new WC_Customer(get_current_user_id(), true);
        }

        $nonce = '';
        if (isset($_POST['shipo_nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['shipo_nonce']));
        }

        if (!$this->verify_request_nonce($nonce)) {
            wp_send_json_error(array(
                'invalid_nonce',
                __('Security check failed.', 'shipo'),
                ['status' => 403]
            ));
            exit;
        }

        $scope = isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : '';
        if (!in_array($scope, array('billing', 'shipping'), true)) {
            wp_send_json_error(array('message' => __('Invalid address type.', 'shipo')));
        }

        if (!WC()->customer || !WC()->session) {
            wp_send_json_error(array('message' => __('Customer session is not available.', 'shipo')));
        }

        $has_city          = array_key_exists('city', $_POST);
        $has_city_id       = array_key_exists('city_id', $_POST);
        $has_street        = array_key_exists('street', $_POST);
        $has_street_id     = array_key_exists('street_id', $_POST);
        $has_street_number = array_key_exists('street_number', $_POST);
        $has_coord         = array_key_exists('coord', $_POST);
        $has_postcode      = array_key_exists('postcode', $_POST);

        $city          = $has_city ? sanitize_text_field(wp_unslash($_POST['city'])) : '';
        $city_id       = $has_city_id ? sanitize_text_field(wp_unslash($_POST['city_id'])) : '';
        $street        = $has_street ? sanitize_text_field(wp_unslash($_POST['street'])) : '';
        $street_id     = $has_street_id ? sanitize_text_field(wp_unslash($_POST['street_id'])) : '';
        $street_number = $has_street_number ? sanitize_text_field(wp_unslash($_POST['street_number'])) : '';
        $coord         = $has_coord ? sanitize_text_field(wp_unslash($_POST['coord'])) : '';
        $postcode      = $has_postcode ? sanitize_text_field(wp_unslash($_POST['postcode'])) : '';

        // A locality is selected from the static catalog in the browser, but
        // resolve it again here so its ID, label and coordinates cannot be
        // forged in a checkout request. The postal code is intentionally not
        // derived here: it may have been edited manually in Checkout Blocks.
        if ($has_city || $has_city_id) {
            $is_clearing_city = $city === '' && $city_id === '';

            if (!$is_clearing_city) {
                if (!$has_city || !$has_city_id) {
                    wp_send_json_error(array('message' => __('Selectează o localitate validă din listă.', 'shipo')), 400);
                }

                $locality = Shipo_Localities::resolve($city_id, $city);

                if (false === $locality) {
                    wp_send_json_error(array('message' => __('Selectează o localitate validă din listă.', 'shipo')), 400);
                }

                $city = $locality['label'];
                $city_id = $locality['id'];
                $coord = $locality['coord']['lat'] . ',' . $locality['coord']['lng'];
                $has_coord = true;
            }
        }

        $resolved_city = $has_city ? $city : $this->get_stored_checkout_address_value($scope, 'shipo_city');
        $resolved_city_id = $has_city_id ? $city_id : $this->get_stored_checkout_address_value($scope, 'shipo_city_id');
        $resolved_postcode = $has_postcode ? $postcode : $this->get_stored_checkout_address_value($scope, 'postcode');
        $resolved_county = $this->get_county_from_city($resolved_city);
        $resolved_state = $this->get_state_value_from_county($resolved_county);

        $meta_changed = false;

        if ($has_city) {
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_shipo_city', $city) || $meta_changed;
        }
        if ($has_city_id) {
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_shipo_city_id', $city_id) || $meta_changed;
        }
        if ($has_street) {
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_shipo_street', $street) || $meta_changed;
        }
        if ($has_street_id) {
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_shipo_street_id', $street_id) || $meta_changed;
        }
        if ($has_coord) {
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_shipo_coord', $coord) || $meta_changed;
        }
        if ($has_street_number) {
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_shipo_street_number', $street_number) || $meta_changed;
        }
        if ($has_postcode) {
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_postcode', $postcode) || $meta_changed;
        }

        $customer = WC()->customer;
        $customer_dirty = false;

        $maybe_set = function ($getter, $setter, $value) use ($customer, &$customer_dirty) {
            if (!method_exists($customer, $getter) || !method_exists($customer, $setter)) {
                return;
            }
            if ((string) $customer->{$getter}() === (string) $value) {
                return;
            }
            $customer->{$setter}($value);
            $customer_dirty = true;
        };

        if ('billing' === $scope) {
            if ('' !== $resolved_city || $has_city) {
                $maybe_set('get_billing_city', 'set_billing_city', $resolved_city);
            }
            if ($has_street) {
                $maybe_set('get_billing_address_1', 'set_billing_address_1', $street);
            }
            if ($has_postcode) {
                $maybe_set('get_billing_postcode', 'set_billing_postcode', $resolved_postcode);
            }
            // A city reset is sent when the customer changes county. It does
            // not contain the newly selected native state, so never infer an
            // empty state from an empty city and overwrite WooCommerce's
            // in-flight Store API update.
            if ($resolved_county !== '') {
                $maybe_set('get_billing_state', 'set_billing_state', $resolved_state);
            }
        } else {
            if ('' !== $resolved_city || $has_city) {
                $maybe_set('get_shipping_city', 'set_shipping_city', $resolved_city);
            }
            if ($has_street) {
                $maybe_set('get_shipping_address_1', 'set_shipping_address_1', $street);
            }
            if ($has_postcode) {
                $maybe_set('get_shipping_postcode', 'set_shipping_postcode', $resolved_postcode);
            }
            if ($resolved_county !== '') {
                $maybe_set('get_shipping_state', 'set_shipping_state', $resolved_state);
            }
        }

        if ($has_city) {
            WC()->session->set('shipo_city', $city);
            WC()->session->set('shipo_address_updated_at', time());
        }
        if ($has_city_id) {
            WC()->session->set('shipo_city_id', $city_id);
        }
        if ($has_street) {
            WC()->session->set('shipo_street', $street);
        }
        if ($has_street_id) {
            WC()->session->set('shipo_street_id', $street_id);
        }
        if ($has_street_number) {
            WC()->session->set('shipo_street_number', $street_number);
        }
        if ($has_coord) {
            WC()->session->set('shipo_coord', $coord);
        }
        if ($has_postcode) {
            WC()->session->set('shipo_postcode', $postcode);
        }
        if ($resolved_county !== '') {
            WC()->session->set('shipo_county', $resolved_county);
            WC()->session->set('shipo_state', $resolved_state);
            $meta_changed = $this->set_customer_meta_value(WC()->customer, $scope . '_state', $resolved_state) || $meta_changed;
        }

        if ($customer_dirty || $meta_changed) {
            WC()->customer->save();
        }

        // Persist address IDs to a WordPress transient keyed by the WC session
        // customer ID.  This works reliably for BOTH logged-in users AND guests
        // across separate HTTP requests (jQuery AJAX → WC Store API checkout),
        // because the session customer ID comes from the cookie which is sent
        // with every same-origin request.
        $checkout_data = array();
        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            $checkout_data = get_transient($transient_key);
            if (!is_array($checkout_data)) {
                $checkout_data = array();
            }

            if ($has_city_id) {
                $checkout_data[$scope . '_shipo_city_id'] = $city_id;
            }
            if ($has_street_id) {
                $checkout_data[$scope . '_shipo_street_id'] = $street_id;
            }
            if ($has_street_number) {
                $checkout_data[$scope . '_shipo_street_number'] = $street_number;
            }
            if ($has_coord) {
                $checkout_data[$scope . '_shipo_coord'] = $coord;
            }

            set_transient($transient_key, $checkout_data, 30 * MINUTE_IN_SECONDS);
        }

        if (WC()->session) {
            WC()->session->set('shipo_checkout_data', $checkout_data);
            if (method_exists(WC()->session, 'set_customer_session_cookie')) {
                WC()->session->set_customer_session_cookie(true);
            }
            if (method_exists(WC()->session, 'save_data')) {
                WC()->session->save_data();
            }
        }

        wp_send_json_success(array(
            'message' => __('Address updated.', 'shipo'),
            'address' => array(
                'scope' => $scope,
                'city' => $resolved_city,
                'city_id' => $resolved_city_id,
                'postcode' => $resolved_postcode,
                'county' => $resolved_county,
                'state' => $resolved_state,
                'checkout_data' => $checkout_data,
            ),
        ));
    }

    /**
     * Persist locker selection data into the WC session for Blocks checkout.
     *
     * Called from checkout-blocks.js when the user picks a locker on the map.
     * The data is later read by save_block_checkout_fields_to_order().
     */
    public function set_locker_data() {
        // Ensure session exists.
        if (null === WC()->session) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook required to honour its configured session handler.
            $session_class = apply_filters('woocommerce_session_handler', 'WC_Session_Handler');
            WC()->session = new $session_class();
            WC()->session->init();
        }

        if (null === WC()->customer) {
            WC()->customer = new WC_Customer(get_current_user_id(), true);
        }

        $nonce = '';
        if (isset($_POST['shipo_nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['shipo_nonce']));
        }

        if (!$this->verify_request_nonce($nonce)) {
            wp_send_json_error(array(
                'message' => __('Security check failed.', 'shipo'),
            ));
            exit;
        }

        $locker_data      = isset($_POST['locker_data']) ? sanitize_text_field(wp_unslash($_POST['locker_data'])) : '';
        $locker_system_id = isset($_POST['locker_system_id']) ? sanitize_text_field(wp_unslash($_POST['locker_system_id'])) : '';
        $rate_id          = isset($_POST['rate_id']) ? sanitize_text_field(wp_unslash($_POST['rate_id'])) : '';

        WC()->session->set('shipo_locker_data_json', $locker_data);
        WC()->session->set('shipo_locker_system_id', $locker_system_id);
        WC()->session->set('shipo_locker_rate_id', $rate_id);

        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            $checkout_data = get_transient($transient_key);
            if (!is_array($checkout_data)) {
                $checkout_data = array();
            }

            $checkout_data['shipo_locker_data_json'] = $locker_data;
            $checkout_data['shipo_locker_system_id'] = $locker_system_id;
            $checkout_data['shipo_locker_rate_id']   = $rate_id;

            set_transient($transient_key, $checkout_data, 30 * MINUTE_IN_SECONDS);
        }

        if (WC()->customer) {
            $changed = false;
            if ((string) WC()->customer->get_meta('shipo_locker_data_json', true) !== $locker_data) {
                $this->set_customer_meta_value(WC()->customer, 'shipo_locker_data_json', $locker_data);
                $changed = true;
            }
            if ((string) WC()->customer->get_meta('shipo_locker_system_id', true) !== $locker_system_id) {
                $this->set_customer_meta_value(WC()->customer, 'shipo_locker_system_id', $locker_system_id);
                $changed = true;
            }
            if ((string) WC()->customer->get_meta('shipo_locker_rate_id', true) !== $rate_id) {
                $this->set_customer_meta_value(WC()->customer, 'shipo_locker_rate_id', $rate_id);
                $changed = true;
            }
            if ($changed) {
                WC()->customer->save();
            }
        }

        if (method_exists(WC()->session, 'set_customer_session_cookie')) {
            WC()->session->set_customer_session_cookie(true);
        }
        if (method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }

        wp_send_json_success(array(
            'message' => __('Locker data saved.', 'shipo'),
            'rate_id' => $rate_id,
        ));
    }

    /**
     * Store the validated declared value in the WC session so the next Blocks
     * cart refresh can include Romanian Post insurance in its rates request.
     */
    public function set_declared_value() {
        if (null === WC()->session) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook required to honour its configured session handler.
            $session_class = apply_filters('woocommerce_session_handler', 'WC_Session_Handler');
            WC()->session = new $session_class();
            WC()->session->init();
        }

        $nonce = isset($_POST['shipo_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['shipo_nonce']))
            : '';

        if (!$this->verify_request_nonce($nonce)) {
            wp_send_json_error(array(
                'message' => __('Security check failed.', 'shipo'),
            ));
            exit;
        }

        $raw_value = isset($_POST['declared_value']) ? sanitize_text_field(wp_unslash($_POST['declared_value'])) : '';
        $error = Shipo_Insurance::get_declared_value_error($raw_value);
        $declared_value = '' === $error ? Shipo_Insurance::normalize_declared_value($raw_value) : '';

        WC()->session->set(Shipo_Insurance::DECLARED_VALUE_SESSION_KEY, $declared_value);

        // The endpoint runs before the Blocks cart store requests fresh data.
        // Recalculate now so that request reads insurance-inclusive rates.
        if (WC()->cart) {
            WC()->cart->calculate_shipping();
            WC()->cart->calculate_totals();
            WC()->cart->set_session();
        }

        if (method_exists(WC()->session, 'set_customer_session_cookie')) {
            WC()->session->set_customer_session_cookie(true);
        }
        if (method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }

        wp_send_json_success(array(
            'valid' => '' === $error,
            'declared_value' => $declared_value,
            'message' => $error,
        ));
    }

    /**
     * Persist the user's Checkout Blocks shipping choice.
     *
     * Shipo quote IDs are ephemeral: a new ID can be issued for the same
     * courier service whenever WooCommerce recalculates the cart. Store the
     * rate's stable identity alongside its current ID so the checkout can
     * select the fresh equivalent during the calculation itself.
     */
    public function set_intended_rate() {
        if (null === WC()->session) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook required to honour its configured session handler.
            $session_class = apply_filters('woocommerce_session_handler', 'WC_Session_Handler');
            WC()->session = new $session_class();
            WC()->session->init();
        }

        $nonce = '';
        if (isset($_POST['shipo_nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['shipo_nonce']));
        }

        if (!$this->verify_request_nonce($nonce)) {
            wp_send_json_error(array(
                'message' => __('Security check failed.', 'shipo'),
            ));
            exit;
        }

        $rate_id = isset($_POST['rate_id']) ? sanitize_text_field(wp_unslash($_POST['rate_id'])) : '';
        $rate    = $this->find_shipping_rate_for_blocks($rate_id);
        $intent  = $this->build_blocks_rate_intent($rate, $rate_id);

        // The frontend values are only a fallback for the very short window
        // in which WooCommerce has replaced the old session rates already.
        // Prefer metadata from the current WC rate whenever it is available.
        if ($intent['courier_slug'] === '' && isset($_POST['courier_slug'])) {
            $intent['courier_slug'] = sanitize_key(wp_unslash($_POST['courier_slug']));
        }
        if ($intent['delivery_recipient'] === '' && isset($_POST['delivery_recipient'])) {
            $intent['delivery_recipient'] = sanitize_key(wp_unslash($_POST['delivery_recipient']));
        }
        if ($intent['label'] === '' && isset($_POST['label'])) {
            $intent['label'] = sanitize_text_field(wp_unslash($_POST['label']));
        }

        WC()->session->set('shipo_intended_rate_id', $rate_id);
        WC()->session->set('shipo_intended_rate_intent', $intent);

        $transient_key = $this->get_shipo_transient_key();
        if ($transient_key) {
            $checkout_data = get_transient($transient_key);
            if (!is_array($checkout_data)) {
                $checkout_data = array();
            }
            $checkout_data['shipo_intended_rate_id'] = $rate_id;
            $checkout_data['shipo_intended_rate_intent'] = $intent;
            set_transient($transient_key, $checkout_data, 30 * MINUTE_IN_SECONDS);
        }

        if (method_exists(WC()->session, 'set_customer_session_cookie')) {
            WC()->session->set_customer_session_cookie(true);
        }
        if (method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }

        wp_send_json_success(array(
            'message' => __('Intended rate saved.', 'shipo'),
            'rate_id' => $rate_id,
            'intent'  => $intent,
        ));
    }

    /**
     * Build a stable Checkout Blocks rate identity from a WooCommerce rate.
     *
     * @param WC_Shipping_Rate|null $rate    Current rate, when available.
     * @param string                $rate_id Fallback rate id from Blocks.
     *
     * @return array<string, string>
     */
    private function build_blocks_rate_intent($rate, $rate_id) {
        $intent = array(
            'rate_id'            => (string) $rate_id,
            'courier_slug'       => '',
            'delivery_recipient' => '',
            'label'              => '',
        );

        if (!is_a($rate, 'WC_Shipping_Rate')) {
            return $intent;
        }

        $meta_data = $rate->get_meta_data();
        $intent['rate_id'] = (string) $rate->get_id();
        $intent['courier_slug'] = isset($meta_data['courier_slug'])
            ? sanitize_key($meta_data['courier_slug'])
            : '';
        $intent['delivery_recipient'] = isset($meta_data['delivery_recipient'])
            ? sanitize_key($meta_data['delivery_recipient'])
            : '';
        $intent['label'] = sanitize_text_field($rate->get_label());

        return $intent;
    }

    /**
     * Return meta data for a shipping rate from the current WC session.
     *
     * Used by Checkout Blocks, where the frontend label markup does not carry
     * the classic data attributes injected by woocommerce_cart_shipping_method_full_label.
     */
    public function get_shipping_rate_meta() {
        if (WC()->session === null) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook required to honour its configured session handler.
            $session_class = apply_filters('woocommerce_session_handler', 'WC_Session_Handler');
            WC()->session = new $session_class();
            WC()->session->init();
        }

        $nonce = '';
        if (isset($_POST['shipo_nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['shipo_nonce']));
        }

        if (!$this->verify_request_nonce($nonce)) {
            wp_send_json_error(array(
                'message' => __('Security check failed.', 'shipo'),
            ));
            exit;
        }

        $rate_id = isset($_POST['rate_id']) ? sanitize_text_field(wp_unslash($_POST['rate_id'])) : '';
        if ($rate_id === '') {
            wp_send_json_error(array(
                'message' => __('Invalid shipping rate.', 'shipo'),
            ));
            exit;
        }

        $rate = $this->find_shipping_rate_for_blocks($rate_id);

        if (!$rate) {
            wp_send_json_error(array(
                'message' => __('Shipping rate not found.', 'shipo'),
            ));
            exit;
        }

        $meta_data = $rate->get_meta_data();

        wp_send_json_success(array(
            'meta' => array(
                'delivery_recipient' => isset($meta_data['delivery_recipient']) ? sanitize_text_field($meta_data['delivery_recipient']) : '',
                'courier_slug' => isset($meta_data['courier_slug']) ? sanitize_text_field($meta_data['courier_slug']) : '',
                'rate_id' => $rate->get_id(),
            ),
        ));
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    /**
     * Resolve a shipping rate for Checkout Blocks across the available WC rate stores.
     *
     * Logged-in Blocks checkout can briefly expose a selected radio value that does not
     * match the raw session array key yet. Search the available rates by multiple IDs
     * instead of relying on a single exact key.
     *
     * @param string $requested_rate_id Requested rate id from Blocks.
     *
     * @return WC_Shipping_Rate|null
     */
    private function find_shipping_rate_for_blocks($requested_rate_id) {
        $requested_rate_id = sanitize_text_field($requested_rate_id);
        if ('' === $requested_rate_id) {
            return null;
        }

        $rates = array();

        if (WC()->session) {
            $package_zero = WC()->session->get('shipping_for_package_0');
            if (!empty($package_zero['rates']) && is_array($package_zero['rates'])) {
                $rates = array_merge($rates, $package_zero['rates']);
            }

            if (method_exists(WC()->session, 'get_session_data')) {
                $session_data = WC()->session->get_session_data();
                if (is_array($session_data)) {
                    foreach ($session_data as $key => $value) {
                        if (0 !== strpos((string) $key, 'shipping_for_package_')) {
                            continue;
                        }

                        if (!empty($value['rates']) && is_array($value['rates'])) {
                            $rates = array_merge($rates, $value['rates']);
                        }
                    }
                }
            }
        }

        $packages = WC()->shipping() ? WC()->shipping()->get_packages() : array();
        if (!empty($packages) && is_array($packages)) {
            foreach ($packages as $package) {
                if (!empty($package['rates']) && is_array($package['rates'])) {
                    $rates = array_merge($rates, $package['rates']);
                }
            }
        }

        foreach ($rates as $array_key => $rate) {
            if (!is_a($rate, 'WC_Shipping_Rate')) {
                continue;
            }

            $meta_data = $rate->get_meta_data();
            $candidate_ids = array_filter(array_unique(array(
                (string) $array_key,
                (string) $rate->get_id(),
                isset($meta_data['rate_id']) ? (string) $meta_data['rate_id'] : '',
            )));

            foreach ($candidate_ids as $candidate_id) {
                if ($this->shipping_rate_ids_match($requested_rate_id, $candidate_id)) {
                    return $rate;
                }
            }
        }

        return null;
    }

    /**
     * Compare Blocks and WC shipping rate ids, allowing for package prefixes.
     *
     * @param string $requested_rate_id Requested rate id.
     * @param string $candidate_rate_id Candidate rate id.
     *
     * @return bool
     */
    private function shipping_rate_ids_match($requested_rate_id, $candidate_rate_id) {
        $requested_rate_id = (string) $requested_rate_id;
        $candidate_rate_id = (string) $candidate_rate_id;

        if ('' === $requested_rate_id || '' === $candidate_rate_id) {
            return false;
        }

        if ($requested_rate_id === $candidate_rate_id) {
            return true;
        }

        $requested_variants = $this->get_shipping_rate_id_variants($requested_rate_id);
        $candidate_variants = $this->get_shipping_rate_id_variants($candidate_rate_id);

        foreach ($requested_variants as $requested_variant) {
            if (in_array($requested_variant, $candidate_variants, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate comparable shipping rate id variants.
     *
     * @param string $rate_id Rate id.
     *
     * @return array
     */
    private function get_shipping_rate_id_variants($rate_id) {
        $rate_id  = (string) $rate_id;
        $variants = array($rate_id);

        if (preg_match('/^\d+:(.+)$/', $rate_id, $matches)) {
            $variants[] = $matches[1];
        }

        if (preg_match('/^[a-z][a-z0-9_-]*:(.+)$/i', $rate_id, $matches)) {
            $variants[] = $matches[1];
        }

        $parts = explode(':', $rate_id);
        if (count($parts) > 2) {
            $variants[] = implode(':', array_slice($parts, -2));
        }
        if (count($parts) > 1) {
            $variants[] = end($parts);
        }

        return array_values(array_filter(array_unique($variants)));
    }

    /**
     * Build a transient key for storing Shipo checkout IDs.
     *
     * Uses the WC session customer_id which is consistent across requests
     * for both logged-in users (user ID) and guests (cookie-based hash).
     *
     * @return string|false Transient key, or false if unavailable.
     */
    private function get_shipo_transient_key() {
        // Try logged-in user first.
        $user_id = get_current_user_id();
        if ($user_id > 0) {
            return 'shipo_co_' . $user_id;
        }

        // For guests, derive key from the WC session cookie.
        if (WC()->session && method_exists(WC()->session, 'get_customer_id')) {
            $customer_id = WC()->session->get_customer_id();
            if (!empty($customer_id)) {
                return 'shipo_co_' . substr(md5($customer_id), 0, 20);
            }
        }

        return false;
    }

    /**
     * Updates or clears a customer meta value.
     *
     * @param WC_Customer $customer Customer object.
     * @param string      $meta_key Meta key.
     * @param string      $value    Meta value.
     *
     * @return void
     */
    private function set_customer_meta_value($customer, $meta_key, $value) {
        if (!is_a($customer, 'WC_Customer')) {
            return false;
        }

        $current = (string) $customer->get_meta($meta_key, true);

        if ('' === $value) {
            if ('' === $current) {
                return false;
            }
            $customer->delete_meta_data($meta_key);
            return true;
        }

        if ($current === (string) $value) {
            return false;
        }

        $customer->update_meta_data($meta_key, $value);
        return true;
    }

    /**
     * Get a previously stored checkout address value for the current request.
     *
     * @param string $scope billing|shipping.
     * @param string $field Address field suffix.
     *
     * @return string
     */
    private function get_stored_checkout_address_value($scope, $field) {
        if (!WC()->customer) {
            return '';
        }

        if ('shipo_city' === $field) {
            if (WC()->session && WC()->session->get('shipo_city')) {
                return sanitize_text_field(WC()->session->get('shipo_city'));
            }

            $city = WC()->customer->get_meta($scope . '_shipo_city', true);
            if ('' !== $city) {
                return sanitize_text_field($city);
            }

            $city = WC()->customer->get_meta('shipping_shipo_city', true);
            if ('' !== $city) {
                return sanitize_text_field($city);
            }

            $city = WC()->customer->get_meta('billing_shipo_city', true);
            return '' !== $city ? sanitize_text_field($city) : '';
        }

        if ('postcode' === $field) {
            if (WC()->session && WC()->session->get('shipo_postcode')) {
                return sanitize_text_field(WC()->session->get('shipo_postcode'));
            }

            $postcode = 'billing' === $scope ? WC()->customer->get_billing_postcode() : WC()->customer->get_shipping_postcode();
            if ('' !== $postcode) {
                return sanitize_text_field($postcode);
            }

            $postcode = WC()->customer->get_shipping_postcode();
            if ('' !== $postcode) {
                return sanitize_text_field($postcode);
            }

            $postcode = WC()->customer->get_billing_postcode();
            return '' !== $postcode ? sanitize_text_field($postcode) : '';
        }

        return '';
    }

    /**
     * Extract county from a Shipo city value formatted like "City, County".
     *
     * @param string $city City value.
     *
     * @return string
     */
    private function get_county_from_city($city) {
        if (false === strpos($city, ',')) {
            return 'bucuresti' === strtolower(remove_accents(trim((string) $city))) ? 'Bucuresti' : '';
        }

        $parts = explode(',', $city, 2);
        return isset($parts[1]) ? sanitize_text_field(trim($parts[1])) : '';
    }

    /**
     * Get the WooCommerce state field value for a county label when possible.
     *
     * @param string $county County label.
     *
     * @return string
     */
    private function get_state_value_from_county($county) {
        if ('' === $county || !WC()->countries) {
            return $county;
        }

        $country = WC()->customer ? WC()->customer->get_shipping_country() : '';
        if ('' === $country && WC()->customer) {
            $country = WC()->customer->get_billing_country();
        }
        if ('' === $country) {
            $country = 'RO';
        }

        $states = WC()->countries->get_states($country);
        if (empty($states) || !is_array($states)) {
            return $county;
        }

        foreach ($states as $state_code => $state_label) {
            if (0 === strcasecmp($county, $state_code) || 0 === strcasecmp($county, $state_label)) {
                return sanitize_text_field($state_code);
            }
        }

        return $county;
    }


    public function generate_awb() {

        // Checks nonce for security
        if (!isset($_POST['shipo_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['shipo_nonce'])), 'shipo_nonce_action')) {
            wp_send_json_error(array('message' => 'Security failed.'));
            return;
        }

        if (!isset($_POST['order_id']) || empty($_POST['order_id'])) {
            wp_send_json_error(array('message' => 'Order ID is not set.'));
            return;
        }

        $authorized_order = $this->get_authorized_admin_order(absint(wp_unslash($_POST['order_id'])));
        if (!$authorized_order) {
            return;
        }

        try {
            $shipo_order = new Shipo_Order($authorized_order[0]);
            $response = $shipo_order->generate_awb();

            add_settings_error(
                'shipo_notices',
                'shipo_success',
                $response['message'],
                'updated'
            );
    
            set_transient( 'shipo_admin_notices', get_settings_errors('shipo_notices'), 30 );

            wp_send_json_success(array(
                'message' => $response['message'], 
                'awb' => $response['awb'], 
                'should_refresh' => true,
                'settings_updated' => true,
                'data_to_request' => $response['data_to_request'], 
                'api_response' => $response['api_response']
            ));
        }
        catch(Exception $exception) {
            add_settings_error(
                'shipo_notices',
                'shipo_success',
                $exception->getMessage(),
                'error'
            );
    
            set_transient( 'shipo_admin_notices', get_settings_errors('shipo_notices'), 30 );

            wp_send_json_error(array(
                'message' => $exception->getMessage(),
                'should_refresh' => true,
                'settings_updated' => true,
            ));
        }
    
    }

    public function print_download_awb() {
        // Checks nonce for security
        if (!isset($_POST['shipo_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['shipo_nonce'])), 'shipo_nonce_action')) {
            wp_send_json_error(array('message' => 'Security failed.'));
        }

        if (!isset($_POST['order_id']) || empty($_POST['order_id'])) {
            wp_send_json_error(array('message' => 'Order ID is not set.'));
            return;
        }

        $authorized_order = $this->get_authorized_admin_order(absint(wp_unslash($_POST['order_id'])));
        if (!$authorized_order) {
            return;
        }
        $order = $authorized_order[1];

        if(isset($_POST['type']) && sanitize_text_field(wp_unslash($_POST['type'])) == 'download') {
            $order->update_meta_data('_shipping_shipo_awb_downloaded', true);
        }
        else {
            $order->update_meta_data('_shipping_shipo_awb_printed', true);
        }
        $order->save();

        wp_send_json_success(array('message' => 'AWB printed.'));
    }

    public function report_awb() {       
        
        // Checks nonce for security
        if (!isset($_POST['shipo_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['shipo_nonce'])), 'shipo_nonce_action')) {
            wp_send_json_error(array('message' => 'Security failed.'));
            return;
        }

        if (!isset($_POST['order_id']) || empty($_POST['order_id'])) {
            wp_send_json_error(array('message' => 'Order ID is not set.'));
            return;
        }
        
        $authorized_order = $this->get_authorized_admin_order(absint(wp_unslash($_POST['order_id'])));
        if (!$authorized_order) {
            return;
        }

        try {
            $shipo_order = new Shipo_Order($authorized_order[0]);

            $message = isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '';
            $response = $shipo_order->report_awb($message);

            add_settings_error(
                'shipo_notices',
                'shipo_success',
                $response['message'],
                'updated'
            );

            set_transient( 'shipo_admin_notices', get_settings_errors('shipo_notices'), 30 );

            wp_send_json_success(array(
                'message' => $response['message'], 
                'should_refresh' => true,
                'settings_updated' => true,
            ));
        }
        catch(Exception $exception) {

            add_settings_error(
                'shipo_notices',
                'shipo_success',
                $exception->getMessage(),
                'error'
            );

            set_transient( 'shipo_admin_notices', get_settings_errors('shipo_notices'), 30 );

            wp_send_json_error(array(
                'message' => $exception->getMessage(),
                'should_refresh' => true,
                'settings_updated' => true,
            ));
        }
    }
}
