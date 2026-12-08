<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Core
{
    public static $main_file_path = WP_PLUGIN_DIR . '/' . PASTS_EXPRESS_BASENAME;

    public static function init()
    {
        self::load_classes();
        self::load_init_hooks();
        Pasts_Express_Cronjob::init();

        if (self::is_woocommerce_active()) {
            self::load_launch_hooks();
        }
    }

    private static function is_woocommerce_active()
    {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active('woocommerce/woocommerce.php');
    }

    public static function pasts_express_declare_compatibility()
    {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', self::$main_file_path);
        }
    }

    public static function get_configs($section_name = false)
    {
        $default_configs = self::default_configs();
        $configs = $default_configs;

        if (function_exists('pasts_express_configs')) {
            foreach (pasts_express_configs() as $key => $values) {
                if (is_array($values)) {
                    if (!isset($configs[$key])) {
                        $configs[$key] = array();
                    }
                    $configs[$key] = array_merge($configs[$key], $values);
                } else {
                    $configs[$key] = $values;
                }
            }
        }

        if ($section_name && isset($configs[$section_name])) {
            $configs = $configs[$section_name];
        }

        return $configs;
    }

    public static function get_settings()
    {
        return get_option('woocommerce_post_settings');
    }

    /**
     * Return the checkout label for a parcel terminal or customer service
     * location selector. A non-empty custom value from the plugin settings
     * takes precedence over the translated default.
     *
     * @param string $shipping_method_id Shipping method ID (post_pt or post_po).
     * @param string $fallback Optional context-specific default label.
     * @return string
     */
    public static function get_checkout_location_label($shipping_method_id, $fallback = '')
    {
        $setting_keys = array(
            'post_pt' => 'checkout_label_pt',
            'post_po' => 'checkout_label_po',
        );
        $default_labels = array(
            'post_pt' => __('Parcel terminal', 'pasts-expresspasts'),
            'post_po' => __('Post Customer Service Location', 'pasts-expresspasts'),
        );

        if (!isset($setting_keys[$shipping_method_id])) {
            return is_string($fallback) ? $fallback : '';
        }

        if (!is_string($fallback) || trim($fallback) === '') {
            $fallback = $default_labels[$shipping_method_id];
        }

        $settings = self::get_settings();
        $setting_key = $setting_keys[$shipping_method_id];

        if (!is_array($settings) || !isset($settings[$setting_key]) || !is_scalar($settings[$setting_key])) {
            return $fallback;
        }

        $custom_label = sanitize_text_field((string) $settings[$setting_key]);

        return trim($custom_label) !== '' ? $custom_label : $fallback;
    }

    public static function add_required_directories()
    {
        $directories = array('debug', 'cron', 'boxsize', 'terminals');
        foreach ($directories as $dir) {
            Pasts_Express_Uploads_Files::ensure_directory($dir);
        }
    }

    public static function get_overrides_dir($get_url = false)
    {
        $directory = '/post/';
        if ($get_url) {
            return get_template_directory_uri() . $directory;
        }

        return get_template_directory() . $directory;
    }

    public static function pasts_express_load_front_scripts()
    {
        $folder_css = '/assets/css/';
        $folder_js = '/assets/js/';

        if (is_cart() || is_checkout()) {
            wp_enqueue_script('pasts_express_post_helper', plugins_url($folder_js . 'pasts-express-helper.js', self::$main_file_path), array('jquery'), PASTS_EXPRESS_VERSION, true);
            wp_enqueue_script('pasts_express_post', plugins_url($folder_js . 'pasts-express.js', self::$main_file_path), array('jquery'), PASTS_EXPRESS_VERSION, true);
            wp_enqueue_script('pasts_express_postlt', plugins_url($folder_js . 'pasts-express-lt.js', self::$main_file_path), array('jquery'), PASTS_EXPRESS_VERSION, true);
            wp_enqueue_style('post', plugins_url($folder_css . 'pasts-express.css?v=2', self::$main_file_path), array(), PASTS_EXPRESS_VERSION);

            if (file_exists(PASTS_EXPRESS_DIR . $folder_css . 'custom.css?v=2')) { //Allow custom CSS file which not include in plugin by default
                wp_enqueue_style('post-custom', plugins_url($folder_css . 'custom.css?v=2', self::$main_file_path), array(), PASTS_EXPRESS_VERSION);
            }
            if (file_exists(self::get_overrides_dir() . 'assets/css/front.css')) { //Allow custom CSS file from theme
                wp_enqueue_style('post-theme-front', self::get_overrides_dir(true) . 'css/front.css?v=2', array(), PASTS_EXPRESS_VERSION);
            }

            wp_localize_script('pasts_express_post', 'pasts_express_checkout_data', array(
                'ajax_url'                => admin_url('admin-ajax.php'),
                'terminal_nonce'          => wp_create_nonce('pasts_express_terminal_session_nonce'),
                'post_plugin_url'         => PASTS_EXPRESS_URL,
                'text_select_terminal'    => __('Select terminal', 'pasts-expresspasts'),
                'text_select_post'        => __('Select Post Customer Service Locations', 'pasts-expresspasts'),
                'text_search_placeholder' => __('Enter postcode', 'pasts-expresspasts'),
                'not_found'               => __('Place not found', 'pasts-expresspasts'),
                'text_enter_address'      => __('Enter postcode/address', 'pasts-expresspasts'),
                'text_show_more'          => __('Show more', 'pasts-expresspasts'),
            ));
        }
    }

    public static function pasts_express_load_admin_settings_scripts($hook)
    {
        $folder_css = '/assets/css/';
        $folder_js = '/assets/js/';
        $section_input = filter_input(INPUT_GET, 'section', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $section = is_string($section_input) ? sanitize_text_field($section_input) : '';

        if ($hook == 'woocommerce_page_wc-settings' && $section === 'pasts-expresspasts') {
            wp_enqueue_style('post_admin_settings', plugins_url($folder_css . 'pasts-express-admin-settings.css?v=2', self::$main_file_path), array(), PASTS_EXPRESS_VERSION);
            wp_enqueue_script('pasts_express_post_admin_settings', plugins_url($folder_js . 'pasts-express-admin-settings.js', self::$main_file_path), array('jquery'), PASTS_EXPRESS_VERSION, true);
        }
    }

    public static function pasts_express_add_asyncdefer_by_handle($tag, $handle)
    {
        if (strpos($handle, 'async') !== false) {
            $tag = str_replace('<script ', '<script async ', $tag);
        }
        if (strpos($handle, 'defer') !== false) {
            $tag = str_replace('<script ', '<script defer ', $tag);
        }

        return $tag;
    }

    public static function pasts_express_init_shipping_method()
    {
        require_once PASTS_EXPRESS_DIR . 'core/class-shipping-method-helper.php';
        include PASTS_EXPRESS_DIR . 'core/class-shipping-method.php';
        Pasts_Express_Terminals::check_terminals_json_file();
    }

    public static function pasts_express_add_shipping_method($methods)
    {
        $methods['pasts-expresspasts'] = 'Pasts_Express_Shipping_Method';
        return $methods;
    }

    public static function pasts_express_settings_link($links)
    {
        array_unshift($links, '<a href="' . admin_url('admin.php?page=wc-settings&tab=shipping&section=pasts-expresspasts') . '">' . __('Settings', 'pasts-expresspasts') . '</a>');
        return $links;
    }

    public static function pasts_express_admin_notices()
    {
        $session_notices = array();
        $user_id = get_current_user_id();
        if ($user_id > 0) {
            $session_notices = get_transient('pasts_express_notices_' . $user_id);
            if (!is_array($session_notices)) {
                $session_notices = array();
            }
        }

        if (!empty($session_notices)) {
            foreach ($session_notices as $notice) {
                $notice_type = isset($notice['type']) ? sanitize_text_field((string) $notice['type']) : '';
                $notice_msg = isset($notice['msg']) ? wp_kses_post((string) $notice['msg']) : '';
                $notice_classes = array_map(
                    'sanitize_html_class',
                    preg_split('/\s+/', $notice_type, -1, PREG_SPLIT_NO_EMPTY)
                );
                echo '<div class="' . esc_attr(implode(' ', $notice_classes)) . '"><p>' . wp_kses_post($notice_msg) . '</p></div>';
            }
            delete_transient('pasts_express_notices_' . $user_id);
        }
    }

    public static function add_to_footer()
    {
        if (is_cart() || is_checkout()) {
            echo wp_kses_post(Pasts_Express_Terminals::terminals_modal());
        }
    }

    private static function load_classes()
    {
        $core_dir = PASTS_EXPRESS_DIR . 'core/';
        require_once $core_dir . 'class-migrations.php';
        require_once $core_dir . 'class-debug.php';
        require_once $core_dir . 'class-helper.php';
        require_once $core_dir . 'class-emails.php';
        require_once $core_dir . 'class-uploads.php';
        require_once $core_dir . 'class-labels.php';
        require_once $core_dir . 'class-api.php';
        require_once $core_dir . 'class-admin-html.php';
        require_once $core_dir . 'class-packer.php';
        require_once $core_dir . 'class-cronjob.php';
        require_once $core_dir . 'class-terminals.php';
        require_once $core_dir . 'class-manifest.php';
        require_once $core_dir . 'class-order.php';
        require_once $core_dir . 'class-frontend.php';
    }

    private static function default_configs()
    {
        return array(
            'settings_key'    => 'woocommerce_post_settings',
            'shipping_sets'   => array(),
            'shipping_params' => array(),
            'method_params'   => array(),
            'locations'       => array(),
            'update'          => array(),
            'text_variables'  => array(),
            'debug'           => array(
                'delete_after' => 30,
            ),
            'meta_keys'       => array(
                'method'        => '_pasts_express_method',
                'barcode'       => '_pasts_express_barcode',
                'error'         => '_pasts_express_error',
                'manifest_date' => '_pasts_express_manifest_date',
                'terminal_id'   => '_pasts_express_terminal_id',
                'box_size'      => '_pasts_express_terminal_box_size',
            ),
        );
    }

    /**
     * Include the dependencies needed to instantiate the block.
     */
    public static function pasts_express_initialize_post_terminals()
    {
        $blocks_dir = PASTS_EXPRESS_DIR . 'core/checkout-blocks/';
        require_once $blocks_dir . 'pasts-express-terminals-extend-store-endpoint.php';
        require_once $blocks_dir . 'pasts-express-terminals-extend-woo-core.php';
        require_once $blocks_dir . 'pasts-express-terminals-blocks-integration.php';

        // Initialize our store endpoint extension when WC Blocks is loaded.
        Pasts_Express_Terminals_Extend_Store_Endpoint::init();

        // Add hooks relevant to extending the Woo core experience.
        $extend_core = new Pasts_Express_Terminals_Extend_Woo_Core();
        $extend_core->init();

        add_action(
            'woocommerce_blocks_checkout_block_registration',
            function ($integration_registry) {
                $integration_registry->register(new Pasts_Express_Terminals_Blocks_Integration());
            }
        );
    }

    /**
     * Registers the slug as a block category with WordPress.
     *
     * @param array $categories Existing block categories.
     * @return array
     */
    public static function pasts_express_register_post_terminals_block_category($categories)
    {
        return array_merge(
            $categories,
            array(
                array(
                    'slug'  => 'post',
                    'title' => __('Latvia Post checkout blocks', 'pasts-expresspasts'),
                ),
            )
        );
    }

    private static function load_init_hooks()
    {
        add_action('admin_init', 'Pasts_Express_Migrations::maybe_migrate');
        add_action('before_woocommerce_init', 'Pasts_Express_Core::pasts_express_declare_compatibility');
        add_action('woocommerce_shipping_init', 'Pasts_Express_Core::pasts_express_init_shipping_method');
        add_action('admin_notices', 'Pasts_Express_Core::pasts_express_admin_notices');

        add_filter('plugin_action_links_' . PASTS_EXPRESS_BASENAME, 'Pasts_Express_Core::pasts_express_settings_link');
    }

    public static function pasts_express_get_terminals_data(WP_REST_Request $request)
    {
        $method = $request->get_param('rate_id');
        $country = $request->get_param('country');

        if (empty($method)) {
            return new WP_REST_Response(false);
        }

        if (empty($country)) {
            $country = 'LV';
        }

        $country = mb_strtoupper(sanitize_text_field((string)$country));
        if (!in_array($country, array('LV', 'LT', 'EE'), true)) {
            $country = 'LV';
        }

        $method = mb_strtolower($method);
        if ($method == 'post_pt') {
            $method = 'terminals';
        } else if ($method == 'post_po') {
            $method = 'post';
        }

        $country = mb_strtoupper($country);

        return new WP_REST_Response(
            Pasts_Express_Terminals::get_terminals_list_single($country, $method)
        );
    }

    public static function pasts_express_get_terminals_arguments()
    {
        $args = array();
        $args['rate_id'] = array(
            'description' => esc_html__('The rate_id parameter is used to specify the shipping method code', 'pasts-expresspasts'),
            'type'        => 'string',
            'enum'        => array('POST_PT', 'POST_PO', 'post_pt', 'post_po'),
        );
        $args['country'] = array(
            'description'       => esc_html__('The country parameter is used to specify the shipping country', 'pasts-expresspasts'),
            'type'              => 'string',
            'default'           => 'LV',
            'sanitize_callback' => 'sanitize_text_field',
        );
        return $args;
    }

    public static function pasts_express_set_box_size_permissions(WP_REST_Request $request)
    {
        if (!current_user_can('edit_shop_orders')) {
            return false;
        }

        $nonce = $request->get_header('X-WP-Nonce');
        if (empty($nonce)) {
            $nonce = $request->get_param('_wpnonce');
        }
        $nonce = sanitize_text_field((string)$nonce);
        return wp_verify_nonce($nonce, 'wp_rest') !== false;
    }

    /**
     * This function is where we register our routes for our endpoint.
     */
    public static function pasts_express_register_routes()
    {
        register_rest_route('pasts-express/v1','/terminals', array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'Pasts_Express_Core::pasts_express_get_terminals_data',
            'args'                => self::pasts_express_get_terminals_arguments(),
            'permission_callback' => '__return_true',
        ));

        register_rest_route('pasts-express/v1','/set-box-size', array(
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => 'Pasts_Express_Order::pasts_express_set_box_size',
            'permission_callback' => 'Pasts_Express_Core::pasts_express_set_box_size_permissions',
        ));
    }

    private static function load_launch_hooks()
    {
        add_action('rest_api_init', 'Pasts_Express_Core::pasts_express_register_routes');
        add_action('wp_enqueue_scripts', 'Pasts_Express_Core::pasts_express_load_front_scripts', 99);
        add_action('pasts_express_admin_manifest_head', 'Pasts_Express_Manifest::pasts_express_load_admin_scripts');
        add_action('admin_enqueue_scripts', 'Pasts_Express_Core::pasts_express_load_admin_settings_scripts');
        add_action('admin_enqueue_scripts', 'Pasts_Express_Order::pasts_express_load_admin_scripts');
        add_action('wp_ajax_nopriv_pasts_express_add_terminal_to_session', 'Pasts_Express_Terminals::pasts_express_add_terminal_to_session');
        add_action('wp_ajax_pasts_express_add_terminal_to_session', 'Pasts_Express_Terminals::pasts_express_add_terminal_to_session');
        add_action('wp_ajax_pasts_express_terminals_json', 'Pasts_Express_Terminals::pasts_express_get_terminals_json');
        add_action('wp_ajax_nopriv_pasts_express_terminals_json', 'Pasts_Express_Terminals::pasts_express_get_terminals_json');
        add_action('admin_menu', 'Pasts_Express_Manifest::pasts_express_register_menu_pages');
        add_action('woocommerce_after_shipping_rate', 'Pasts_Express_Order::pasts_express_after_rate_description', 20, 2);
        add_action('woocommerce_review_order_after_shipping', 'Pasts_Express_Order::pasts_express_after_shipping_methods_terminal_field');
        add_action('woocommerce_cart_totals_after_shipping', 'Pasts_Express_Order::pasts_express_after_shipping_methods_terminal_field');
        add_action('woocommerce_checkout_update_order_meta', 'Pasts_Express_Order::pasts_express_add_terminal_id_to_order');
        add_action('woocommerce_checkout_update_order_meta', 'Pasts_Express_Order::pasts_express_add_cart_weight');
        add_action('woocommerce_review_order_before_cart_contents', 'Pasts_Express_Order::pasts_express_validate_order');
        add_action('woocommerce_after_checkout_validation', 'Pasts_Express_Order::pasts_express_validate_order');
        add_action('woocommerce_order_details_after_order_table', 'Pasts_Express_Order::pasts_express_show_selected_terminal');
        add_action('woocommerce_email_after_order_table', 'Pasts_Express_Order::pasts_express_show_selected_terminal');
        add_action('wp_ajax_pasts_express_generate_label', 'Pasts_Express_Order::pasts_express_generate_label');
        add_action('woocommerce_admin_order_data_after_shipping_address', 'Pasts_Express_Order::pasts_express_admin_order_display', 10, 2);
        add_action('save_post', 'Pasts_Express_Order::pasts_express_admin_order_save_post');
        add_action('woocommerce_process_shop_order_meta', 'Pasts_Express_Order::pasts_express_admin_order_save');
        add_action('woocommerce_checkout_process', 'Pasts_Express_Order::pasts_express_checkout_validate_terminal');
        add_action('woocommerce_blocks_loaded', 'Pasts_Express_Core::pasts_express_initialize_post_terminals');
        add_action('block_categories_all', 'Pasts_Express_Core::pasts_express_register_post_terminals_block_category', 10, 2);
        add_action('woocommerce_new_order', 'Pasts_Express_Order::pasts_express_add_order_note', 10, 2);

        add_filter('script_loader_tag', 'Pasts_Express_Core::pasts_express_add_asyncdefer_by_handle', 10, 2);
        add_filter('woocommerce_shipping_methods', 'Pasts_Express_Core::pasts_express_add_shipping_method');
        add_filter('admin_post_pasts_express_call_courier', 'Pasts_Express_Labels::pasts_express_call_courier_actions');
        add_filter('woocommerce_order_data_store_cpt_get_orders_query', 'Pasts_Express_Manifest::pasts_express_handle_custom_query_var', 10, 2);
        add_filter('woocommerce_admin_order_preview_get_order_details', 'Pasts_Express_Order::pasts_express_admin_order_add_custom_meta_data', 10, 2);
        add_filter('bulk_actions-edit-shop_order', 'Pasts_Express_Order::pasts_express_bulk_actions', 20);
        add_filter('handle_bulk_actions-edit-shop_order', 'Pasts_Express_Order::pasts_express_handle_bulk_actions', 20, 3);
        add_filter('admin_post_pasts_express_labels', 'Pasts_Express_Order::pasts_express_label_actions', 20, 3);
        add_filter('admin_post_pasts_express_manifest', 'Pasts_Express_Order::pasts_express_manifest_actions', 20, 3);
        add_filter('woocommerce_cart_shipping_method_full_label', 'Pasts_Express_Frontend::pasts_express_add_logo_to_method', 10, 2);
        add_filter('woocommerce_package_rates', 'Pasts_Express_Order::pasts_express_restrict_shipping_methods_by_cats');
        add_filter('woocommerce_package_rates', 'Pasts_Express_Frontend::pasts_express_change_methods_position', 99, 2);
    }
}
