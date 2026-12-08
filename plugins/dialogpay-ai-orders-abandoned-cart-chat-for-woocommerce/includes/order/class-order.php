<?php
if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_API_Order
{

    public function __construct()
    {
        if (is_admin()) {
            add_filter('manage_edit-shop_order_columns', [$this, 'add_order_tags_column']);
            add_action('manage_shop_order_posts_custom_column', [$this, 'render_order_tags_column_content'], 10, 2);

            // For HPOS (WooCommerce 8.0+)
            add_filter('manage_woocommerce_page_wc-orders_columns', [$this, 'add_order_tags_column']);
            add_action('manage_woocommerce_page_wc-orders_custom_column', [$this, 'render_hpos_order_tags_column_content'], 10, 2);

            // Order details page
            add_action('woocommerce_admin_order_data_after_billing_address', [$this, 'display_order_tags_in_admin_details']);

            // AJAX handlers
            add_action('wp_ajax_dialogpay_update_order_tags_ajax', [$this, 'handle_update_tags_ajax']);

            // Register the admin order-tags script for WP enqueue system.
            add_action('admin_enqueue_scripts', [$this, 'register_admin_order_tags_script']);
        }
    }

    /**
     * Register the admin order-tags script.
     * Enqueuing is deferred to display_order_tags_in_admin_details() so it only
     * loads when the UI section is actually rendered on an order edit screen.
     */
    public function register_admin_order_tags_script()
    {
        wp_register_script(
            'dialogpay-admin-order-tags',
            DIALOGPAY_PLUGIN_URL . 'assets/js/admin-order-tags.js',
            ['jquery'],
            DIALOGPAY_VERSION,
            true
        );
    }

    /**
     * Add "Tags" column to WooCommerce orders list.
     */
    public function add_order_tags_column($columns)
    {
        $new_columns = [];
        foreach ($columns as $key => $column) {
            $new_columns[$key] = $column;
            if ($key === 'order_status') {
                $new_columns['dialogpay_order_tags'] = __('Tags', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce');
            }
        }
        if (!isset($new_columns['dialogpay_order_tags'])) {
            $new_columns['dialogpay_order_tags'] = __('Tags', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce');
        }
        return $new_columns;
    }

    /**
     * Track rendered tags to prevent duplicate display due to WooCommerce HPOS backward compatibility.
     */
    private $rendered_tags = [];

    /**
     * Render column content for CPT orders list.
     */
    public function render_order_tags_column_content($column, $post_id)
    {
        if ($column === 'dialogpay_order_tags') {
            if (isset($this->rendered_tags[$post_id])) {
                return;
            }
            $this->rendered_tags[$post_id] = true;

            $order = wc_get_order($post_id);
            if ($order) {
                $this->render_tags_badges($order);
            }
        }
    }

    /**
     * Render column content for HPOS orders list.
     */
    public function render_hpos_order_tags_column_content($column, $order)
    {
        if ($column === 'dialogpay_order_tags') {
            if ($order) {
                $order_id = $order->get_id();
                if (isset($this->rendered_tags[$order_id])) {
                    return;
                }
                $this->rendered_tags[$order_id] = true;

                $this->render_tags_badges($order);
            }
        }
    }

    /**
     * Render tag badges.
     */
    private function render_tags_badges($order)
    {
        $tags = $this->get_order_tags($order);
        if (empty($tags)) {
            echo '<span class="na">&ndash;</span>';
            return;
        }

        echo '<div style="display: flex; flex-wrap: wrap; gap: 4px; max-width: 220px;">';
        foreach ($tags as $tag) {
            $tag_esc = esc_html($tag);
            $hash = crc32($tag);
            $hue = abs($hash % 360);

            $bg_color = "hsl({$hue}, 65%, 93%)";
            $text_color = "hsl({$hue}, 70%, 25%)";
            $border_color = "hsl({$hue}, 60%, 80%)";

            $lower_tag = strtolower($tag);
            if (strpos($lower_tag, 'cancel') !== false || strpos($lower_tag, 'void') !== false || strpos($lower_tag, 'refund') !== false) {
                $bg_color = '#fdf2f2';
                $text_color = '#9b1c1c';
                $border_color = '#f8b4b4';
            } elseif (strpos($lower_tag, 'confirm') !== false || strpos($lower_tag, 'verify') !== false || strpos($lower_tag, 'approve') !== false) {
                $bg_color = '#f3faf7';
                $text_color = '#03543f';
                $border_color = '#def7ec';
            } elseif (strpos($lower_tag, 'pend') !== false || strpos($lower_tag, 'wait') !== false || strpos($lower_tag, 'hold') !== false) {
                $bg_color = '#fdf8e3';
                $text_color = '#723b10';
                $border_color = '#fde8a8';
            }

            echo sprintf(
                '<span class="dialogpay-tag-badge" style="background-color: %s; color: %s; border: 1px solid %s; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 500; display: inline-block; white-space: nowrap;">%s</span>',
                esc_attr($bg_color),
                esc_attr($text_color),
                esc_attr($border_color),
                $tag_esc
            );
        }
        echo '</div>';
    }

    /**
     * Display tags section in WooCommerce Order details admin page.
     */
    public function display_order_tags_in_admin_details($order)
    {
        if (!$order) {
            return;
        }
        $tags = $this->get_order_tags($order);
        ?>
        <div class="dialogpay-order-tags-section"
            style="clear: both; margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee;">
            <h3 style="font-size: 14px; margin-bottom: 8px; font-weight: 600;"><?php esc_html_e('DialogPay Order Tags', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?>
            </h3>
            <?php if (!empty($tags)): ?>
                <div style="margin-bottom: 12px;">
                    <?php $this->render_tags_badges($order); ?>
                </div>
            <?php else: ?>
                <p style="color: #666; font-style: italic; font-size: 12px; margin-bottom: 12px;">
                    <?php esc_html_e('No tags added to this order.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?>
                </p>
            <?php endif; ?>

            <div class="dialogpay-tags-input-wrapper" style="display: flex; gap: 6px; margin-top: 8px; align-items: center;">
                <input type="text" id="dialogpay_new_tag_input"
                    placeholder="<?php esc_attr_e('Add tags (comma-separated)...', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?>"
                    style="font-size: 12px; padding: 5px 8px; width: 220px; max-width: 100%; border: 1px solid #ccc; border-radius: 4px; height: 30px;">
                <button type="button" id="dialogpay_add_tag_btn" class="button"
                    style="font-size: 12px; height: 30px; line-height: 28px; padding: 0 12px;"><?php esc_html_e('Add Tags', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></button>
            </div>
        </div>
        <?php
        /*
         * Enqueue the order-tags script and inject the per-request dynamic config
         * (order_id, nonce, i18n strings) as a JSON object placed *before* the
         * external script so it is available when the script executes.
         *
         * wp_add_inline_script() is used (not wp_localize_script()) because the
         * payload includes a structured object rather than a simple key-value map,
         * and because we need the 'before' position to guarantee the config exists
         * at the time the external file runs.
         *
         * Duplicate loading is prevented by wp_script_is(): if this hook fires
         * more than once on the same page the script is only enqueued once.
         */
        if ( ! wp_script_is( 'dialogpay-admin-order-tags', 'enqueued' ) ) {
            $dialogpay_order_tags_config = wp_json_encode(
                [
                    'order_id' => (int) $order->get_id(),
                    'nonce'    => wp_create_nonce( 'dialogpay_update_tags_nonce' ),
                    'i18n'     => [
                        'adding'   => __( 'Adding...', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce' ),
                        'failed'   => __( 'Failed to add tags.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce' ),
                        'add_tags' => __( 'Add Tags', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce' ),
                    ],
                ]
            );
            wp_add_inline_script(
                'dialogpay-admin-order-tags',
                'var dialogpayOrderTagsConfig = ' . $dialogpay_order_tags_config . ';',
                'before'
            );
            wp_enqueue_script( 'dialogpay-admin-order-tags' );
        }
    }

    /**
     * AJAX handler to add tags from admin dashboard.
     */
    public function handle_update_tags_ajax()
    {
        check_ajax_referer('dialogpay_update_tags_nonce', 'security');

        if (!current_user_can('edit_shop_orders') && !current_user_can('edit_others_shop_orders')) {
            wp_send_json_error(__('You do not have permission to edit this order.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), 403);
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $order = wc_get_order($order_id);

        if (!$order) {
            wp_send_json_error(__('Invalid order ID.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), 400);
        }

        $tags_input = isset($_POST['tags']) ? sanitize_text_field(wp_unslash($_POST['tags'])) : '';
        $new_tags = array_filter(array_map('trim', explode(',', $tags_input)));

        if (empty($new_tags)) {
            wp_send_json_error(__('No tags provided.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), 400);
        }

        $current_tags = $this->get_order_tags($order);

        $merged_tags = array_merge($current_tags, $new_tags);
        $updated_tags = $this->unique_tags_case_insensitive($merged_tags);

        // Find which tags are actually new
        $added_tags = array_udiff($updated_tags, $current_tags, 'strcasecmp');

        if (!empty($added_tags)) {
            $this->set_order_tags($order, $updated_tags);
            $order->save();

            $tag_list = implode(', ', $added_tags);
            /* translators: %s: Comma-separated list of added order tags */
            $order->add_order_note(sprintf(__('Tags added via WordPress Admin: %s', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), $tag_list));
        }

        wp_send_json_success();
    }

    /**
     * Route 1: Get Order by ID (GET /order/<id>)
     */
    public function get_order_by_id(WP_REST_Request $request)
    {
        $order_id = absint($request['id']);

        if (!$order_id) {
            $order_id = absint($request->get_param('id') ?: $request->get_param('order_id'));
        }

        if (!$order_id) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order ID is required.',
                'data' => null
            ], 400);
        }

        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order not found.',
                'data' => null
            ], 404);
        }

        // Basic order details
        $order_data = [
            'id' => $order->get_id(),
            'order_key' => $order->get_order_key(),
            'status' => dialogpay_get_mapped_status($order->get_status()),
            'status_original' => $order->get_status(),
            'status_label' => wc_get_order_status_name($order->get_status()),
            'total' => floatval($order->get_total()),
            'subtotal' => floatval($order->get_subtotal()),
            'discount_total' => floatval($order->get_discount_total()),
            'discount_tax' => floatval($order->get_discount_tax()),
            'shipping_total' => floatval($order->get_shipping_total()),
            'shipping_tax' => floatval($order->get_shipping_tax()),
            'cart_tax' => floatval($order->get_cart_tax()),
            'tax_total' => floatval($order->get_total_tax()),
            'date_created' => $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : null,
            'date_modified' => $order->get_date_modified() ? $order->get_date_modified()->date('Y-m-d H:i:s') : null,
            'date_completed' => $order->get_date_completed() ? $order->get_date_completed()->date('Y-m-d H:i:s') : null,
            'date_paid' => $order->get_date_paid() ? $order->get_date_paid()->date('Y-m-d H:i:s') : null,
            'customer_id' => $order->get_customer_id(),
            'customer_note' => $order->get_customer_note(),
            'payment_method' => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'transaction_id' => $order->get_transaction_id(),
            'customer_ip_address' => $order->get_customer_ip_address(),
            'customer_user_agent' => $order->get_customer_user_agent(),
        ];

        // Billing info
        $billing_address = [
            'first_name' => $order->get_billing_first_name(),
            'last_name' => $order->get_billing_last_name(),
            'company' => $order->get_billing_company(),
            'address_1' => $order->get_billing_address_1(),
            'address_2' => $order->get_billing_address_2(),
            'city' => $order->get_billing_city(),
            'state' => $order->get_billing_state(),
            'postcode' => $order->get_billing_postcode(),
            'country' => $order->get_billing_country(),
            'email' => $order->get_billing_email(),
            'phone' => dialogpay_format_phone_with_country_code($order->get_billing_phone(), $order->get_billing_country()),
        ];

        // Shipping info
        $shipping_address = [
            'first_name' => $order->get_shipping_first_name(),
            'last_name' => $order->get_shipping_last_name(),
            'company' => $order->get_shipping_company(),
            'address_1' => $order->get_shipping_address_1(),
            'address_2' => $order->get_shipping_address_2(),
            'city' => $order->get_shipping_city(),
            'state' => $order->get_shipping_state(),
            'postcode' => $order->get_shipping_postcode(),
            'country' => $order->get_shipping_country(),
            'phone' => dialogpay_format_phone_with_country_code(method_exists($order, 'get_shipping_phone') ? $order->get_shipping_phone() : '', $order->get_shipping_country()),
        ];

        // Line Items
        $items = [];
        foreach ($order->get_items() as $item_id => $item) {
            $product = $item->get_product();
            $image_url = '';
            if ($product) {
                $image_id = $product->get_image_id();
                if ($image_id) {
                    $image_url = wp_get_attachment_url($image_id);
                }
            }

            // Retrieve meta/attributes
            $meta_data = [];
            foreach ($item->get_meta_data() as $meta) {
                $meta_data[] = [
                    'key' => $meta->key,
                    'value' => $meta->value,
                ];
            }

            $items[] = [
                'item_id' => $item_id,
                'product_id' => $item->get_product_id(),
                'variation_id' => $item->get_variation_id(),
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'price' => $product ? floatval($product->get_price()) : 0.0,
                'subtotal' => floatval($item->get_subtotal()),
                'subtotal_tax' => floatval($item->get_subtotal_tax()),
                'total' => floatval($item->get_total()),
                'total_tax' => floatval($item->get_total_tax()),
                'sku' => $product ? $product->get_sku() : '',
                'image_url' => $image_url,
                'meta_data' => $meta_data,
            ];
        }

        // Shipping lines
        $shipping_lines = [];
        foreach ($order->get_shipping_methods() as $shipping_item_id => $shipping_item) {
            $shipping_lines[] = [
                'id' => $shipping_item_id,
                'method_id' => $shipping_item->get_method_id(),
                'method_title' => $shipping_item->get_method_title(),
                'total' => floatval($shipping_item->get_total()),
                'total_tax' => floatval($shipping_item->get_total_tax()),
            ];
        }

        // Coupon lines
        $coupon_lines = [];
        foreach ($order->get_coupons() as $coupon_item_id => $coupon_item) {
            $coupon_lines[] = [
                'id' => $coupon_item_id,
                'code' => $coupon_item->get_code(),
                'discount' => floatval($coupon_item->get_discount()),
                'discount_tax' => floatval($coupon_item->get_discount_tax()),
            ];
        }

        // Order Notes (comments)
        $notes = wc_get_order_notes(['order_id' => $order_id]);
        $notes_data = [];
        foreach ($notes as $note) {
            $notes_data[] = [
                'id' => $note->id,
                'date_created' => $note->date_created ? $note->date_created->date('Y-m-d H:i:s') : null,
                'content' => $note->content,
                'added_by' => $note->added_by,
                'customer_note' => $note->customer_note,
            ];
        }

        // Custom tags
        $tags = $this->get_order_tags($order);

        // L-3: Replaced 41-line copy-pasted block with the shared helper in functions.php.
        $tracking_info = dialogpay_extract_tracking_info( $order );

        // Compile full response
        $response = [
            'order_data' => $order_data,
            'billing_address' => $billing_address,
            'shipping_address' => $shipping_address,
            'items' => $items,
            'shipping_lines' => $shipping_lines,
            'coupon_lines' => $coupon_lines,
            'order_notes' => $notes_data,
            'tracking_info' => $tracking_info,
            'tags' => array_values($tags),
        ];

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Order details retrieved successfully.',
            'data' => $response
        ], 200);
    }

    /**
     * Route 2: Update Order (POST /order/update)
     */
    public function update_order(WP_REST_Request $request)
    {
        $order_id = absint($request->get_param('order_id') ?: $request->get_param('id'));

        if (!$order_id) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order ID is required.',
                'data' => null
            ], 400);
        }

        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order not found.',
                'data' => null
            ], 404);
        }

        $updates_made = [];

        // Update status
        if ($request->get_param('status')) {
            $new_status = sanitize_text_field($request->get_param('status'));
            $new_status = str_replace('wc-', '', strtolower($new_status));

            // Validate status
            $valid_statuses = array_keys(wc_get_order_statuses());
            $valid_statuses_clean = array_map(function ($status) {
                return str_replace('wc-', '', $status);
            }, $valid_statuses);

            if (in_array($new_status, $valid_statuses_clean, true)) {
                $order->update_status($new_status, __('Status updated via DialogPay API.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'));
                $updates_made[] = 'status';
            } else {
                return new WP_REST_Response([
                    'success' => false,
                    'message' => sprintf('Invalid order status: %s. Valid statuses: %s', $new_status, implode(', ', $valid_statuses_clean)),
                    'data' => null
                ], 400);
            }
        }

        // Update Customer Note
        if ($request->get_param('customer_note') !== null) {
            $order->set_customer_note(sanitize_textarea_field($request->get_param('customer_note')));
            $updates_made[] = 'customer_note';
        }

        // Update Billing Address
        $billing = $request->get_param('billing');
        if (is_array($billing) && !empty($billing)) {
            foreach ($billing as $key => $value) {
                $setter = 'set_billing_' . $key;
                if (method_exists($order, $setter)) {
                    $order->$setter(sanitize_text_field($value));
                }
            }
            $updates_made[] = 'billing_address';
        }

        // Update Shipping Address
        $shipping = $request->get_param('shipping');
        if (is_array($shipping) && !empty($shipping)) {
            foreach ($shipping as $key => $value) {
                $setter = 'set_shipping_' . $key;
                if (method_exists($order, $setter)) {
                    $order->$setter(sanitize_text_field($value));
                }
            }
            $updates_made[] = 'shipping_address';
        }

        // Update Custom Meta Data
        $meta_data = $request->get_param('meta_data');
        if (is_array($meta_data) && !empty($meta_data)) {
            foreach ($meta_data as $key => $value) {
                $order->update_meta_data(sanitize_text_field($key), sanitize_text_field($value));
            }
            $updates_made[] = 'meta_data';
        }

        // Handle Tags Update
        $current_tags = $this->get_order_tags($order);
        $original_tags = $current_tags;
        $tags_modified = false;

        // Mode 1: Full Overwrite tags
        if ($request->get_param('tags') !== null) {
            $new_tags = $this->parse_tags_input($request->get_param('tags'));
            $current_tags = $new_tags;
            $tags_modified = true;
        }

        // Mode 2: Append tags
        if ($request->get_param('add_tags') !== null) {
            $tags_to_add = $this->parse_tags_input($request->get_param('add_tags'));
            if (!empty($tags_to_add)) {
                $current_tags = array_merge($current_tags, $tags_to_add);
                $tags_modified = true;
            }
        }

        // Mode 3: Remove tags
        if ($request->get_param('remove_tags') !== null) {
            $tags_to_remove = $this->parse_tags_input($request->get_param('remove_tags'));
            if (!empty($tags_to_remove)) {
                $tags_to_remove_lower = array_map('strtolower', $tags_to_remove);
                $current_tags = array_filter($current_tags, function ($tag) use ($tags_to_remove_lower) {
                    return !in_array(strtolower($tag), $tags_to_remove_lower, true);
                });
                $tags_modified = true;
            }
        }

        if ($tags_modified) {
            $current_tags = $this->unique_tags_case_insensitive($current_tags);

            $current_tags_lower = array_map('strtolower', $current_tags);
            $original_tags_lower = array_map('strtolower', $original_tags);
            sort($current_tags_lower);
            sort($original_tags_lower);

            if ($current_tags_lower !== $original_tags_lower) {
                $this->set_order_tags($order, $current_tags);
                $updates_made[] = 'tags';

                $tag_list = implode(', ', $current_tags);
                /* translators: %s: Current list of order tags */
                $order->add_order_note(sprintf(__('Order tags updated via API. Current tags: %s', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), empty($tag_list) ? 'None' : $tag_list));
            }
        }

        if (!empty($updates_made)) {
            $order->save();
            return new WP_REST_Response([
                'success' => true,
                'message' => sprintf('Order updated successfully. Fields modified: %s', implode(', ', $updates_made)),
                'data' => [
                    'order_id' => $order->get_id(),
                    'status' => dialogpay_get_mapped_status($order->get_status()),
                    'status_label' => wc_get_order_status_name($order->get_status()),
                    'tags' => array_values($this->get_order_tags($order)),
                ]
            ], 200);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'No updates were requested.',
            'data' => [
                'order_id' => $order->get_id(),
                'status' => dialogpay_get_mapped_status($order->get_status()),
                'status_label' => wc_get_order_status_name($order->get_status()),
                'tags' => array_values($order->get_meta('_dialogpay_order_tags') ?: []),
            ]
        ], 200);
    }

    /**
     * Route 3: Cancel Order (POST /order/cancel)
     */
    public function cancel_order(WP_REST_Request $request)
    {
        $order_id = absint($request->get_param('order_id') ?: $request->get_param('id'));

        if (!$order_id) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order ID is required.',
                'data' => null
            ], 400);
        }

        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Order not found.',
                'data' => null
            ], 404);
        }

        $cancel_option = sanitize_text_field($request->get_param('cancel_option') ?: $request->get_param('option'));
        $tags_param = $request->get_param('tags') ?: $request->get_param('cancellation_tags');

        // Normalise cancel option
        $is_tags_only = false;
        if (in_array(strtolower($cancel_option), ['tags_only', '1', 'i', 'tag_only'], true)) {
            $is_tags_only = true;
        }

        // Determine tags to add
        $cancellation_tags = [];
        if (!empty($tags_param)) {
            $cancellation_tags = $this->parse_tags_input($tags_param);
        } else {
            $cancellation_tags = [$is_tags_only ? 'Cancellation Requested' : 'Cancelled'];
        }

        // Apply tags to order
        $current_tags = $this->get_order_tags($order);
        $updated_tags = $this->unique_tags_case_insensitive(array_merge($current_tags, $cancellation_tags));

        $added_tags = array_udiff($updated_tags, $current_tags, 'strcasecmp');

        if (!empty($added_tags)) {
            $this->set_order_tags($order, $updated_tags);
        }

        $message = '';
        if ($is_tags_only) {
            // Option (i): Add tags only
            if (!empty($added_tags)) {
                $tag_list = implode(', ', $added_tags);
                /* translators: %s: List of cancellation tags */
                $order->add_order_note(sprintf(__('Order cancellation tags added via API: %s', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), $tag_list));
                $message = 'Order cancellation tags added successfully.';
            } else {
                $message = 'Order already had the requested cancellation tags.';
            }
        } else {
            // Option (ii): Cancel order and add tags
            if ($order->get_status() !== 'cancelled') {
                $order->update_status('cancelled', __('Cancelled via DialogPay API.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'));
            }
            if (!empty($added_tags)) {
                $tag_list = implode(', ', $added_tags);
                /* translators: %s: List of cancellation tags */
                $order->add_order_note(sprintf(__('Order cancelled and cancellation tags added via API: %s', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'), $tag_list));
            }
            $message = 'Order cancelled successfully.';
        }

        $order->save();

        return new WP_REST_Response([
            'success' => true,
            'message' => $message,
            'data' => [
                'order_id' => $order->get_id(),
                'status' => dialogpay_get_mapped_status($order->get_status()),
                'status_label' => wc_get_order_status_name($order->get_status()),
                'tags' => $updated_tags,
            ]
        ], 200);
    }

    /**
     * Helper to parse tags inputs (which can be array or comma-separated string)
     */
    private function parse_tags_input($tags_input)
    {
        if (is_array($tags_input)) {
            return array_filter(array_map('trim', array_map('sanitize_text_field', $tags_input)));
        } elseif (is_string($tags_input)) {
            return array_filter(array_map('trim', explode(',', sanitize_text_field($tags_input))));
        }
        return [];
    }

    /**
     * Helper to get all order tags safely and robustly.
     */
    private function get_order_tags($order)
    {
        $meta_data = $order->get_meta('_dialogpay_order_tags', false);
        $tags = [];

        if (is_array($meta_data)) {
            foreach ($meta_data as $meta) {
                $val = is_object($meta) && isset($meta->value) ? $meta->value : $meta;
                if (is_array($val)) {
                    $tags = array_merge($tags, $val);
                } elseif (is_string($val) && !empty(trim($val))) {
                    $tags = array_merge($tags, explode(',', $val));
                }
            }
        } elseif (is_string($meta_data) && !empty(trim($meta_data))) {
            $tags = explode(',', $meta_data);
        }

        return $this->unique_tags_case_insensitive($tags);
    }

    /**
     * Helper to set order tags safely, preventing duplicate meta keys.
     */
    private function set_order_tags($order, $tags)
    {
        $unique_tags = $this->unique_tags_case_insensitive($tags);
        $order->delete_meta_data('_dialogpay_order_tags');
        if (!empty($unique_tags)) {
            $order->add_meta_data('_dialogpay_order_tags', $unique_tags, true);
        }
    }

    /**
     * Helper to make tags unique (case-insensitive) and remove empty.
     */
    private function unique_tags_case_insensitive($tags)
    {
        if (!is_array($tags)) {
            // In case it's stored as a comma-separated string by accident
            if (is_string($tags)) {
                $tags = explode(',', $tags);
            } else {
                return [];
            }
        }

        // Flatten array in case of multidimensional arrays
        $flattened = [];
        array_walk_recursive($tags, function ($a) use (&$flattened) {
            $flattened[] = $a;
        });

        $unique_tags = [];
        $lower_tags = [];
        foreach ($flattened as $tag) {
            if (!is_scalar($tag)) {
                continue;
            }

            // Remove standard whitespace
            $tag = trim((string) $tag);
            // Aggressively remove non-breaking spaces and zero-width spaces
            $tag = preg_replace('/[\x00-\x1F\x7F-\x9F\x{200B}\x{00A0}]/u', '', $tag);
            $tag = trim($tag);

            if ($tag === '') {
                continue;
            }

            $ltag = strtolower($tag);
            if (!in_array($ltag, $lower_tags, true)) {
                $lower_tags[] = $ltag;
                $unique_tags[] = $tag;
            }
        }
        return $unique_tags;
    }
}
