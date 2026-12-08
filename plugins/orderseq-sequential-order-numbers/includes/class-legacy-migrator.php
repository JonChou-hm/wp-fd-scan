<?php
/**
 * 1-Click Legacy Migrator
 *
 * Detects previous sequential order numbers from legacy plugins (such as SkyVerge
 * or WebToffee) and imports existing sequence numbers and counter state seamlessly.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_SON_Legacy_Migrator {

    /**
     * Initialize migration hooks.
     */
    public static function init() {
        add_action('woocommerce_sections_wc_sequential_orders', [__CLASS__, 'render_migration_notice']);
        add_action('wp_ajax_wc_son_run_migration', [__CLASS__, 'handle_ajax_migration']);
    }

    /**
     * Render migration banner if legacy plugin data is detected.
     */
    public static function render_migration_notice() {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        $detected_plugin = self::detect_legacy_plugins();
        if (!$detected_plugin) {
            return;
        }

        $nonce = wp_create_nonce('wc_son_migrate_nonce');

        echo '<div class="notice notice-info wc-son-migration-notice" style="margin-top: 15px; padding: 12px 15px; border-left: 4px solid #2271b1; background: #fff;">';
        echo '<h4 style="margin: 0 0 8px;">' . esc_html__('Migrate from Legacy Sequential Order Numbers', 'orderseq-sequential-order-numbers') . '</h4>';
        echo '<p style="margin: 0 0 12px;">';
        /* translators: %s: Detected legacy plugin name. */
        printf(
            esc_html__('We detected existing order sequence data from %s. You can import all historical order numbers and sync your current counter in 1 click.', 'orderseq-sequential-order-numbers'),
            '<strong>' . esc_html($detected_plugin) . '</strong>'
        );
        echo '</p>';
        echo '<button type="button" class="button button-primary" id="wc-son-start-migrate-btn" data-nonce="' . esc_attr($nonce) . '">';
        echo esc_html__('Import Historical Sequences in 1 Click', 'orderseq-sequential-order-numbers');
        echo '</button>';
        echo '<span id="wc-son-migrate-status" style="margin-left: 12px; font-weight: 600;"></span>';
        echo '</div>';
    }

    /**
     * Detect presence of legacy plugins.
     *
     * @return string|false Name of detected legacy plugin or false.
     */
    public static function detect_legacy_plugins() {
        global $wpdb;

        // Check for SkyVerge legacy options or meta
        if (get_option('woocommerce_sequential_order_numbers_start') !== false) {
            return 'SkyVerge Sequential Order Numbers';
        }

        // Check if legacy meta key exists in recent orders
        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $has_legacy_meta = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = %s LIMIT 1",
                    '_order_number'
                )
            );
        } else {
            $has_legacy_meta = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
                    '_order_number'
                )
            );
        }

        if ((int) $has_legacy_meta > 0) {
            return 'Legacy Sequential Orders Plugin';
        }

        return false;
    }

    /**
     * AJAX handler to execute migration.
     */
    public static function handle_ajax_migration() {
        check_ajax_referer('wc_son_migrate_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Unauthorized access.', 'orderseq-sequential-order-numbers')]);
        }

        global $wpdb;

        // Find orders with legacy '_order_number' that lack our new meta key
        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $legacy_records = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT order_id, meta_value 
                     FROM {$wpdb->prefix}wc_orders_meta 
                     WHERE meta_key = %s 
                     LIMIT 500",
                    '_order_number'
                )
            );
        } else {
            $legacy_records = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT post_id as order_id, meta_value 
                     FROM {$wpdb->postmeta} 
                     WHERE meta_key = %s 
                     LIMIT 500",
                    '_order_number'
                )
            );
        }

        $imported_count = 0;
        $max_sequence   = 0;

        foreach ($legacy_records as $rec) {
            $order = wc_get_order($rec->order_id);
            if (!$order) {
                continue;
            }

            $current_val = $order->get_meta(WC_Sequential_Orders::META_KEY_RAW);
            if (empty($current_val)) {
                $raw_int = absint(preg_replace('/[^0-9]/', '', $rec->meta_value));
                if ($raw_int > 0) {
                    $order->update_meta_data(WC_Sequential_Orders::META_KEY_RAW, $raw_int);
                    $order->update_meta_data(WC_Sequential_Orders::META_KEY_FORMATTED, (string) $rec->meta_value);
                    $order->save_meta_data();
                    $imported_count++;

                    if ($raw_int > $max_sequence) {
                        $max_sequence = $raw_int;
                    }
                }
            }
        }

        // Synchronize current sequence counter
        if ($max_sequence > 0) {
            $current_seq = (int) get_option('wc_son_current_sequence', 0);
            if ($max_sequence > $current_seq) {
                update_option('wc_son_current_sequence', $max_sequence);
            }
        }

        /* translators: 1: Count of imported orders, 2: Next starting sequence number. */
        $success_message = sprintf(
            __('Successfully imported %1$d order sequences! Next order sequence starts at %2$d.', 'orderseq-sequential-order-numbers'),
            absint($imported_count),
            (int) get_option('wc_son_current_sequence', 1000) + 1
        );

        wp_send_json_success(['message' => $success_message]);
    }
}
