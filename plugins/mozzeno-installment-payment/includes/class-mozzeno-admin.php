<?php
/**
 * Mozzeno Admin Class
 * Handles admin interface and settings
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_order_warning_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_menu_icon_style'));
        add_action('wp_ajax_mozzeno_regenerate_webhook_secret', array($this, 'ajax_regenerate_webhook_secret'));
        add_action('wp_ajax_mozzeno_test_cron', array($this, 'ajax_test_cron'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('mozzeno Settings', 'mozzeno-installment-payment'),
            __('mozzeno', 'mozzeno-installment-payment'),
            'manage_woocommerce',
            'mozzeno-settings',
            array($this, 'render_settings_page'),
            MOZZENO_PLUGIN_URL . 'assets/logo.png',
            56
        );

        add_submenu_page(
            'mozzeno-settings',
            __('Settings', 'mozzeno-installment-payment'),
            __('Settings', 'mozzeno-installment-payment'),
            'manage_woocommerce',
            'mozzeno-settings',
            array($this, 'render_settings_page')
        );
        
        add_submenu_page(
            'mozzeno-settings',
            __('Logs', 'mozzeno-installment-payment'),
            __('Logs', 'mozzeno-installment-payment'),
            'manage_woocommerce',
            'mozzeno-logs',
            array($this, 'render_logs_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        // General settings
        register_setting('mozzeno_general_settings', 'mozzeno_branch_id', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ));
        
        register_setting('mozzeno_general_settings', 'mozzeno_webhook_secret', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ));
        
        register_setting('mozzeno_general_settings', 'mozzeno_live_mode', array(
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => 'rest_sanitize_boolean',
        ));

        register_setting('mozzeno_general_settings', 'mozzeno_payment_method_enabled', array(
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean',
        ));

        register_setting('mozzeno_general_settings', 'mozzeno_product_widget_enabled', array(
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean',
        ));

        register_setting('mozzeno_general_settings', 'mozzeno_basket_widget_enabled', array(
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean',
        ));

        register_setting('mozzeno_general_settings', 'mozzeno_show_payment_info', array(
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean',
        ));

        register_setting('mozzeno_general_settings', 'mozzeno_shipment_notify_statuses', array(
            'type' => 'array',
            'default' => array('processing'),
            'sanitize_callback' => array($this, 'sanitize_shipment_notify_statuses'),
        ));
        
        // Keep default eligible amounts in database and prevent editing via backoffice form.
        if (get_option('mozzeno_min_amount') === false) {
            add_option('mozzeno_min_amount', '1250.00');
        }
        if (get_option('mozzeno_max_amount') === false) {
            add_option('mozzeno_max_amount', '50000.00');
        }
        
        // Advanced settings
        register_setting('mozzeno_advanced_settings', 'mozzeno_excluded_categories', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_comma_separated_ids'),
        ));
        
        register_setting('mozzeno_advanced_settings', 'mozzeno_allowed_countries', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_comma_separated_codes'),
        ));
        
        register_setting('mozzeno_advanced_settings', 'mozzeno_stock_reservation_hours', array(
            'type' => 'integer',
            'default' => 72,
            'sanitize_callback' => 'absint',
        ));
        
        register_setting('mozzeno_advanced_settings', 'mozzeno_auto_release_stock', array(
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean',
        ));

        register_setting('mozzeno_advanced_settings', 'mozzeno_stock_release_statuses', array(
            'type' => 'string',
            'default' => 'loan_application.cancelled,loan.declined,loan.cancelled',
            'sanitize_callback' => array($this, 'sanitize_stock_release_statuses'),
        ));
    }
    
    /**
     * Order statuses that trigger order.delivery_initiated (multiselect on mozzeno settings).
     *
     * @param mixed $value
     * @return array<int, string>
     */
    public function sanitize_shipment_notify_statuses($value) {
        if (!is_array($value)) {
            $value = array_filter(array_map('sanitize_text_field', explode(',', (string) $value)));
        } else {
            $value = array_map('sanitize_text_field', $value);
            $value = array_values(array_filter($value));
        }

        if (empty($value)) {
            $value = array('processing');
        }

        $gw = get_option('woocommerce_mozzeno_settings', array());
        if (is_array($gw) && isset($gw['mozzeno_shipment_notify_statuses'])) {
            unset($gw['mozzeno_shipment_notify_statuses']);
            update_option('woocommerce_mozzeno_settings', $gw);
        }

        return $value;
    }

    /**
     * Sanitize comma-separated webhook event slugs for stock release statuses.
     *
     * @param mixed $value
     * @return string
     */
    public function sanitize_stock_release_statuses($value) {
        $items = array_filter(array_map('sanitize_text_field', explode(',', (string) $value)));
        return implode(',', $items);
    }

    /**
     * Sanitize comma-separated IDs
     */
    public function sanitize_comma_separated_ids($value) {
        if (empty($value)) {
            return '';
        }
        
        $ids = array_map('absint', explode(',', $value));
        $ids = array_filter($ids);
        return implode(',', $ids);
    }
    
    /**
     * Sanitize comma-separated country codes
     */
    public function sanitize_comma_separated_codes($value) {
        if (empty($value)) {
            return '';
        }
        
        $codes = array_map('sanitize_text_field', explode(',', $value));
        $codes = array_map('strtoupper', $codes);
        $codes = array_filter($codes);
        return implode(',', $codes);
    }
    
    /**
     * Sanitize amount values — generic helper used by both min and max callbacks.
     * Returns the formatted amount, or 0.00 if invalid (callers apply their own fallback).
     */
    public function sanitize_amount($value) {
        $value = sanitize_text_field($value);
        $value = str_replace(',', '.', $value);
        $amount = floatval($value);
        
        if ($amount < 0) {
            $amount = 0;
        }
        
        return number_format($amount, 2, '.', '');
    }
    
    /**
     * Sanitize min amount — falls back to default if zero or empty.
     */
    public function sanitize_min_amount($value) {
        $formatted = $this->sanitize_amount($value);
        if (floatval($formatted) <= 0) {
            $existing = floatval(get_option('mozzeno_min_amount', 0));
            return $existing > 0 ? number_format($existing, 2, '.', '') : '1250.00';
        }
        return $formatted;
    }
    
    /**
     * Sanitize max amount — falls back to default if zero or empty.
     */
    public function sanitize_max_amount($value) {
        $formatted = $this->sanitize_amount($value);
        if (floatval($formatted) <= 0) {
            $existing = floatval(get_option('mozzeno_max_amount', 0));
            return $existing > 0 ? number_format($existing, 2, '.', '') : '50000.00';
        }
        return $formatted;
    }
    
    /**
     * Enqueue inline style for admin menu icon (all admin pages).
     */
    public function enqueue_menu_icon_style() {
        $css = '#adminmenu #toplevel_page_mozzeno-settings .wp-menu-image img{width:20px;height:20px;padding:6px 0;opacity:.6}'
             . '#adminmenu #toplevel_page_mozzeno-settings:hover .wp-menu-image img,'
             . '#adminmenu #toplevel_page_mozzeno-settings.wp-has-current-submenu .wp-menu-image img{opacity:1}';
        wp_add_inline_style('wp-admin', $css);
    }
    
    /**
     * Enqueue order warning JS on order edit screens (classic + HPOS).
     */
    public function enqueue_order_warning_assets($hook) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading admin URL params to identify screen, not processing form data.
        $action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
        $is_classic_order = ($hook === 'post.php' && isset($_GET['post']) && get_post_type(absint($_GET['post'])) === 'shop_order');
        $is_hpos_order    = (
            $hook === 'woocommerce_page_wc-orders'
            && !empty($_GET['id'])
            && ($action === '' || $action === 'edit')
        );

        if (!$is_classic_order && !$is_hpos_order) {
            return;
        }

        $order_id = $is_classic_order ? absint($_GET['post']) : absint($_GET['id']);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if (!$order_id) {
            return;
        }

        $order = wc_get_order($order_id);
        if (!$order instanceof WC_Order || $order->get_payment_method() !== 'mozzeno') {
            return;
        }

        $current_status = $order->get_status();
        $needs_warning = !$this->has_mozzeno_financing_confirmation($order_id, $order);

        wp_enqueue_style(
            'mozzeno-admin',
            MOZZENO_PLUGIN_URL . 'admin/css/admin.css',
            array(),
            MOZZENO_VERSION
        );

        wp_enqueue_script(
            'mozzeno-order-warning',
            MOZZENO_PLUGIN_URL . 'admin/js/order-warning.js',
            array('jquery'),
            MOZZENO_VERSION,
            true
        );

        wp_localize_script('mozzeno-order-warning', 'mozzenoOrderWarning', array(
            'needsWarning'  => $needs_warning,
            'orderId'       => $order_id,
            'currentStatus' => $current_status,
            'i18n'          => array(
                'modalTitle' => __('Financing not yet confirmed', 'mozzeno-installment-payment'),
                'message'    => __('Warning: financing has not yet been confirmed by mozzeno. It is strongly discouraged to proceed with delivery.', 'mozzeno-installment-payment'),
                'greenBlock' => __('The order status will automatically change to "mozzeno — financing finalized (awaiting shipment)" when financing is definitively confirmed by mozzeno.', 'mozzeno-installment-payment'),
                'btnCancel'  => __('Cancel', 'mozzeno-installment-payment'),
                'btnConfirm' => __('Confirm anyway', 'mozzeno-installment-payment'),
            ),
        ));

        // Reposition the Mozzeno financing panel above order details/items for better visibility.
        wp_enqueue_script(
            'mozzeno-order-financing-panel-position',
            MOZZENO_PLUGIN_URL . 'admin/js/order-financing-panel-position.js',
            array('jquery'),
            MOZZENO_VERSION,
            true
        );

        wp_localize_script('mozzeno-order-financing-panel-position', 'mozzenoFinancingPanelPosition', array(
            'enabled'       => in_array($current_status, array('mozzeno-grant', 'mozzeno-granted'), true),
            'currentStatus' => $current_status,
        ));
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'mozzeno') === false) {
            return;
        }
        
        wp_enqueue_style(
            'select2',
            MOZZENO_PLUGIN_URL . 'admin/vendor/select2/select2.min.css',
            array(),
            MOZZENO_VERSION
        );
        wp_enqueue_script(
            'select2',
            MOZZENO_PLUGIN_URL . 'admin/vendor/select2/select2.min.js',
            array('jquery'),
            MOZZENO_VERSION,
            true
        );
        
        wp_enqueue_style(
            'mozzeno-admin',
            MOZZENO_PLUGIN_URL . 'admin/css/admin.css',
            array(),
            MOZZENO_VERSION
        );
        
        wp_enqueue_script(
            'mozzeno-admin',
            MOZZENO_PLUGIN_URL . 'admin/js/admin.js',
            array('jquery', 'select2'),
            MOZZENO_VERSION,
            true
        );
        
        wp_localize_script('mozzeno-admin', 'mozzenoAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mozzeno_admin_nonce'),
            'webhookUrl' => home_url('/wc-api/mozzeno_webhook'),
            'strings' => array(
                'confirmRegenerate' => __('Are you sure you want to regenerate the webhook secret? You will need to update it in your mozzeno dashboard.', 'mozzeno-installment-payment'),
                'regenerateSuccess' => __('Webhook secret regenerated successfully!', 'mozzeno-installment-payment'),
                'regenerateError' => __('Failed to regenerate webhook secret.', 'mozzeno-installment-payment'),
            ),
        ));
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        $active_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading tab navigation param, not processing form data.
        
        include MOZZENO_PLUGIN_DIR . 'admin/views/settings-page.php';
    }
    
    /**
     * Render logs page
     */
    public function render_logs_page() {
        include MOZZENO_PLUGIN_DIR . 'admin/views/logs-viewer.php';
    }

    /**
     * Check if financing has already been confirmed by mozzeno.
     *
     * @param int $order_id
     * @param WC_Order $order
     * @return bool
     */
    private function has_mozzeno_financing_confirmation($order_id, $order) {
        // Financing is confirmed once delivery has been approved (mozzeno-grant) or fully granted (mozzeno-granted)
        $current_status = $order->get_status();
        if ($current_status === 'mozzeno-grant' || $current_status === 'mozzeno-granted') {
            return true;
        }

        global $wpdb;

        $cache_key  = 'mozzeno_last_event_' . $order_id;
        $last_event = wp_cache_get($cache_key, 'mozzeno');

        if (false === $last_event) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $last_event = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT last_webhook_event FROM ' . $wpdb->prefix . 'mozzeno_transaction WHERE id_order = %d ORDER BY id_mozzeno_transaction DESC LIMIT 1',
                    $order_id
                )
            );
            wp_cache_set($cache_key, (string) $last_event, 'mozzeno', 60);
        }

        return in_array($last_event, array('loan.ready_to_grant', 'loan.granted'), true);
    }

    /**
     * AJAX: Regenerate webhook secret
     */
    public function ajax_regenerate_webhook_secret() {
        check_ajax_referer('mozzeno_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Unauthorized', 'mozzeno-installment-payment')));
        }
        
        $new_secret = bin2hex(random_bytes(16));
        update_option('mozzeno_webhook_secret', $new_secret);
        
        wp_send_json_success(array(
            'secret' => $new_secret,
            'message' => __('Webhook secret regenerated successfully!', 'mozzeno-installment-payment'),
        ));
    }
    
    /**
     * AJAX: Test cron job
     */
    public function ajax_test_cron() {
        check_ajax_referer('mozzeno_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Unauthorized', 'mozzeno-installment-payment')));
        }
        
        Mozzeno_Logger::info('Cron test initiated from admin panel');
        
        // Create stock manager instance and run cleanup
        $stock_manager = new Mozzeno_Stock_Manager();
        $released_count = $stock_manager->clean_expired_reservations();
        
        if ($released_count === false) {
            Mozzeno_Logger::error('Cron test failed: clean_expired_reservations returned false');
            wp_send_json_error(array(
                'message' => esc_html__('Error while running the cron job', 'mozzeno-installment-payment')
            ));
        }
        
        $message = sprintf(
            /* translators: %d: number of stock reservations released */
            esc_html__('%d expired reservation(s) released', 'mozzeno-installment-payment'),
            $released_count
        );
        
        Mozzeno_Logger::info('Cron test completed: ' . $message);
        
        wp_send_json_success(array(
            'message' => $message,
            'count' => $released_count
        ));
    }
    
    /**
     * Get all product categories
     */
    public static function get_product_categories() {
        $categories = get_terms(array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        ));
        
        $result = array();
        if (!is_wp_error($categories)) {
            foreach ($categories as $category) {
                $result[] = array(
                    'id' => $category->term_id,
                    'name' => $category->name,
                );
            }
        }
        
        return $result;
    }
    
    /**
     * Get all countries
     */
    public static function get_countries() {
        $wc_countries = new WC_Countries();
        $countries = $wc_countries->get_countries();
        
        $result = array();
        foreach ($countries as $code => $name) {
            $result[] = array(
                'code' => $code,
                'name' => $name,
            );
        }
        
        return $result;
    }
}
