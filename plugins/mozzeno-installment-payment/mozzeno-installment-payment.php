<?php
/**
 * Plugin Name: mozzeno - installment payment
 * Plugin URI: https://www.mozzeno.com
 * Description: Offer your customers flexible payment options with mozzeno. This plugin integrates mozzeno's split payment solution into your WooCommerce store, allowing shoppers to pay in multiple installments while you receive the full payment upfront.
 * Version: 1.0.0
 * Author: Laxmi Digital
 * Author URI: https://laxmi.digital/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: mozzeno-installment-payment
 * Domain Path: /languages
 * Requires at least: 6.2
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 9.0
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MOZZENO_VERSION', '1.0.0');

define('MOZZENO_PLUGIN_FILE', __FILE__);
define('MOZZENO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MOZZENO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MOZZENO_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main Mozzeno WooCommerce Plugin Class
 */
class Mozzeno_WooCommerce {
    
    /**
     * Single instance of the class
     *
     * @var Mozzeno_WooCommerce
     */
    protected static $instance = null;
    
    /**
     * Get single instance
     *
     * @return Mozzeno_WooCommerce
     */
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('plugins_loaded', array($this, 'check_woocommerce_and_init'), 10);
        add_action('before_woocommerce_init', array($this, 'declare_hpos_compatibility'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }

    /**
     * Check WooCommerce and initialize plugin
     */
    public function check_woocommerce_and_init() {
        if (!$this->is_woocommerce_active()) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            return;
        }
        
        // Initialize plugin
        $this->init();
    }
    
    /**
     * Declare HPOS compatibility
     */
    public function declare_hpos_compatibility() {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }
    
    /**
     * Check if WooCommerce is active
     *
     * @return bool
     */
    private function is_woocommerce_active() {
        if (class_exists('WooCommerce')) {
            return true;
        }

        $active_plugins = (array) get_option('active_plugins', array());
        
        if (in_array('woocommerce/woocommerce.php', $active_plugins)) {
            return true;
        }
        
        if (is_multisite()) {
            $active_plugins = (array) get_site_option('active_sitewide_plugins', array());
            if (isset($active_plugins['woocommerce/woocommerce.php'])) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * WooCommerce missing notice
     */
    public function woocommerce_missing_notice() {
        echo '<div class="error"><p><strong>' . 
             esc_html__('mozzeno payment gateway requires WooCommerce to be installed and active.', 'mozzeno-installment-payment') . 
             '</strong></p></div>';
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        $this->autoload_classes();

        if (is_admin()) {
            new Mozzeno_Admin();
        }

        add_filter('woocommerce_payment_gateways', array($this, 'add_gateway'));
        add_action('woocommerce_api_mozzeno_payment', array($this, 'handle_payment_redirect'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
    }
    
    /**
     * Autoload plugin classes
     */
    private function autoload_classes() {
        require_once MOZZENO_PLUGIN_DIR . 'includes/class-mozzeno-admin.php';

        $classes = array(
            'class-mozzeno-helper.php',
            'class-mozzeno-gateway.php',
            'class-mozzeno-widget.php',
            'class-mozzeno-webhook.php',
            'class-mozzeno-webhook-sender.php',
            'class-mozzeno-stock-manager.php',
            'class-mozzeno-order-status.php',
            'class-mozzeno-order-messages.php',
            'class-mozzeno-logger.php',
            'cron-stock-cleanup.php',
        );
        
        foreach ($classes as $class) {
            $file = MOZZENO_PLUGIN_DIR . 'includes/' . $class;
            if (file_exists($file)) {
                require_once $file;
            }
        }
    }
    
    /**
     * Add Mozzeno payment gateway to WooCommerce
     *
     * @param array $gateways
     * @return array
     */
    public function add_gateway($gateways) {
        if (class_exists('Mozzeno_Gateway')) {
            $gateways[] = 'Mozzeno_Gateway';
        }
        return $gateways;
    }
    
    /**
     * Handle payment redirect page
     */
    public function handle_payment_redirect() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WC-API return URL, not a form submission.
        $mozzeno_order_id = isset($_GET['order_id']) ? absint(wp_unslash($_GET['order_id'])) : 0;

        if (!$mozzeno_order_id) {
            wp_die(esc_html__('Invalid order', 'mozzeno-installment-payment'));
        }

        $mozzeno_order = wc_get_order($mozzeno_order_id);

        if (!$mozzeno_order) {
            wp_die(esc_html__('Order not found', 'mozzeno-installment-payment'));
        }

        $mozzeno_order_reference = $mozzeno_order->get_order_number();
        $mozzeno_total           = $mozzeno_order->get_total();
        $mozzeno_live_mode       = get_option('mozzeno_live_mode', '0');
        $mozzeno_test_mode       = $mozzeno_live_mode === '1' ? 0 : 1;
        $mozzeno_branch_id       = get_option('mozzeno_branch_id', '');
        $mozzeno_lang            = substr(get_locale(), 0, 2);
        $mozzeno_language        = in_array($mozzeno_lang, array('fr', 'nl', 'en'), true) ? $mozzeno_lang : 'fr';

        $mozzeno_return_url = add_query_arg(array('wc-api' => 'mozzeno_return', 'order_id' => $mozzeno_order_id, 'status' => 'success'), home_url('/'));
        $mozzeno_cancel_url = add_query_arg(array('wc-api' => 'mozzeno_return', 'order_id' => $mozzeno_order_id, 'status' => 'cancel'), home_url('/'));
        $mozzeno_error_url  = add_query_arg(array('wc-api' => 'mozzeno_return', 'order_id' => $mozzeno_order_id, 'status' => 'error'), home_url('/'));

        wp_enqueue_style('mozzeno-redirect', MOZZENO_PLUGIN_URL . 'public/css/payment-redirect.css', array(), MOZZENO_VERSION);
        wp_enqueue_script('mozzeno-redirect', MOZZENO_PLUGIN_URL . 'public/js/payment-redirect.js', array(), MOZZENO_VERSION, false);
        wp_localize_script('mozzeno-redirect', 'mozzenoRedirectData', array(
            'test'             => $mozzeno_test_mode,
            'branchId'         => $mozzeno_branch_id,
            'widgetMode'       => 5,
            'trigger'          => '#mozzeno-btn',
            'orderDescription' => sprintf(
                /* translators: 1: order reference, 2: site name */
                __('Order %1$s from %2$s', 'mozzeno-installment-payment'),
                $mozzeno_order_reference,
                get_bloginfo('name')
            ),
            'orderReference'   => $mozzeno_order_reference,
            'amount'           => number_format((float) $mozzeno_total, 2, '.', ''),
            'language'         => $mozzeno_language,
            'target'           => '_self',
            'firstName'        => $mozzeno_order->get_billing_first_name(),
            'lastName'         => $mozzeno_order->get_billing_last_name(),
            'email'            => $mozzeno_order->get_billing_email(),
            'returnUrl'        => $mozzeno_return_url,
            'cancelUrl'        => $mozzeno_cancel_url,
            'errorUrl'         => $mozzeno_error_url,
        ));

        include MOZZENO_PLUGIN_DIR . 'public/templates/payment-redirect.php';
        exit;
    }
    
    /**
     * Enqueue frontend assets
     */
    public function enqueue_frontend_assets() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading wc-api URL param to detect redirect page, not processing form data.
        $wc_api = isset($_GET['wc-api']) ? sanitize_key(wp_unslash($_GET['wc-api'])) : '';
        $is_mozzeno_redirect = ($wc_api === 'mozzeno_payment');

        $is_account_order = function_exists('is_account_page') && is_account_page()
            && function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('view-order');

        if (is_product() || is_cart() || is_checkout() || $is_mozzeno_redirect || $is_account_order) {
            wp_enqueue_style(
                'mozzeno-frontend',
                MOZZENO_PLUGIN_URL . 'public/css/frontend.css',
                array(),
                MOZZENO_VERSION
            );
            
            wp_enqueue_script(
                'mozzeno-frontend',
                MOZZENO_PLUGIN_URL . 'public/js/frontend.js',
                array('jquery'),
                MOZZENO_VERSION,
                true
            );

            wp_localize_script('mozzeno-frontend', 'mozzenoData', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('mozzeno_nonce'),
            ));
        }
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        $this->create_tables();
        $this->set_default_options();

        if (!wp_next_scheduled('mozzeno_cleanup_expired_stock')) {
            wp_schedule_event(time(), 'sixhours', 'mozzeno_cleanup_expired_stock');
        }
        
        if (!wp_next_scheduled('mozzeno_cleanup_old_logs')) {
            wp_schedule_event(time(), 'daily', 'mozzeno_cleanup_old_logs');
        }

        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        wp_clear_scheduled_hook('mozzeno_cleanup_expired_stock');
        wp_clear_scheduled_hook('mozzeno_cleanup_old_logs');
        flush_rewrite_rules();
    }
    
    /**
     * Create database tables
     */
    private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table_name = $wpdb->prefix . 'mozzeno_transaction';
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id_mozzeno_transaction bigint(20) NOT NULL AUTO_INCREMENT,
            id_cart bigint(20) NOT NULL,
            id_order bigint(20) DEFAULT NULL,
            id_customer bigint(20) NOT NULL,
            mozzeno_transaction_id varchar(255) DEFAULT NULL,
            mozzeno_application_id varchar(255) DEFAULT NULL,
            mozzeno_loan_id varchar(255) DEFAULT NULL,
            mozzeno_reference varchar(255) DEFAULT NULL,
            status varchar(50) NOT NULL DEFAULT 'pending',
            amount decimal(20,6) NOT NULL,
            currency_code varchar(3) NOT NULL,
            redirect_url text,
            return_url text,
            cancel_url text,
            error_url text,
            webhook_data text,
            api_response text,
            error_message text,
            last_webhook_event varchar(100) DEFAULT NULL,
            last_webhook_date datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (id_mozzeno_transaction),
            KEY idx_cart (id_cart),
            KEY idx_order (id_order),
            KEY idx_customer (id_customer),
            KEY idx_mozzeno_transaction_id (mozzeno_transaction_id),
            KEY idx_mozzeno_application_id (mozzeno_application_id),
            KEY idx_status (status),
            KEY idx_created (created_at)
        ) $charset_collate;";
        dbDelta($sql);

        $table_name = $wpdb->prefix . 'mozzeno_log';
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id_log bigint(20) NOT NULL AUTO_INCREMENT,
            level varchar(20) NOT NULL,
            message text NOT NULL,
            context text,
            id_transaction bigint(20) DEFAULT NULL,
            id_cart bigint(20) DEFAULT NULL,
            id_order bigint(20) DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id_log),
            KEY idx_level (level),
            KEY idx_transaction (id_transaction),
            KEY idx_created (created_at)
        ) $charset_collate;";
        dbDelta($sql);

        $table_name = $wpdb->prefix . 'mozzeno_stock_reservation';
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id_reservation bigint(20) NOT NULL AUTO_INCREMENT,
            id_order bigint(20) NOT NULL,
            product_id bigint(20) NOT NULL,
            product_attribute_id bigint(20) DEFAULT NULL,
            quantity int(11) NOT NULL,
            id_shop bigint(20) DEFAULT NULL,
            status enum('active','confirmed','released','expired') NOT NULL DEFAULT 'active',
            expiry_date datetime NOT NULL,
            release_reason varchar(100) DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (id_reservation),
            KEY idx_order (id_order),
            KEY idx_product (product_id),
            KEY idx_status (status),
            KEY idx_expiry (expiry_date),
            KEY idx_created (created_at)
        ) $charset_collate;";
        dbDelta($sql);
    }
    
    /**
     * Set default options
     */
    private function set_default_options() {
        $defaults = array(
            'mozzeno_live_mode' => '0',
            'mozzeno_payment_method_enabled' => '1',
            'mozzeno_product_widget_enabled' => '1',
            'mozzeno_basket_widget_enabled' => '1',
            'mozzeno_show_payment_info' => '1',
            'mozzeno_stock_reservation_hours' => '72',
            'mozzeno_auto_release_stock' => '1',
            'mozzeno_stock_release_statuses' => 'loan_application.cancelled,loan.declined,loan.cancelled',
            'mozzeno_shipment_notify_statuses' => array('processing'),
            'mozzeno_webhook_secret' => $this->generate_webhook_secret(),
            'mozzeno_min_amount' => '1250.00',
            'mozzeno_max_amount' => '50000.00',
        );
        
        foreach ($defaults as $key => $value) {
            if (get_option($key) === false) {
                add_option($key, $value);
            }
        }
    }
    
    /**
     * Generate webhook secret
     *
     * @return string
     */
    private function generate_webhook_secret() {
        return bin2hex(random_bytes(16));
    }
}

/**
 * Add custom cron schedule for 6 hours
 */
add_filter('cron_schedules', function($schedules) {
    $schedules['sixhours'] = array(
        'interval' => 6 * HOUR_IN_SECONDS,
        'display' => __('Every 6 Hours', 'mozzeno-installment-payment')
    );
    return $schedules;
});

/**
 * Initialize the plugin
 */
function mozzeno_woocommerce() {
    return Mozzeno_WooCommerce::instance();
}

mozzeno_woocommerce();
