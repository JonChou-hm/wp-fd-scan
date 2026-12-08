<?php
/**
 * Admin Settings Handler
 *
 * Adds a dedicated configuration section under WooCommerce > Settings > Sequential Orders.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_SON_Admin_Settings {

    /**
     * Initialize settings hooks.
     */
    public static function init() {
        add_filter('woocommerce_settings_tabs_array', [__CLASS__, 'add_settings_tab'], 50);
        add_action('woocommerce_settings_tabs_wc_sequential_orders', [__CLASS__, 'render_settings']);
        add_action('woocommerce_update_options_wc_sequential_orders', [__CLASS__, 'save_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_scripts']);
        add_action('wp_ajax_wc_son_backfill_orders', [__CLASS__, 'handle_ajax_backfill']);
    }

    /**
     * Add "Sequential Orders" tab to WooCommerce Settings tabs.
     *
     * @param array $tabs Existing tabs.
     * @return array Modified tabs.
     */
    public static function add_settings_tab($tabs) {
        $tabs['wc_sequential_orders'] = __('Sequential Numbers', 'orderseq-sequential-order-numbers');
        return $tabs;
    }

    /**
     * Enqueue admin styles and live preview script.
     *
     * @param string $hook Admin page hook.
     */
    public static function enqueue_admin_scripts($hook) {
        if ($hook !== 'woocommerce_page_wc-settings') {
            return;
        }

        wp_enqueue_script(
            'wc-son-admin-preview',
            WC_SON_URL . 'assets/js/admin-preview.js',
            ['jquery'],
            WC_SON_VERSION,
            true
        );

        wp_enqueue_style(
            'wc-son-admin-style',
            WC_SON_URL . 'assets/css/admin-style.css',
            [],
            WC_SON_VERSION
        );
    }

    /**
     * Define the settings array.
     *
     * @return array WooCommerce settings field definitions.
     */
    public static function get_settings() {
        return [
            [
                'title' => __('Sequential Order Numbers Configuration', 'orderseq-sequential-order-numbers'),
                'type'  => 'title',
                'desc'  => __('Configure consecutive sequential numbering for new WooCommerce orders. Fully compatible with HPOS and custom order tables.', 'orderseq-sequential-order-numbers'),
                'id'    => 'wc_son_section_title'
            ],
            [
                'title'    => __('Starting Number', 'orderseq-sequential-order-numbers'),
                'desc'     => __('The starting integer for new order sequences. E.g. 1001. If orders already exist, set this higher than the highest current sequence.', 'orderseq-sequential-order-numbers'),
                'id'       => 'wc_son_start_number',
                'type'     => 'number',
                'default'  => 1001,
                'css'      => 'width: 150px;',
                'desc_tip' => true,
            ],
            [
                'title'    => __('Order Number Prefix', 'orderseq-sequential-order-numbers'),
                'desc'     => __('Optional text prepended to the order number. Supports dynamic macros: {YYYY}, {YY}, {MM}, {DD}. E.g., "ORD-{YYYY}-"', 'orderseq-sequential-order-numbers'),
                'id'       => 'wc_son_prefix',
                'type'     => 'text',
                'default'  => '',
                'css'      => 'width: 250px;',
                'desc_tip' => true,
            ],
            [
                'title'    => __('Order Number Suffix', 'orderseq-sequential-order-numbers'),
                'desc'     => __('Optional text appended to the order number. Supports dynamic macros: {YYYY}, {YY}, {MM}, {DD}.', 'orderseq-sequential-order-numbers'),
                'id'       => 'wc_son_suffix',
                'type'     => 'text',
                'default'  => '',
                'css'      => 'width: 250px;',
                'desc_tip' => true,
            ],
            [
                'title'    => __('Number Padding', 'orderseq-sequential-order-numbers'),
                'desc'     => __('Minimum digits for the sequential counter. E.g. setting 5 pads "42" to "00042". Set to 0 for no padding.', 'orderseq-sequential-order-numbers'),
                'id'       => 'wc_son_padding',
                'type'     => 'number',
                'default'  => 0,
                'css'      => 'width: 100px;',
                'desc_tip' => true,
            ],
            [
                'title'    => __('Skip Auto-Drafts', 'orderseq-sequential-order-numbers'),
                'desc'     => __('Only assign sequential numbers when an order moves past auto-draft status.', 'orderseq-sequential-order-numbers'),
                'id'       => 'wc_son_orders_only',
                'type'     => 'checkbox',
                'default'  => 'yes',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'wc_son_section_end'
            ]
        ];
    }

    /**
     * Render settings page with live preview card and optional backfill notice.
     */
    public static function render_settings() {
        $start_num = get_option('wc_son_start_number', 1001);
        $preview   = WC_SON_Order_Number_Formatter::get_preview($start_num);

        // Check for unassigned orders (e.g. placed while deactivated or prior to install)
        $unassigned_count = WC_Sequential_Orders::count_unassigned_orders();
        if ($unassigned_count > 0) {
            $nonce = wp_create_nonce('wc_son_backfill_nonce');
            echo '<div class="notice notice-warning wc-son-backfill-notice" style="margin: 15px 0; padding: 12px 16px; border-left: 4px solid #dba617; background: #fff; max-width: 650px;">';
            echo '<h4 style="margin: 0 0 6px;">' . esc_html__('Unassigned Orders Detected', 'orderseq-sequential-order-numbers') . '</h4>';
            echo '<p style="margin: 0 0 10px;">';
            /* translators: %s: Formatted number of unassigned orders. */
            printf(
                esc_html__('Found %s order(s) placed without sequential numbers (e.g. before activation or while deactivated). You can backfill them chronologically in 1 click.', 'orderseq-sequential-order-numbers'),
                '<strong>' . esc_html((string) absint($unassigned_count)) . '</strong>'
            );
            echo '</p>';
            /* translators: %d: Total count of unassigned orders. */
            $button_text = sprintf(esc_html__('Backfill %d Order(s) Chronologically', 'orderseq-sequential-order-numbers'), absint($unassigned_count));
            echo '<button type="button" class="button button-secondary" id="wc-son-backfill-btn" data-nonce="' . esc_attr($nonce) . '">';
            echo esc_html($button_text);
            echo '</button>';
            echo '<span id="wc-son-backfill-status" style="margin-left: 12px; font-weight: 600;"></span>';
            echo '</div>';
        }

        echo '<div class="wc-son-preview-box">';
        echo '<h3>' . esc_html__('Live Order Number Preview', 'orderseq-sequential-order-numbers') . '</h3>';
        echo '<p>' . esc_html__('This is how your next order number will appear to customers:', 'orderseq-sequential-order-numbers') . '</p>';
        echo '<div class="wc-son-preview-display" id="wc-son-preview-display">' . esc_html($preview) . '</div>';
        echo '<p class="description">' . esc_html__('Available macros: {YYYY} (4-digit year), {YY} (2-digit year), {MM} (month), {DD} (day).', 'orderseq-sequential-order-numbers') . '</p>';
        echo '</div>';

        woocommerce_admin_fields(self::get_settings());
    }

    /**
     * AJAX handler to backfill unassigned orders.
     */
    public static function handle_ajax_backfill() {
        check_ajax_referer('wc_son_backfill_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Unauthorized access.', 'orderseq-sequential-order-numbers')]);
        }

        $processed = WC_Sequential_Orders::backfill_unassigned_orders(100);

        /* translators: %d: Total count of backfilled orders. */
        $success_message = sprintf(
            __('Successfully backfilled %d order(s) with sequential numbers!', 'orderseq-sequential-order-numbers'),
            absint($processed)
        );

        wp_send_json_success(['message' => $success_message]);
    }

    /**
     * Save settings handler.
     */
    public static function save_settings() {
        woocommerce_update_options(self::get_settings());

        // Update current sequence option if start number was changed and sequence hasn't begun
        $start = absint(get_option('wc_son_start_number', 1001));
        $current = get_option('wc_son_current_sequence');
        if ($current === false || (int)$current < ($start - 1)) {
            update_option('wc_son_current_sequence', $start - 1);
        }
    }
}
