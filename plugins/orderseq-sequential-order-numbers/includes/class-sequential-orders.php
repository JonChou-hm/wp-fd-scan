<?php
/**
 * Core Sequential Orders Engine
 *
 * Intercepts WooCommerce order creation, generates atomic consecutive numbers,
 * integrates with HPOS, and provides order search capability.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_Sequential_Orders {

    const META_KEY_RAW       = '_wc_son_order_number';
    const META_KEY_FORMATTED = '_wc_son_order_number_formatted';

    /**
     * Initialize hooks.
     */
    public static function init() {
        // Intercept order creation (Both HPOS and legacy post storage)
        add_action('woocommerce_new_order', [__CLASS__, 'assign_order_number'], 10, 2);

        // Filter order number display everywhere in WooCommerce
        add_filter('woocommerce_order_number', [__CLASS__, 'filter_order_number'], 10, 2);

        // Admin order search support for custom sequential numbers
        add_filter('woocommerce_shop_order_search_results', [__CLASS__, 'search_orders_by_custom_number'], 10, 3);
        add_filter('woocommerce_shop_order_search_fields', [__CLASS__, 'search_fields_legacy']);

        // Display formatted number in order admin table and details screen
        add_action('woocommerce_admin_order_data_after_order_details', [__CLASS__, 'display_admin_order_meta']);

        // Frontend order tracking support (allows customers to track via sequential number)
        add_filter('woocommerce_shortcode_order_tracking_order_id', [__CLASS__, 'resolve_tracking_order_id']);
    }

    /**
     * Resolve sequential order numbers in the WooCommerce Order Tracking shortcode.
     *
     * @param int|string $order_id Input order ID or number entered by customer.
     * @return int Resolved internal order ID.
     */
    public static function resolve_tracking_order_id($order_id) {
        if (empty($order_id)) {
            return $order_id;
        }

        global $wpdb;
        $clean = sanitize_text_field(trim((string) $order_id));

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $found = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT order_id FROM {$wpdb->prefix}wc_orders_meta 
                     WHERE (meta_key = %s OR meta_key = %s) 
                     AND meta_value = %s 
                     LIMIT 1",
                    self::META_KEY_RAW,
                    self::META_KEY_FORMATTED,
                    $clean
                )
            );
        } else {
            $found = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} 
                     WHERE (meta_key = %s OR meta_key = %s) 
                     AND meta_value = %s 
                     LIMIT 1",
                    self::META_KEY_RAW,
                    self::META_KEY_FORMATTED,
                    $clean
                )
            );
        }

        return $found ? absint($found) : $order_id;
    }

    /**
     * Assign a sequential order number when an order is created.
     *
     * @param int      $order_id Order ID.
     * @param WC_Order $order    Order instance.
     */
    public static function assign_order_number($order_id, $order = null) {
        if (!$order || !($order instanceof WC_Order)) {
            $order = wc_get_order($order_id);
        }

        if (!$order) {
            return;
        }

        // Avoid re-assigning if already assigned
        $existing = $order->get_meta(self::META_KEY_RAW);
        if (!empty($existing)) {
            return;
        }

        // Check if only standard orders should be sequenced (e.g. exclude auto-drafts if configured)
        $orders_only = get_option('wc_son_orders_only', 'yes');
        if ($orders_only === 'yes' && $order->get_status() === 'auto-draft') {
            return;
        }

        $next_number = self::get_next_sequence_number();
        $formatted   = WC_SON_Order_Number_Formatter::format($next_number, $order);

        // Save via standard WC CRUD (HPOS compatible)
        $order->update_meta_data(self::META_KEY_RAW, $next_number);
        $order->update_meta_data(self::META_KEY_FORMATTED, $formatted);
        $order->save_meta_data();
    }

    /**
     * Atomically increment and retrieve the next sequence number.
     *
     * @return int Next consecutive sequence integer.
     */
    public static function get_next_sequence_number() {
        global $wpdb;

        $option_name = 'wc_son_current_sequence';

        // Check if option exists; if not, initialize with start_number
        if (get_option($option_name) === false) {
            $start = absint(get_option('wc_son_start_number', 1001));
            add_option($option_name, $start - 1, '', 'no');
        }

        // Atomic increment via direct database update to prevent race conditions during concurrent orders
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s",
                $option_name
            )
        );

        // Invalidate object cache to ensure Redis/Memcached don't serve stale counters
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($option_name, 'options');
        }

        // Retrieve freshly updated value directly from database
        $next = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                $option_name
            )
        );

        return $next;
    }

    /**
     * Filter WooCommerce get_order_number output to return the custom formatted sequence.
     *
     * @param string   $order_number Original order number (usually the post/order ID).
     * @param WC_Order $order        Order instance.
     * @return string Formatted sequential order number.
     */
    public static function filter_order_number($order_number, $order) {
        if (!$order instanceof WC_Order) {
            return $order_number;
        }

        $formatted = $order->get_meta(self::META_KEY_FORMATTED);
        if (!empty($formatted)) {
            return $formatted;
        }

        $raw = $order->get_meta(self::META_KEY_RAW);
        if (!empty($raw)) {
            return WC_SON_Order_Number_Formatter::format($raw, $order);
        }

        return $order_number;
    }

    /**
     * HPOS Order Search integration: Enables searching by sequential order number.
     *
     * @param array  $order_ids Found order IDs.
     * @param string $term      Search query.
     * @param string $type      Order type.
     * @return array Modified order IDs.
     */
    public static function search_orders_by_custom_number($order_ids, $term, $type) {
        global $wpdb;

        if (empty($term)) {
            return $order_ids;
        }

        $clean_term = sanitize_text_field(trim($term));

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $found_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT order_id FROM {$wpdb->prefix}wc_orders_meta 
                     WHERE (meta_key = %s OR meta_key = %s) 
                     AND meta_value LIKE %s",
                    self::META_KEY_RAW,
                    self::META_KEY_FORMATTED,
                    '%' . $wpdb->esc_like($clean_term) . '%'
                )
            );
        } else {
            $found_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT post_id FROM {$wpdb->postmeta} 
                     WHERE (meta_key = %s OR meta_key = %s) 
                     AND meta_value LIKE %s",
                    self::META_KEY_RAW,
                    self::META_KEY_FORMATTED,
                    '%' . $wpdb->esc_like($clean_term) . '%'
                )
            );
        }

        if (!empty($found_ids)) {
            $order_ids = array_unique(array_merge($order_ids, array_map('absint', $found_ids)));
        }

        return $order_ids;
    }

    /**
     * Legacy search fields fallback.
     *
     * @param array $search_fields Search meta keys.
     * @return array
     */
    public static function search_fields_legacy($search_fields) {
        $search_fields[] = self::META_KEY_RAW;
        $search_fields[] = self::META_KEY_FORMATTED;
        return $search_fields;
    }

    /**
     * Display sequential metadata in the admin order edit screen.
     *
     * @param WC_Order $order Order object.
     */
    public static function display_admin_order_meta($order) {
        $seq = $order->get_meta(self::META_KEY_RAW);
        if (!empty($seq)) {
            echo '<p class="form-field form-field-wide"><strong>' . esc_html__('Sequential Number:', 'orderseq-sequential-order-numbers') . '</strong> ' . esc_html($seq) . '</p>';
        }
    }

    /**
     * Count existing orders in the store that lack a sequential order number.
     *
     * @return int Count of unassigned orders.
     */
    public static function count_unassigned_orders() {
        global $wpdb;

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            return absint($wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(o.id) 
                     FROM {$wpdb->prefix}wc_orders o
                     LEFT JOIN {$wpdb->prefix}wc_orders_meta m ON (o.id = m.order_id AND m.meta_key = %s)
                     WHERE o.type = %s
                     AND o.status NOT IN ('auto-draft', 'wc-auto-draft', 'trash')
                     AND m.id IS NULL",
                    self::META_KEY_RAW,
                    'shop_order'
                )
            ));
        }

        return absint($wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(o.ID) 
                 FROM {$wpdb->posts} o
                 LEFT JOIN {$wpdb->postmeta} m ON (o.ID = m.post_id AND m.meta_key = %s)
                 WHERE o.post_type = %s
                 AND o.post_status NOT IN ('auto-draft', 'trash')
                 AND m.meta_id IS NULL",
                self::META_KEY_RAW,
                'shop_order'
            )
        ));
    }

    /**
     * Backfill unassigned orders in chronological order.
     *
     * @param int $batch_size Maximum orders to process per batch.
     * @return int Number of backfilled orders.
     */
    public static function backfill_unassigned_orders($batch_size = 100) {
        global $wpdb;

        $batch_limit = absint($batch_size);

        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $order_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT o.id 
                     FROM {$wpdb->prefix}wc_orders o
                     LEFT JOIN {$wpdb->prefix}wc_orders_meta m ON (o.id = m.order_id AND m.meta_key = %s)
                     WHERE o.type = %s
                     AND o.status NOT IN ('auto-draft', 'wc-auto-draft', 'trash')
                     AND m.id IS NULL
                     ORDER BY o.date_created_gmt ASC, o.id ASC
                     LIMIT %d",
                    self::META_KEY_RAW,
                    'shop_order',
                    $batch_limit
                )
            );
        } else {
            $order_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT o.ID 
                     FROM {$wpdb->posts} o
                     LEFT JOIN {$wpdb->postmeta} m ON (o.ID = m.post_id AND m.meta_key = %s)
                     WHERE o.post_type = %s
                     AND o.post_status NOT IN ('auto-draft', 'trash')
                     AND m.meta_id IS NULL
                     ORDER BY o.post_date_gmt ASC, o.ID ASC
                     LIMIT %d",
                    self::META_KEY_RAW,
                    'shop_order',
                    $batch_limit
                )
            );
        }

        $processed = 0;
        foreach ($order_ids as $id) {
            $order = wc_get_order($id);
            if (!$order) {
                continue;
            }

            $next_number = self::get_next_sequence_number();
            $formatted   = WC_SON_Order_Number_Formatter::format($next_number, $order);

            $order->update_meta_data(self::META_KEY_RAW, $next_number);
            $order->update_meta_data(self::META_KEY_FORMATTED, $formatted);
            $order->save_meta_data();
            $processed++;
        }

        return $processed;
    }
}
