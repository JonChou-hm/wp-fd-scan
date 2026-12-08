<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Manages CSS and JS
 */
class Shipo_Assets {
    /**
     * Constructor
     */
    public function __construct() {
        // Add hooks for loading resources
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_action('woocommerce_before_checkout_form', array($this, 'enqueue_classic_checkout_assets'));
        add_filter('render_block', array($this, 'enqueue_blocks_checkout_assets'), 10, 2);
        add_action('wp_footer', array($this, 'enqueue_checkout_assets_fallback'), 1);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
    }

    /**
     * Enhanced nonce generation with user info
     */
    public function get_nonce_data() {
        $user_id = get_current_user_id();
        $is_logged_in = is_user_logged_in();
        
        // Generate nonce
        $nonce = wp_create_nonce('shipo_nonce_action');
        
        return [
            'nonce' => $nonce,
            'nonce_name' => 'shipo_nonce',
            'user_id' => $user_id,
            'is_logged_in' => $is_logged_in ? 'yes' : 'no'
        ];
    }
    
    /**
     * Loads frontend styles and scripts
     */
    public function enqueue_frontend_assets() {
        // Load main styles
        wp_enqueue_style('shipo-style', SHIPO_PLUGIN_URL . 'assets/css/style.css', array(), SHIPO_PLUGIN_VERSION);
        
        // Load checkout scripts
        if (is_checkout()) {
            wp_enqueue_style('shipo-checkout', SHIPO_PLUGIN_URL . 'assets/css/checkout.css', array(), SHIPO_PLUGIN_VERSION);
            wp_enqueue_style('shipo-map', SHIPO_PLUGIN_URL . 'assets/css/map.css', array(), SHIPO_PLUGIN_VERSION);

            $localized_data = $this->get_checkout_script_data();
            $classic_script_file = SHIPO_PLUGIN_DIR . 'assets/js/checkout.js';
            $classic_script_version = file_exists($classic_script_file)
                ? (string) filemtime($classic_script_file)
                : SHIPO_PLUGIN_VERSION;
            $blocks_script_file = SHIPO_PLUGIN_DIR . 'assets/js/checkout-blocks.js';
            $blocks_script_version = file_exists($blocks_script_file)
                ? (string) filemtime($blocks_script_file)
                : SHIPO_PLUGIN_VERSION;

            // The actual checkout can come from an Elementor template instead
            // of the checkout page content. Register both scripts now and
            // enqueue the matching one when its form/block is rendered.
            wp_register_script('shipo-map-script', SHIPO_PLUGIN_URL . 'assets/js/map.js', array('jquery'), SHIPO_PLUGIN_VERSION, true);
            wp_register_script('shipo-checkout-script', SHIPO_PLUGIN_URL . 'assets/js/checkout.js', array('jquery', 'shipo-map-script'), $classic_script_version, true);
            wp_register_script('shipo-checkout-blocks-script', SHIPO_PLUGIN_URL . 'assets/js/checkout-blocks.js', array('jquery', 'shipo-map-script'), $blocks_script_version, true);

            wp_localize_script('shipo-checkout-script', 'shipoAjax', $localized_data);
            wp_localize_script('shipo-checkout-blocks-script', 'shipoAjax', $localized_data);
        }
    }

    /**
     * Enqueues assets when WooCommerce renders the classic checkout shortcode.
     */
    public function enqueue_classic_checkout_assets() {
        if (!is_checkout()) {
            return;
        }

        $this->enqueue_checkout_assets('classic');
    }

    /**
     * Enqueues assets when WordPress renders the Checkout Block.
     *
     * @param string $content Block markup.
     * @param array  $block   Parsed block data.
     * @return string
     */
    public function enqueue_blocks_checkout_assets($content, $block) {
        if (
            is_checkout() &&
            is_array($block) &&
            isset($block['blockName']) &&
            'woocommerce/checkout' === $block['blockName']
        ) {
            $this->enqueue_checkout_assets('blocks');
        }

        return $content;
    }

    /**
     * Falls back to the checkout page content when no checkout renderer
     * enqueued a script (for example, on older themes).
     */
    public function enqueue_checkout_assets_fallback() {
        if (
            !is_checkout() ||
            wp_script_is('shipo-checkout-script', 'enqueued') ||
            wp_script_is('shipo-checkout-blocks-script', 'enqueued')
        ) {
            return;
        }

        $this->enqueue_checkout_assets($this->get_checkout_context());
    }

    /**
     * Enqueues the scripts for one checkout renderer.
     *
     * @param string $checkout_context Checkout renderer context.
     */
    private function enqueue_checkout_assets($checkout_context) {
        if ('blocks' === $checkout_context) {
            // A render_block() call proves that the Checkout Block is the
            // active renderer. Prefer its enhancement script even when a
            // generic WooCommerce hook registered the classic one first.
            wp_dequeue_script('shipo-checkout-script');
            wp_enqueue_script('shipo-checkout-blocks-script');
            return;
        }

        // The classic shortcode is rendered by WooCommerce itself, so it is
        // more reliable than a Checkout Block found in page content.
        wp_dequeue_script('shipo-checkout-blocks-script');
        wp_enqueue_script('shipo-checkout-script');
    }
    
    /**
     * Loads admin styles and scripts
     */
    public function enqueue_admin_assets($hook) {
        wp_enqueue_style('shipo-map-style', SHIPO_PLUGIN_URL . 'assets/css/map.css', array(), SHIPO_PLUGIN_VERSION);
        wp_enqueue_style('shipo-admin-style', SHIPO_PLUGIN_URL . 'assets/css/admin.css', array(), SHIPO_PLUGIN_VERSION);
        
        wp_enqueue_script('shipo-map-script', SHIPO_PLUGIN_URL . 'assets/js/map.js', array('jquery'), SHIPO_PLUGIN_VERSION, true);
        wp_enqueue_script('shipo-admin-script', SHIPO_PLUGIN_URL . 'assets/js/admin.js', array('jquery'), SHIPO_PLUGIN_VERSION, true);

        wp_localize_script('shipo-admin-script', 'shipoAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('shipo_nonce_action'),
            'i18n' => array(
                'request_error' => __('An error occurred:', 'shipo'),
                'print' => __('Print', 'shipo'),
                'printed' => __('Printed', 'shipo'),
                'download' => __('Download', 'shipo'),
                'downloaded' => __('Downloaded', 'shipo'),
            ),
        ));
    }

    /**
     * Returns the current checkout rendering mode.
     *
     * @return string
     */
    private function get_checkout_context() {
        global $post;

        if (!is_a($post, 'WP_Post')) {
            return 'classic';
        }

        // A legacy checkout shortcode must take precedence. `has_block()` is a
        // non-strict text check and can report a Checkout block even when the
        // page is rendering the classic checkout form.
        if (function_exists('has_shortcode') && has_shortcode($post->post_content, 'woocommerce_checkout')) {
            return 'classic';
        }

        // Parse the content so only a real Checkout block selects the Blocks
        // checkout assets. This avoids false positives from `has_block()`.
        if (function_exists('parse_blocks')) {
            $blocks = parse_blocks($post->post_content);

            if ($this->contains_checkout_block($blocks)) {
                return 'blocks';
            }
        }

        return 'classic';
    }

    /**
     * Checks parsed blocks, including nested blocks, for the Checkout block.
     *
     * @param array $blocks Parsed blocks.
     * @return bool
     */
    private function contains_checkout_block($blocks) {
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }

            if (isset($block['blockName']) && 'woocommerce/checkout' === $block['blockName']) {
                return true;
            }

            if (!empty($block['innerBlocks']) && $this->contains_checkout_block($block['innerBlocks'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Shared localized checkout script data.
     *
     * @return array
     */
    private function get_checkout_script_data() {
        $nonce_data = $this->get_nonce_data();
        $customer = function_exists('WC') ? WC()->customer : null;
        $session  = function_exists('WC') ? WC()->session : null;
        $shipping_rates = $this->get_checkout_shipping_rates_meta();
        $ro_states = array();

        if (function_exists('WC') && WC()->countries) {
            $ro_states = WC()->countries->get_states('RO');
        }

        $billing_city = '';
        $billing_coord = '';
        $shipping_city = '';
        $shipping_coord = '';

        if (is_a($customer, 'WC_Customer')) {
            $billing_city = (string) $customer->get_meta('billing_shipo_city', true);
            $billing_coord = (string) $customer->get_meta('billing_shipo_coord', true);
            $shipping_city = (string) $customer->get_meta('shipping_shipo_city', true);
            $shipping_coord = (string) $customer->get_meta('shipping_shipo_coord', true);
        }

        // Hydrate any locker data the customer already picked so the JS can
        // restore the UI on page load (and clear it if the rate has changed).
        $locker_data      = '';
        $locker_system_id = '';
        $locker_rate_id   = '';
        $declared_value   = Shipo_Insurance::get_session_declared_value();
        $declared_value   = false !== $declared_value ? $declared_value : '';

        if ($session) {
            $locker_data      = (string) $session->get('shipo_locker_data_json', '');
            $locker_system_id = (string) $session->get('shipo_locker_system_id', '');
            $locker_rate_id   = (string) $session->get('shipo_locker_rate_id', '');
        }

        if (is_a($customer, 'WC_Customer')) {
            if ('' === $locker_data) {
                $locker_data = (string) $customer->get_meta('shipo_locker_data_json', true);
            }
            if ('' === $locker_system_id) {
                $locker_system_id = (string) $customer->get_meta('shipo_locker_system_id', true);
            }
            if ('' === $locker_rate_id) {
                $locker_rate_id = (string) $customer->get_meta('shipo_locker_rate_id', true);
            }
        }

        return array(
            'ajaxurl'      => admin_url('admin-ajax.php'),
            'resturl'      => untrailingslashit(rest_url('shipo/v1')),
            'localities_url' => add_query_arg('ver', Shipo_Localities::get_catalog_version(), Shipo_Localities::get_catalog_url()),
            'nonce'        => $nonce_data['nonce'],
            'rest_nonce'   => wp_create_nonce('wp_rest'),
            'nonce_name'   => $nonce_data['nonce_name'],
            'user_id'      => get_current_user_id(),
            'is_logged_in' => is_user_logged_in() ? 'yes' : 'no',
            'shipping_rates' => $shipping_rates,
            'ro_states'      => $ro_states,
            'checkout_state' => array(
                'billing' => array(
                    'city' => $billing_city,
                    'coord' => $billing_coord,
                ),
                'shipping' => array(
                    'city' => $shipping_city,
                    'coord' => $shipping_coord,
                ),
                'locker' => array(
                    'data'      => $locker_data,
                    'system_id' => $locker_system_id,
                    'rate_id'   => $locker_rate_id,
                ),
                'declared_value'         => $declared_value,
                'declared_value_default' => Shipo_Insurance::DEFAULT_DECLARED_VALUE,
            ),
            'i18n'         => array(
                'loading'                => __('Loading...', 'shipo'),
                'loading_localities'     => __('Loading localities...', 'shipo'),
                'no_suggestions'         => __('No suggestions found.', 'shipo'),
                'select_county'          => __('Select county', 'shipo'),
                'select_locality'        => __('Select locality', 'shipo'),
                'select_county_first'    => __('Select county first', 'shipo'),
                'localities_unavailable' => __('Localities could not be loaded. Please refresh the page.', 'shipo'),
                'county'                 => __('County', 'shipo'),
                'locality'               => __('Locality', 'shipo'),
                'blocks_locality'        => __('Localitate', 'shipo'),
                'blocks_select_county'   => __('Selectează județul', 'shipo'),
                'blocks_select_locality' => __('Selectează localitatea', 'shipo'),
                'blocks_select_county_first' => __('Selectează mai întâi județul', 'shipo'),
                'blocks_select_sector'   => __('Selectează un sector', 'shipo'),
                'blocks_no_localities'   => __('Nu există localități disponibile pentru acest județ.', 'shipo'),
                'request_error'          => __('An error occurred:', 'shipo'),
                'select_locker'          => __('Select a locker', 'shipo'),
                'selected_dropoff_point' => __('Selected drop-off point:', 'shipo'),
                'address'                => __('Address:', 'shipo'),
                'select_another_locker'  => __('Select another locker', 'shipo'),
                'declared_value_required' => __('Declared value is required for Romanian Post COD deliveries.', 'shipo'),
                'declared_value_invalid'  => __('Declared value must be a valid monetary amount in RON.', 'shipo'),
                'declared_value_minimum'  => __('Declared value must be at least 20 RON.', 'shipo'),
            ),
        );
    }

    /**
     * Collect current checkout shipping rate metadata for Blocks.
     *
     * @return array
     */
    private function get_checkout_shipping_rates_meta() {
        if (!function_exists('WC') || !WC()->session) {
            return array();
        }

        $rates = array();
        $session_data = array();

        $package_zero = WC()->session->get('shipping_for_package_0');
        if (!empty($package_zero['rates']) && is_array($package_zero['rates'])) {
            $session_data = array_merge($session_data, $package_zero['rates']);
        }

        if (method_exists(WC()->session, 'get_session_data')) {
            $all_session_data = WC()->session->get_session_data();
            if (is_array($all_session_data)) {
                foreach ($all_session_data as $key => $value) {
                    if (0 !== strpos((string) $key, 'shipping_for_package_')) {
                        continue;
                    }

                    if (!empty($value['rates']) && is_array($value['rates'])) {
                        $session_data = array_merge($session_data, $value['rates']);
                    }
                }
            }
        }

        foreach ($session_data as $array_key => $rate) {
            if (!is_a($rate, 'WC_Shipping_Rate')) {
                continue;
            }

            $meta_data = $rate->get_meta_data();
            $rates[] = array(
                'key' => (string) $array_key,
                'id' => (string) $rate->get_id(),
                'label' => (string) $rate->get_label(),
                'rate_id' => isset($meta_data['rate_id']) ? (string) $meta_data['rate_id'] : '',
                'delivery_recipient' => isset($meta_data['delivery_recipient']) ? (string) $meta_data['delivery_recipient'] : '',
                'courier_slug' => isset($meta_data['courier_slug']) ? (string) $meta_data['courier_slug'] : '',
            );
        }

        return $rates;
    }
}
