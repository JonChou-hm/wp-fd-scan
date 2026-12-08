<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class WooCommerce_Integration {

    public static function init() {
        add_action('woocommerce_new_product', [__CLASS__, 'on_product_save'], 10, 1);
        add_action('woocommerce_update_product', [__CLASS__, 'on_product_save'], 10, 1);
        add_action('woocommerce_product_import_end', [__CLASS__, 'reindex_all_products'], 10, 0);

        add_action('rest_api_init', function () {
            register_rest_route('sentientai-woo/v1', '/webhook', [
                'methods'             => 'POST',
                'callback'            => [__CLASS__, 'rest_webhook_handler'],
                'permission_callback' => '__return_true',
            ]);
        });

        self::register_webhooks();
    }

    public static function on_product_save($product_id) {
        $enabled = get_option('sentient_ai_vector_engine', 'disabled');
        if ($enabled === 'disabled') return;
        self::vectorize_product($product_id);
    }

    public static function rest_webhook_handler($request) {
        $secret = get_option('sentient_ai_woo_webhook_secret', '');
        if (empty($secret)) {
            return new \WP_REST_Response(['error' => 'Webhook secret not configured. Please set a webhook secret in Sentient AI settings.'], 403);
        }

        $sig = $request->get_header('X-WC-Webhook-Signature');
        if (empty($sig)) {
            return new \WP_REST_Response(['error' => 'Missing webhook signature.'], 401);
        }

        $body = $request->get_body();
        $expected = base64_encode(hash_hmac('sha256', $body, $secret, true));
        if (!hash_equals($expected, $sig)) {
            return new \WP_REST_Response(['error' => 'Invalid signature'], 401);
        }

        $payload = $request->get_json_params();
        $event = $request->get_header('X-WC-Webhook-Topic') ?: 'unknown';

        $allowed_prefixes = ['product.', 'order.', 'customer.'];
        $event_allowed = false;
        foreach ($allowed_prefixes as $prefix) {
            if (strpos($event, $prefix) === 0) {
                $event_allowed = true;
                break;
            }
        }
        if (!$event_allowed) {
            Logger::debug_log('[sentientai-woo] Webhook rejected unknown event: ' . $event);
            return new \WP_REST_Response(['error' => 'Unsupported webhook event.'], 400);
        }

        Logger::debug_log('[sentientai-woo] Webhook received: ' . $event . ' — ' . wp_json_encode($payload));

        if (strpos($event, 'product.updated') !== false || strpos($event, 'product.created') !== false) {
            $product_id = intval($payload['id'] ?? 0);
            if ($product_id) self::vectorize_product($product_id);
        }

        do_action('sentientai_woo_webhook', $event, $payload);

        return new \WP_REST_Response(['success' => true], 200);
    }

    public static function is_active() {
        return class_exists('WooCommerce');
    }

    // ===========================================
    //  1. HPOS (High-Performance Order Storage)
    // ===========================================

    public static function get_orders_hpos($args = []) {
        if (!self::is_active()) return [];

        $defaults = [
            'limit'  => 10,
            'status' => ['completed', 'processing', 'on-hold'],
            'order'  => 'DESC',
            'orderby' => 'date',
        ];
        $args = wp_parse_args($args, $defaults);

        // HPOS-compatible — wc_get_orders reads from wc_orders tables
        // when HPOS is enabled, falls back to wp_posts otherwise
        return wc_get_orders($args);
    }

    public static function get_order_hpos($order_id) {
        if (!self::is_active()) return null;
        return wc_get_order($order_id);
    }

    public static function get_order_stats_hpos($days = 30) {
        if (!self::is_active()) return [];

        global $wpdb;
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // Check if HPOS tables exist
        $hpos_table = $wpdb->prefix . 'wc_orders';
        $use_hpos = ($wpdb->get_var("SHOW TABLES LIKE '{$hpos_table}'") === $hpos_table);

        if ($use_hpos) {
            $total_revenue = $wpdb->get_var($wpdb->prepare(
                "SELECT SUM(total_amount) FROM {$wpdb->prefix}wc_orders WHERE date_created_gmt >= %s AND status IN ('completed','processing')",
                $date
            ));
            $order_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE date_created_gmt >= %s",
                $date
            ));
            $by_status = $wpdb->get_results($wpdb->prepare(
                "SELECT status, COUNT(*) as count FROM {$wpdb->prefix}wc_orders WHERE date_created_gmt >= %s GROUP BY status",
                $date
            ));
        } else {
            $total_revenue = $wpdb->get_var($wpdb->prepare(
                "SELECT SUM(meta_value) FROM {$wpdb->postmeta} pm
                 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE p.post_type = 'shop_order' AND p.post_status IN ('wc-completed','wc-processing')
                 AND p.post_date >= %s AND pm.meta_key = '_order_total'",
                $date
            ));
            $order_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_date >= %s",
                $date
            ));
            $by_status = $wpdb->get_results($wpdb->prepare(
                "SELECT REPLACE(post_status, 'wc-', '') as status, COUNT(*) as count FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_date >= %s GROUP BY post_status",
                $date
            ));
        }

        return [
            'total_revenue' => round(floatval($total_revenue), 2),
            'order_count'   => intval($order_count),
            'by_status'     => $by_status ?: [],
            'period_days'   => $days,
            'hpos_active'   => $use_hpos,
        ];
    }

    // ===========================================
    //  2. Product Vectorization (for Local Brain)
    // ===========================================

    public static function vectorize_product($product_id) {
        if (!self::is_active()) return;

        $product = wc_get_product($product_id);
        if (!$product) return;
        if ($product->get_status() !== 'publish') return;

        $rich_text = self::build_product_rich_text($product);
        if (strlen($rich_text) < 20) return;

        $hash = md5($rich_text);

        global $wpdb;
        $vtable = $wpdb->prefix . 'sentient_ai_vectors';
        $existing = $wpdb->get_var($wpdb->prepare("SELECT content_hash FROM {$vtable} WHERE post_id = %d", $product_id));
        if ($existing === $hash) return;

        Vector_DB::store_embedding($product_id, $rich_text, $hash);
    }

    private static function build_product_rich_text($product) {
        $parts = [];

        $parts[] = $product->get_name();
        $parts[] = wp_strip_all_tags($product->get_short_description());
        $parts[] = wp_strip_all_tags($product->get_description());

        $attributes = $product->get_attributes();
        foreach ($attributes as $attr) {
            if (is_object($attr) && $attr->is_taxonomy() && method_exists($attr, 'get_terms')) {
                $terms = $attr->get_terms();
                if ($terms) {
                    $parts[] = implode(' ', wp_list_pluck($terms, 'name'));
                }
            }
        }

        $categories = get_the_terms($product->get_id(), 'product_cat');
        if (is_array($categories)) {
            $parts[] = 'Categories: ' . implode(', ', wp_list_pluck($categories, 'name'));
        }

        $tags = get_the_terms($product->get_id(), 'product_tag');
        if (is_array($tags)) {
            $parts[] = 'Tags: ' . implode(', ', wp_list_pluck($tags, 'name'));
        }

        $parts[] = 'Price: ' . wp_strip_all_tags($product->get_price_html());
        $parts[] = 'SKU: ' . $product->get_sku();
        $parts[] = 'Stock: ' . $product->get_stock_status();

        $reviews = get_comments([
            'post_id' => $product->get_id(),
            'status'  => 'approve',
            'number'  => 10,
            'type'    => 'review',
        ]);
        if (!empty($reviews)) {
            $review_texts = [];
            foreach ($reviews as $review) {
                $review_texts[] = $review->comment_content;
            }
            $parts[] = 'Reviews: ' . implode(' ', $review_texts);
        }

        $product_faqs = get_posts([
            'post_type'      => 'sentient_ai_faq',
            'posts_per_page' => 20,
            's'              => $product->get_name(),
        ]);
        if (!empty($product_faqs)) {
            $faq_texts = [];
            foreach ($product_faqs as $faq) {
                $faq_texts[] = $faq->post_title . ' ' . wp_strip_all_tags($faq->post_content);
            }
            $parts[] = 'FAQs: ' . implode(' ', $faq_texts);
        }

        if ($product->is_type('variable')) {
            $variations = $product->get_available_variations();
            if (!empty($variations)) {
                $var_desc = [];
                foreach (array_slice($variations, 0, 20) as $var) {
                    $attrs = [];
                    foreach ($var['attributes'] as $key => $val) {
                        $attrs[] = str_replace('attribute_', '', $key) . ':' . $val;
                    }
                    $var_desc[] = implode(', ', $attrs) . ' - ' . wp_strip_all_tags(wc_price($var['display_price']));
                }
                $parts[] = 'Variations: ' . implode(' | ', $var_desc);
            }
        }

        $upsells = $product->get_upsell_ids();
        if (!empty($upsells)) {
            $upsell_names = [];
            foreach (array_slice($upsells, 0, 5) as $up_id) {
                $up = wc_get_product($up_id);
                if ($up) $upsell_names[] = $up->get_name();
            }
            if (!empty($upsell_names)) {
                $parts[] = 'Related products: ' . implode(', ', $upsell_names);
            }
        }

        return implode("\n", array_filter($parts));
    }

    public static function reindex_all_products() {
        if (!self::is_active()) return 0;

        $products = wc_get_products([
            'limit'  => -1,
            'status' => 'publish',
            'return' => 'ids',
        ]);

        $count = 0;
        foreach ($products as $product_id) {
            self::vectorize_product($product_id);
            $count++;
        }

        return $count;
    }

    // ===========================================
    //  3. Webhooks for Real-Time Events
    // ===========================================

    public static function register_webhooks() {
        add_action('rest_api_init', function () {
            $events = [
                'woocommerce_order_created'      => 'order_created',
                'woocommerce_order_status_completed' => 'order_completed',
                'woocommerce_order_status_cancelled' => 'order_cancelled',
                'woocommerce_product_updated'     => 'product_updated',
                'woocommerce_product_stock_status_changed' => 'stock_changed',
                'woocommerce_review_created'      => 'review_created',
                'woocommerce_low_stock'           => 'low_stock',
                'woocommerce_no_stock'            => 'no_stock',
            ];

            foreach ($events as $action => $event_name) {
                add_action($action, function (...$args) use ($event_name) {
                    self::handle_webhook_event($event_name, $args);
                }, 10, 3);
            }
        });
    }

    private static function handle_webhook_event($event, $args) {
        $secret = get_option('sentient_ai_woo_webhook_secret', '');
        $enabled = get_option('sentient_ai_woo_webhooks_enabled', false);
        if (!$enabled) return;

        $data = [];

        switch ($event) {
            case 'order_created':
            case 'order_completed':
            case 'order_cancelled':
                $order_id = is_array($args) && isset($args[0]) ? (is_numeric($args[0]) ? $args[0] : (is_object($args[0]) && method_exists($args[0], 'get_id') ? $args[0]->get_id() : 0)) : 0;
                if ($order_id) {
                    $order = wc_get_order($order_id);
                    if ($order) {
                        $data = [
                            'event'     => $event,
                            'order_id'  => $order_id,
                            'status'    => $order->get_status(),
                            'total'     => $order->get_total(),
                            'customer'  => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
                            'items'     => count($order->get_items()),
                            'time'      => current_time('mysql'),
                        ];

                        if ($event === 'order_created') {
                            $data['message'] = sprintf(
                                '🆕 New order #%d from %s — %s (%d items)',
                                $order_id, $data['customer'], wc_price($data['total']), $data['items']
                            );
                        } elseif ($event === 'order_completed') {
                            $data['message'] = sprintf(
                                '✅ Order #%d completed — %s',
                                $order_id, wc_price($data['total'])
                            );
                        } elseif ($event === 'order_cancelled') {
                            $data['message'] = sprintf(
                                '❌ Order #%d cancelled — %s',
                                $order_id, $data['customer']
                            );
                        }
                    }
                }
                break;

            case 'product_updated':
                $product_id = is_array($args) && isset($args[0]) ? (is_numeric($args[0]) ? $args[0] : 0) : 0;
                if ($product_id) {
                    self::vectorize_product($product_id);
                    $data = ['event' => $event, 'product_id' => $product_id, 'time' => current_time('mysql')];
                }
                break;

            case 'stock_changed':
            case 'low_stock':
            case 'no_stock':
                $product_id = is_array($args) && isset($args[0]) ? (is_numeric($args[0]) ? $args[0] : 0) : 0;
                if ($product_id) {
                    self::vectorize_product($product_id);
                    $product = wc_get_product($product_id);
                    $data = [
                        'event'       => $event,
                        'product_id'  => $product_id,
                        'product'     => $product ? $product->get_name() : "Product #{$product_id}",
                        'stock'       => $product ? $product->get_stock_status() : 'unknown',
                        'time'        => current_time('mysql'),
                    ];
                    if ($product) {
                        $data['message'] = sprintf(
                            '%s %s — %s',
                            $event === 'low_stock' ? '⚠️' : ($event === 'no_stock' ? '🚫' : '🔄'),
                            $event === 'low_stock' ? 'Low stock' : ($event === 'no_stock' ? 'Out of stock' : 'Stock changed'),
                            $product->get_name()
                        );
                    }
                }
                break;

            case 'review_created':
                $review_id = is_array($args) && isset($args[0]) ? (is_numeric($args[0]) ? $args[0] : 0) : 0;
                if ($review_id) {
                    $review = get_comment($review_id);
                    if ($review && $review->comment_post_ID) {
                        self::vectorize_product($review->comment_post_ID);
                        $rating = get_comment_meta($review_id, 'rating', true);
                        $data = [
                            'event'      => $event,
                            'review_id'  => $review_id,
                            'product_id' => $review->comment_post_ID,
                            'rating'     => $rating,
                            'content'    => mb_substr($review->comment_content, 0, 200),
                            'time'       => current_time('mysql'),
                        ];
                        if ($rating) {
                            $data['message'] = sprintf(
                                '⭐ New %d-star review on product #%d',
                                $rating, $review->comment_post_ID
                            );
                        }
                    }
                }
                break;
        }

        if (!empty($data)) {
            Logger::debug_log('[sentientai-woo] Webhook event: ' . $event . ' — ' . wp_json_encode($data));

            global $wpdb;
            $log_table = $wpdb->prefix . 'sentient_ai_logs';
            if ($wpdb->get_var("SHOW TABLES LIKE '{$log_table}'") === $log_table) {
                $wpdb->insert(
                    $log_table,
                    ['query_text' => '[woo-webhook] ' . ($data['message'] ?? $event), 'response_text' => wp_json_encode($data), 'source' => 'webhook', 'created_at' => current_time('mysql')]
                );
            }
        }
    }

    public static function get_webhook_endpoints() {
        return rest_url('sentientai-woo/v1/webhook');
    }

    // ===========================================
    //  4. Webhook Settings Page
    // ===========================================

    public static function render_webhook_settings() {
        if (isset($_POST['save_woo_webhooks']) && check_admin_referer('sentientai_woo_webhooks')) {
            update_option('sentient_ai_woo_webhooks_enabled', intval($_POST['sentient_ai_woo_webhooks_enabled'] ?? 0));
            update_option('sentient_ai_woo_webhook_secret', sanitize_text_field($_POST['sentient_ai_woo_webhook_secret'] ?? ''));
        }

        $enabled = get_option('sentient_ai_woo_webhooks_enabled', false);
        $secret = get_option('sentient_ai_woo_webhook_secret', '');
        $endpoint = rest_url('sentientai-woo/v1/webhook');

        ?>
        <div class="sai-card" style="margin-top:20px;">
            <div class="sai-card-hdr">
                <div>
                    <h2><?php esc_html_e('WooCommerce Webhooks', 'sentient-ai'); ?></h2>
                    <p><?php esc_html_e('Real-time events from WooCommerce — orders, stock changes, reviews', 'sentient-ai'); ?></p>
                </div>
            </div>
            <div class="sai-card-body">
                <form method="post">
                    <?php wp_nonce_field('sentientai_woo_webhooks'); ?>
                    <div class="sai-toggle-row">
                        <label class="sai-toggle"><input type="hidden" name="sentient_ai_woo_webhooks_enabled" value="0" /><input type="checkbox" name="sentient_ai_woo_webhooks_enabled" value="1" <?php checked(1, $enabled); ?> /><span></span></label>
                        <div class="sai-toggle-text"><strong><?php esc_html_e('Enable Webhook Events', 'sentient-ai'); ?></strong><span><?php esc_html_e('Log and react to WooCommerce events in real time', 'sentient-ai'); ?></span></div>
                    </div>
                    <div class="sai-field" style="margin-top:16px;">
                        <label class="sai-label"><?php esc_html_e('Webhook Payload URL', 'sentient-ai'); ?></label>
                        <input type="text" class="sai-input" value="<?php echo esc_attr($endpoint); ?>" readonly style="background:#f8fafc;" />
                        <p class="sai-desc">Use this URL when configuring WooCommerce webhooks in WooCommerce → Settings → Advanced → Webhooks.</p>
                    </div>
                    <div class="sai-field">
                        <label class="sai-label"><?php esc_html_e('Webhook Secret', 'sentient-ai'); ?></label>
                        <input type="password" name="sentient_ai_woo_webhook_secret" value="<?php echo esc_attr($secret); ?>" class="sai-input" placeholder="Leave empty to disable signature verification" />
                        <p class="sai-desc">Optional. If set, only requests with a matching X-WC-Webhook-Signature header will be processed.</p>
                    </div>
                    <button type="submit" name="save_woo_webhooks" value="1" class="sai-submit-btn" style="margin-top:16px;">Save</button>
                </form>
            </div>
        </div>
        <?php
    }

    // ===========================================
    //  5. Existing API methods (enhanced)
    // ===========================================

    /**
     * Search products with advanced filtering.
     *
     * @param string $query   Search query.
     * @param array  $filters Optional filters: category, attribute, min_price, max_price, sort, limit.
     * @return array Array of product info arrays.
     */
    public static function search_products($query, $filters = []) {
        if (!self::is_active() || !get_option('sentient_ai_woo_product_info', true)) return [];

        $defaults = [
            'limit'     => 5,
            'status'    => 'publish',
            'orderby'   => 'relevance',
            'order'     => 'DESC',
            'return'    => 'objects',
        ];

        // Parse filters from query if not explicitly provided
        $parsed = self::parse_search_filters($query);
        $filters = wp_parse_args($filters, $parsed);

        $wc_args = [
            'limit'  => intval($filters['limit'] ?? 5),
            'status' => 'publish',
        ];

        // Category filter
        if (!empty($filters['category'])) {
            $cat_term = get_term_by('name', $filters['category'], 'product_cat');
            if (!$cat_term) {
                $cat_term = get_term_by('slug', sanitize_title($filters['category']), 'product_cat');
            }
            if ($cat_term) {
                $wc_args['category'] = [$cat_term->slug];
            }
        }

        // Attribute filters (e.g., color=red, size=large)
        $attribute_filters = [];
        foreach ($filters as $key => $value) {
            if (strpos($key, 'attr_') === 0) {
                $attr_name = str_replace('attr_', '', $key);
                $attribute_filters[$attr_name] = $value;
            }
        }

        // Price range
        if (!empty($filters['min_price'])) {
            $wc_args['min_price'] = floatval($filters['min_price']);
        }
        if (!empty($filters['max_price'])) {
            $wc_args['max_price'] = floatval($filters['max_price']);
        }

        // Sorting
        $sort_map = [
            'price_low'   => ['orderby' => 'price', 'order' => 'ASC'],
            'price_high'  => ['orderby' => 'price', 'order' => 'DESC'],
            'rating'      => ['orderby' => 'rating', 'order' => 'DESC'],
            'popularity'  => ['orderby' => 'popularity', 'order' => 'DESC'],
            'newest'      => ['orderby' => 'date', 'order' => 'DESC'],
            'name'        => ['orderby' => 'title', 'order' => 'ASC'],
            'relevance'   => ['orderby' => 'relevance', 'order' => 'DESC'],
        ];
        $sort = $filters['sort'] ?? 'relevance';
        if (isset($sort_map[$sort])) {
            $wc_args['orderby'] = $sort_map[$sort]['orderby'];
            $wc_args['order'] = $sort_map[$sort]['order'];
        } else {
            $wc_args['orderby'] = 'relevance';
            $wc_args['order'] = 'DESC';
        }

        // Search term (clean of parsed filters)
        $search_term = $filters['clean_query'] ?? $query;
        // Remove filter keywords from search term
        $filter_keywords = ['category:', 'cat:', 'color:', 'size:', 'brand:', 'from:', 'to:', 'under:', 'over:', 'cheaper than:', 'more than:', 'less than:', 'between:'];
        foreach ($filter_keywords as $kw) {
            $search_term = preg_replace('/' . preg_quote($kw, '/') . '\s*\S+/i', '', $search_term);
        }
        $search_term = trim(preg_replace('/\s+/', ' ', $search_term));

        if (!empty($search_term)) {
            $wc_args['s'] = $search_term;
        }

        $products = wc_get_products($wc_args);

        // Apply attribute filters post-query (WC doesn't support all attribute filtering natively)
        if (!empty($attribute_filters) && !empty($products)) {
            $products = array_filter($products, function ($product) use ($attribute_filters) {
                foreach ($attribute_filters as $attr_name => $attr_value) {
                    $found = false;
                    $attrs = $product->get_attributes();
                    foreach ($attrs as $key => $attr) {
                        $normalized_key = str_replace('pa_', '', $key);
                        if (strtolower($normalized_key) === strtolower($attr_name)) {
                            if (is_object($attr) && $attr->is_taxonomy()) {
                                $terms = wc_get_product_terms($product->get_id(), $key, ['fields' => 'names']);
                                foreach ($terms as $term) {
                                    if (strtolower($term) === strtolower($attr_value)) {
                                        $found = true;
                                        break 2;
                                    }
                                }
                            } else {
                                $values = is_array($attr) ? $attr : [$attr];
                                foreach ($values as $v) {
                                    if (strtolower($v) === strtolower($attr_value)) {
                                        $found = true;
                                        break 2;
                                    }
                                }
                            }
                        }
                    }
                    if (!$found) return false;
                }
                return true;
            });
            $products = array_values($products);
        }

        // SKU fallback if no results
        if (empty($products) && preg_match('/\b([A-Z0-9\-]{6,})\b/i', $query, $sku_match)) {
            $sku_id = wc_get_product_id_by_sku($sku_match[1]);
            if ($sku_id) {
                $sku_product = wc_get_product($sku_id);
                if ($sku_product) $products = [$sku_product];
            }
        }

        // Build results
        $results = [];
        foreach (array_slice($products, 0, intval($filters['limit'] ?? 5)) as $product) {
            $results[] = self::get_product_info($product->get_name(), $product);
        }

        return $results;
    }

    /**
     * Parse natural language filters from a search query.
     *
     * @param string $query User query.
     * @return array Parsed filters.
     */
    private static function parse_search_filters($query) {
        $filters = ['clean_query' => $query];

        // Category: "in Electronics", "from Shoes", "cat clothing"
        if (preg_match('/(?:in|from|cat|category|section)\s+(.+?)(?:\s+(?:under|over|between|with|color|size|brand|sort)|$)/i', $query, $m)) {
            $filters['category'] = trim($m[1]);
        }

        // Color: "red", "blue shoes", "color black"
        if (preg_match('/(?:color|colour|colored?)\s+(\w+)/i', $query, $m)) {
            $filters['attr_color'] = strtolower($m[1]);
        } elseif (preg_match('/\b(red|blue|green|black|white|yellow|orange|purple|pink|brown|grey|gray|navy|beige|gold|silver|teal|maroon|olive|coral|ivory|turquoise|lavender|magenta|cyan|bronze)\b/i', $query, $m)) {
            $filters['attr_color'] = strtolower($m[1]);
        }

        // Size: "size large", "size 10", "in size medium"
        if (preg_match('/(?:size|sz)\s+(\w+)/i', $query, $m)) {
            $filters['attr_size'] = strtolower($m[1]);
        }

        // Brand: "brand Nike", "from Adidas"
        if (preg_match('/(?:brand|by|from)\s+(Nike|Adidas|Puma|Reebok|Gucci|Prada|Zara|H&M|Samsung|Apple|Sony|LG|Canon|Nikon|Dyson|Under\s*Armour|New\s*Balance|ASICS|Converse|Vans|Levis|North\s*Face|Patagonia)/i', $query, $m)) {
            $filters['attr_brand'] = strtolower(str_replace(' ', '', $m[1]));
        }

        // Price: "under $50", "over $100", "between $20 and $100", "cheaper than $30"
        if (preg_match('/(?:under|less than|cheaper than|max|maximum)\s*\$?(\d+(?:\.\d{2})?)/i', $query, $m)) {
            $filters['max_price'] = floatval($m[1]);
        }
        if (preg_match('/(?:over|more than|above|min|minimum)\s*\$?(\d+(?:\.\d{2})?)/i', $query, $m)) {
            $filters['min_price'] = floatval($m[1]);
        }
        if (preg_match('/between\s*\$?(\d+(?:\.\d{2})?)\s*(?:and|to|-)\s*\$?(\d+(?:\.\d{2})?)/i', $query, $m)) {
            $filters['min_price'] = floatval($m[1]);
            $filters['max_price'] = floatval($m[2]);
        }

        // Sort: "sort by price", "cheapest first", "most expensive", "highest rated", "newest"
        if (preg_match('/sort(?:ed)?\s+(?:by\s+)?price\s*(low|high|cheap|expensive)?/i', $query, $m)) {
            $filters['sort'] = (isset($m[1]) && strtolower($m[1]) === 'high') ? 'price_high' : 'price_low';
        } elseif (preg_match('/(?:cheapest|lowest|budget|affordable)/i', $query)) {
            $filters['sort'] = 'price_low';
        } elseif (preg_match('/(?:most\s+expensive|premium|priciest)/i', $query)) {
            $filters['sort'] = 'price_high';
        } elseif (preg_match('/(?:highest\s+rated|best\s+reviewed|top\s+rated)/i', $query)) {
            $filters['sort'] = 'rating';
        } elseif (preg_match('/(?:newest|new\s+arrivals|latest)/i', $query)) {
            $filters['sort'] = 'newest';
        } elseif (preg_match('/(?:best\s+sellers?|most\s+popular|popular|trending)/i', $query)) {
            $filters['sort'] = 'popularity';
        }

        // Limit: "top 3", "show 10", "first 5"
        if (preg_match('/(?:top|show|first|get|find|search)\s+(\d+)/i', $query, $m)) {
            $filters['limit'] = min(20, max(1, intval($m[1])));
        }

        return $filters;
    }

    /**
     * Compare multiple products side by side.
     *
     * @param array $product_ids Array of product IDs or names to compare.
     * @return array Comparison data.
     */
    public static function compare_products($product_ids) {
        if (!self::is_active() || !get_option('sentient_ai_woo_product_info', true)) return [];

        $products = [];
        foreach ($product_ids as $id_or_name) {
            $product = null;
            if (is_numeric($id_or_name)) {
                $product = wc_get_product(intval($id_or_name));
            }
            if (!$product) {
                $found = wc_get_products(['limit' => 1, 'status' => 'publish', 's' => $id_or_name]);
                if (!empty($found)) $product = $found[0];
            }
            if ($product) {
                $products[] = $product;
            }
        }

        if (count($products) < 2) {
            return ['error' => __('Need at least 2 products to compare.', 'sentient-ai')];
        }

        // Collect all attribute keys
        $all_attrs = [];
        foreach ($products as $product) {
            foreach ($product->get_attributes() as $key => $attr) {
                $normalized = str_replace('pa_', '', $key);
                if (!isset($all_attrs[$normalized])) {
                    $all_attrs[$normalized] = [];
                }
            }
        }

        // Build comparison rows
        $comparison = [
            'products' => [],
            'attributes' => array_keys($all_attrs),
            'rows' => [],
        ];

        foreach ($products as $product) {
            $comparison['products'][] = [
                'id'         => $product->get_id(),
                'name'       => $product->get_name(),
                'price'      => $product->get_price_html(),
                'raw_price'  => (float) $product->get_price(),
                'image'      => wp_get_attachment_url($product->get_image_id()),
                'url'        => $product->get_permalink(),
                'stock'      => $product->get_stock_status(),
                'sku'        => $product->get_sku(),
                'rating'     => self::get_product_rating($product),
                'categories' => self::get_product_categories($product),
            ];
        }

        // Price comparison
        $prices = array_column($comparison['products'], 'raw_price');
        $comparison['rows']['price'] = [
            'label' => __('Price', 'sentient-ai'),
            'values' => array_column($comparison['products'], 'price'),
            'best' => array_search(min($prices), $prices),
        ];

        // Stock comparison
        $comparison['rows']['stock'] = [
            'label' => __('Availability', 'sentient-ai'),
            'values' => array_map(function ($p) {
                return $p['stock'] === 'instock' ? __('In Stock', 'sentient-ai') : __('Out of Stock', 'sentient-ai');
            }, $comparison['products']),
        ];

        // Rating comparison
        $ratings = array_column(array_column($comparison['products'], 'rating'), 'average');
        $comparison['rows']['rating'] = [
            'label' => __('Rating', 'sentient-ai'),
            'values' => array_map(function ($r) {
                return $r > 0 ? number_format($r, 1) . '/5' : __('No reviews', 'sentient-ai');
            }, $ratings),
            'best' => array_search(max($ratings), $ratings),
        ];

        // Attribute comparisons
        foreach ($all_attrs as $attr_key => $none) {
            $values = [];
            foreach ($products as $product) {
                $attrs = $product->get_attributes();
                if (isset($attrs[$attr_key])) {
                    $attr = $attrs[$attr_key];
                    if (is_object($attr) && $attr->is_taxonomy()) {
                        $terms = wc_get_product_terms($product->get_id(), $attr_key, ['fields' => 'names']);
                        $values[] = implode(', ', $terms) ?: '—';
                    } else {
                        $vals = is_array($attr) ? $attr : [$attr];
                        $values[] = implode(', ', $vals) ?: '—';
                    }
                } else {
                    $values[] = '—';
                }
            }
            $comparison['rows'][$attr_key] = [
                'label' => ucfirst(str_replace('_', ' ', $attr_key)),
                'values' => $values,
            ];
        }

        // Category comparison
        $comparison['rows']['categories'] = [
            'label' => __('Categories', 'sentient-ai'),
            'values' => array_map(function ($p) {
                return implode(', ', $p['categories']) ?: '—';
            }, $comparison['products']),
        ];

        return $comparison;
    }

    /**
     * Get product suggestions based on partial input.
     *
     * @param string $input Partial search input.
     * @param int    $limit Max results.
     * @return array Suggested products.
     */
    public static function suggest_products($input, $limit = 5) {
        if (!self::is_active() || !get_option('sentient_ai_woo_product_info', true)) return [];

        $products = wc_get_products([
            'limit'  => $limit,
            'status' => 'publish',
            's'      => $input,
            'return' => 'objects',
        ]);

        $suggestions = [];
        foreach ($products as $product) {
            $suggestions[] = [
                'id'    => $product->get_id(),
                'name'  => $product->get_name(),
                'price' => $product->get_price_html(),
                'url'   => $product->get_permalink(),
                'image' => wp_get_attachment_url($product->get_image_id()),
            ];
        }

        return $suggestions;
    }

    /**
     * Get available filter options for the store.
     *
     * @return array Available categories, attributes, and price range.
     */
    public static function get_store_filters() {
        if (!self::is_active()) return [];

        // Categories
        $categories = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'fields'     => 'names',
        ]);

        // Global attributes
        $attributes = [];
        $attr_taxonomies = get_object_taxonomies('product', 'objects');
        foreach ($attr_taxonomies as $tax) {
            if (strpos($tax->name, 'pa_') === 0) {
                $attr_name = str_replace('pa_', '', $tax->name);
                $terms = get_terms([
                    'taxonomy'   => $tax->name,
                    'hide_empty' => true,
                    'fields'     => 'names',
                ]);
                if (!is_wp_error($terms) && !empty($terms)) {
                    $attributes[$attr_name] = $terms;
                }
            }
        }

        // Price range
        global $wpdb;
        $min_price = $wpdb->get_var("SELECT MIN(CAST(meta_value AS DECIMAL(10,2))) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'product' AND p.post_status = 'publish' AND pm.meta_key = '_price'");
        $max_price = $wpdb->get_var("SELECT MAX(CAST(meta_value AS DECIMAL(10,2))) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'product' AND p.post_status = 'publish' AND pm.meta_key = '_price'");

        return [
            'categories'  => is_wp_error($categories) ? [] : $categories,
            'attributes'  => $attributes,
            'price_range' => [
                'min' => floatval($min_price),
                'max' => floatval($max_price),
            ],
        ];
    }

    /**
     * Detect if a query is a comparison request.
     *
     * @param string $query User query.
     * @return array|false Array of product identifiers to compare, or false.
     */
    public static function detect_comparison_query($query) {
        // "compare X and Y", "X vs Y", "difference between X and Y", "which is better X or Y"
        $patterns = [
            '/compare\s+(.+?)\s+and\s+(.+)/i',
            '/(.+?)\s+vs\.?\s+(.+)/i',
            '/(.+?)\s+versus\s+(.+)/i',
            '/difference\s+between\s+(.+?)\s+and\s+(.+)/i',
            '/which\s+(?:is\s+)?(?:better|cheaper|best)\s*,?\s*(.+?)\s+or\s+(.+)/i',
            '/(.+?)\s+or\s+(.+?)(?:\s*\?|$)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $query, $matches)) {
                $products = array_map('trim', [$matches[1], $matches[2]]);
                // Validate they look like product names (not too long, not common words)
                $stop_words = ['this', 'that', 'it', 'they', 'them', 'what', 'how', 'which', 'where', 'when', 'who', 'why'];
                $products = array_filter($products, function ($p) use ($stop_words) {
                    $words = explode(' ', strtolower($p));
                    return count($words) <= 6 && !in_array($p, $stop_words);
                });
                if (count($products) >= 2) {
                    return array_values($products);
                }
            }
        }

        return false;
    }

    /**
     * Detect if a query is a filtered search request.
     *
     * @param string $query User query.
     * @return bool True if the query contains filter indicators.
     */
    public static function is_filtered_search($query) {
        $filter_indicators = [
            '/\b(?:under|over|between|from|in|cat|category|color|colour|size|brand|sort|cheapest|most\s+expensive|highest\s+rated|newest|popular|top\s+\d+)\b/i',
            '/\$\d+/',
            '/\b(?:red|blue|green|black|white|yellow|orange|purple|pink|brown|grey|gray|navy|beige|gold|silver)\b/i',
        ];

        foreach ($filter_indicators as $pattern) {
            if (preg_match($pattern, $query)) {
                return true;
            }
        }

        return false;
    }

    public static function get_product_info($query, $product = null) {
        if (!self::is_active() || !get_option('sentient_ai_woo_product_info', true)) return null;

        $product = self::find_product($query);
        if (!$product) return null;

        return [
            'name'        => $product->get_name(),
            'price'       => $product->get_price_html(),
            'description' => wp_trim_words(wp_strip_all_tags($product->get_short_description()), 50),
            'stock'       => $product->get_stock_status(),
            'sku'         => $product->get_sku(),
            'url'         => $product->get_permalink(),
            'category'    => self::get_product_categories($product),
            'rating'      => self::get_product_rating($product),
            'attributes'  => self::get_product_attributes_flat($product),
        ];
    }

    private static function find_product($query) {
        $products = wc_get_products(['limit' => 1, 'status' => 'publish', 'orderby' => 'relevance', 's' => $query]);
        if (!empty($products)) return $products[0];

        if (preg_match('/\b(\d{6,})\b/', $query, $matches)) {
            $product_id = wc_get_product_id_by_sku($matches[1]);
            if ($product_id) return wc_get_product($product_id);
        }

        return null;
    }

    private static function get_product_categories($product) {
        $terms = get_the_terms($product->get_id(), 'product_cat');
        return is_array($terms) ? wp_list_pluck($terms, 'name') : [];
    }

    private static function get_product_attributes_flat($product) {
        $attrs = $product->get_attributes();
        $flat = [];
        foreach ($attrs as $key => $attr) {
            if (is_object($attr) && $attr->is_taxonomy()) {
                $terms = wc_get_product_terms($product->get_id(), $key, ['fields' => 'names']);
                if (!empty($terms)) $flat[str_replace('pa_', '', $key)] = implode(', ', $terms);
            } else {
                $flat[str_replace('pa_', '', $key)] = $attr;
            }
        }
        return $flat;
    }

    private static function get_product_rating($product) {
        return ['average' => $product->get_average_rating(), 'count' => $product->get_rating_count()];
    }

    public static function get_order_info($query) {
        if (!self::is_active() || !get_option('sentient_ai_woo_order_status', false)) return null;

        if (!preg_match('/(?:order|order\s*number|#)\s*(\d+)/i', $query, $matches)) return null;

        $order_id = intval($matches[1]);
        $order = wc_get_order($order_id);
        if (!$order || !is_a($order, 'WC_Order')) return null;

        // Order details are personal data: only show them to the customer who placed the order.
        if (!self::visitor_can_view_order($order, $query)) {
            return ['id' => $order_id, 'needs_verification' => true];
        }

        return [
            'id'     => $order->get_id(),
            'status' => $order->get_status(),
            'total'  => $order->get_formatted_order_total(),
            'date'   => $order->get_date_created() ? $order->get_date_created()->format('M j, Y') : '',
            'items'  => self::get_order_items($order),
        ];
    }

    /**
     * Whether the current visitor may see this order in the chat.
     *
     * Allowed: the logged-in customer who owns the order, a shop manager, or a visitor whose
     * message contains the billing email used for the order.
     *
     * @param \WC_Order $order Order being asked about.
     * @param string    $query The visitor's chat message.
     * @return bool
     */
    private static function visitor_can_view_order($order, $query) {
        $user_id = get_current_user_id();
        if ($user_id) {
            if ((int) $order->get_customer_id() === (int) $user_id) return true;
            if (current_user_can('manage_woocommerce')) return true;
        }

        $billing_email = strtolower(trim((string) $order->get_billing_email()));
        if ($billing_email === '') return false;

        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', (string) $query, $found)) {
            foreach ($found[0] as $email) {
                if (hash_equals($billing_email, strtolower($email))) return true;
            }
        }
        return false;
    }

    private static function get_order_items($order) {
        $items = [];
        foreach ($order->get_items() as $item) {
            $items[] = ['name' => $item->get_name(), 'quantity' => $item->get_quantity(), 'total' => $item->get_total()];
        }
        return $items;
    }

    public static function get_recommendations($query, $limit = 3) {
        if (!self::is_active() || !get_option('sentient_ai_woo_recommendations', false)) return [];

        $products = wc_get_products(['limit' => $limit, 'status' => 'publish', 'orderby' => 'popularity', 'order' => 'DESC']);
        $recommendations = [];
        foreach ($products as $product) {
            $recommendations[] = [
                'name'  => $product->get_name(),
                'price' => $product->get_price_html(),
                'url'   => $product->get_permalink(),
                'image' => wp_get_attachment_url($product->get_image_id()),
            ];
        }
        return $recommendations;
    }

    public static function get_cart_info() {
        if (!self::is_active() || !get_option('sentient_ai_woo_cart_info', false)) return null;
        if (!function_exists('WC') || !WC()->cart) return null;

        $cart = WC()->cart;
        return [
            'items'    => $cart->get_cart_contents_count(),
            'subtotal' => $cart->get_cart_subtotal(),
            'total'    => $cart->get_cart_total(),
            'empty'    => $cart->is_empty(),
        ];
    }

    public static function get_woo_stats() {
        if (!self::is_active()) return null;

        return array_merge(
            [
                'products'   => count(wc_get_products(['limit' => -1, 'status' => 'publish', 'return' => 'ids'])),
                'categories' => wp_count_terms('product_cat', ['hide_empty' => false]),
            ],
            self::get_order_stats_hpos(30)
        );
    }

    public static function format_product_response($product_info) {
        $response = "📦 " . $product_info['name'] . "\n\n";
        $response .= "💰 Price: " . $product_info['price'] . "\n";
        if (!empty($product_info['sku'])) $response .= "🔑 SKU: " . $product_info['sku'] . "\n";

        if (!empty($product_info['stock'])) {
            $response .= "📦 Stock: " . ($product_info['stock'] === 'instock' ? '✅ In Stock' : '❌ Out of Stock') . "\n";
        }
        if (!empty($product_info['description'])) $response .= "\n" . $product_info['description'] . "\n";
        if (!empty($product_info['attributes'])) {
            $response .= "\nAttributes:\n";
            foreach ($product_info['attributes'] as $key => $val) {
                $response .= "• " . ucfirst(str_replace('_', ' ', $key)) . ": " . $val . "\n";
            }
        }
        if (!empty($product_info['rating']['count'])) {
            $response .= "\n⭐ " . $product_info['rating']['average'] . " (" . $product_info['rating']['count'] . " reviews)\n";
        }
        $response .= "\n🔗 " . $product_info['url'];
        return $response;
    }

    /**
     * Format multiple product results into a readable response.
     *
     * @param array  $products Array of product info arrays.
     * @param string $query    Original search query.
     * @return string Formatted response.
     */
    public static function format_multi_product_response($products, $query = '') {
        if (empty($products)) {
            return "🔍 No products found matching your criteria.";
        }

        $count = count($products);
        $response = "🔍 Found {$count} product" . ($count !== 1 ? 's' : '') . ":\n\n";

        foreach ($products as $index => $product) {
            $num = $index + 1;
            $response .= "**{$num}. {$product['name']}**\n";
            $response .= "   💰 {$product['price']}\n";

            if (!empty($product['stock'])) {
                $stock_icon = $product['stock'] === 'instock' ? '✅' : '❌';
                $response .= "   📦 {$stock_icon} " . ($product['stock'] === 'instock' ? 'In Stock' : 'Out of Stock') . "\n";
            }

            if (!empty($product['rating']['count'])) {
                $response .= "   ⭐ {$product['rating']['average']} ({$product['rating']['count']} reviews)\n";
            }

            if (!empty($product['categories'])) {
                $response .= "   📂 " . implode(', ', $product['categories']) . "\n";
            }

            $response .= "   🔗 {$product['url']}\n\n";
        }

        if ($count >= 5) {
            $response .= "_Showing top {$count} results. Ask me to filter by price, color, size, or category for more specific options._";
        }

        return $response;
    }

    /**
     * Format a product comparison into a readable response.
     *
     * @param array $comparison Comparison data from compare_products().
     * @return string Formatted response.
     */
    public static function format_comparison_response($comparison) {
        if (empty($comparison['products']) || count($comparison['products']) < 2) {
            return "⚖️ Need at least 2 products to compare.";
        }

        $products = $comparison['products'];
        $names = array_column($products, 'name');
        $response = "⚖️ **Comparing:** " . implode(' vs ', $names) . "\n\n";

        // Price comparison
        if (isset($comparison['rows']['price'])) {
            $price_row = $comparison['rows']['price'];
            $response .= "💰 **Price:**\n";
            foreach ($products as $i => $product) {
                $marker = ($price_row['best'] === $i) ? ' 👈 Best Value' : '';
                $response .= "   • {$product['name']}: {$product['price']}{$marker}\n";
            }
            $response .= "\n";
        }

        // Rating comparison
        if (isset($comparison['rows']['rating'])) {
            $rating_row = $comparison['rows']['rating'];
            $response .= "⭐ **Rating:**\n";
            foreach ($products as $i => $product) {
                $marker = ($rating_row['best'] === $i) ? ' 👈 Best Rated' : '';
                $rating = $product['rating'];
                $rating_text = $rating['average'] > 0
                    ? "{$rating['average']}/5 ({$rating['count']} reviews)"
                    : "No reviews";
                $response .= "   • {$product['name']}: {$rating_text}{$marker}\n";
            }
            $response .= "\n";
        }

        // Stock comparison
        if (isset($comparison['rows']['stock'])) {
            $response .= "📦 **Availability:**\n";
            foreach ($products as $i => $product) {
                $stock = $product['stock'] === 'instock' ? '✅ In Stock' : '❌ Out of Stock';
                $response .= "   • {$product['name']}: {$stock}\n";
            }
            $response .= "\n";
        }

        // Attribute comparisons
        foreach ($comparison['rows'] as $key => $row) {
            if (in_array($key, ['price', 'rating', 'stock', 'categories'])) continue;
            $response .= "🏷️ **{$row['label']}:**\n";
            foreach ($products as $i => $product) {
                $value = $row['values'][$i] ?? '—';
                $response .= "   • {$product['name']}: {$value}\n";
            }
            $response .= "\n";
        }

        // Links
        $response .= "🔗 **Links:**\n";
        foreach ($products as $product) {
            $response .= "   • {$product['name']}: {$product['url']}\n";
        }

        return $response;
    }

    // ===========================================
    //  SEO/GEO/AEO Response Formatting
    // ===========================================

    /**
     * Generate SEO-optimized HTML response for a single product.
     * Designed for featured snippet extraction and AI assistant consumption.
     *
     * @param array $product_info Product data from get_product_info().
     * @return string HTML response optimized for SEO/AEO.
     */
    public static function format_product_response_html($product_info) {
        $html = '<div class="sentient-ai-product" itemscope itemtype="https://schema.org/Product">';
        $html .= '<h3 itemprop="name">' . esc_html($product_info['name']) . '</h3>';

        // Direct answer for featured snippets (AEO-optimized)
        $answer = sprintf(
            'The %s costs %s and is currently %s.',
            $product_info['name'],
            wp_strip_all_tags($product_info['price']),
            ($product_info['stock'] === 'instock') ? 'in stock' : 'out of stock'
        );
        $html .= '<p class="sentient-ai-answer" itemprop="description">' . esc_html($answer) . '</p>';

        // Structured data for search engines
        $html .= '<div class="sentient-ai-details">';
        $html .= '<p><strong>Price:</strong> <span itemprop="offers" itemscope itemtype="https://schema.org/Offer">';
        $html .= '<span itemprop="price" content="' . esc_attr($product_info['raw_price'] ?? '') . '">';
        $html .= esc_html($product_info['price']);
        $html .= '</span></span></p>';

        if (!empty($product_info['sku'])) {
            $html .= '<p><strong>SKU:</strong> <span itemprop="sku">' . esc_html($product_info['sku']) . '</span></p>';
        }

        if (!empty($product_info['stock'])) {
            $availability = ($product_info['stock'] === 'instock')
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock';
            $html .= '<p><strong>Availability:</strong> <span itemprop="availability" content="' . $availability . '">';
            $html .= ($product_info['stock'] === 'instock') ? '✅ In Stock' : '❌ Out of Stock';
            $html .= '</span></p>';
        }

        if (!empty($product_info['rating']['count'])) {
            $html .= '<p><strong>Rating:</strong> <span itemprop="aggregateRating" itemscope itemtype="https://schema.org/AggregateRating">';
            $html .= '<span itemprop="ratingValue">' . esc_html($product_info['rating']['average']) . '</span>/5 ';
            $html .= '(<span itemprop="reviewCount">' . esc_html($product_info['rating']['count']) . '</span> reviews)';
            $html .= '</span></p>';
        }

        if (!empty($product_info['categories'])) {
            $html .= '<p><strong>Category:</strong> ' . esc_html(implode(', ', $product_info['categories'])) . '</p>';
        }

        if (!empty($product_info['attributes'])) {
            $html .= '<ul class="sentient-ai-attributes">';
            foreach ($product_info['attributes'] as $key => $val) {
                $html .= '<li><strong>' . esc_html(ucfirst(str_replace('_', ' ', $key))) . ':</strong> ' . esc_html($val) . '</li>';
            }
            $html .= '</ul>';
        }

        $html .= '</div>';
        $html .= '<p><a href="' . esc_url($product_info['url']) . '" itemprop="url">View Product →</a></p>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Generate SEO-optimized HTML response for multiple products.
     * Designed for featured snippet extraction (ordered list format).
     *
     * @param array  $products Array of product info arrays.
     * @param string $query    Original search query.
     * @return string HTML response optimized for SEO/AEO.
     */
    public static function format_multi_product_response_html($products, $query = '') {
        if (empty($products)) {
            return '<p class="sentient-ai-no-results">No products found matching your criteria.</p>';
        }

        $count = count($products);

        // AEO-optimized direct answer (featured snippet format)
        $html = '<div class="sentient-ai-product-list">';
        $html .= '<h3>Top ' . $count . ' Products' . (!empty($query) ? ' for "' . esc_html($query) . '"' : '') . '</h3>';
        $html .= '<ol class="sentient-ai-product-list-items" itemscope itemtype="https://schema.org/ItemList">';

        foreach ($products as $index => $product) {
            $position = $index + 1;
            $html .= '<li class="sentient-ai-product-item" itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">';
            $html .= '<div itemprop="item" itemscope itemtype="https://schema.org/Product">';
            $html .= '<strong itemprop="name"><a href="' . esc_url($product['url']) . '" itemprop="url">' . esc_html($product['name']) . '</a></strong>';
            $html .= ' — ' . wp_strip_all_tags($product['price']);

            if (!empty($product['rating']['count'])) {
                $html .= ' (⭐ ' . esc_html($product['rating']['average']) . '/5, ' . esc_html($product['rating']['count']) . ' reviews)';
            }

            if (!empty($product['stock'])) {
                $html .= ' — ' . (($product['stock'] === 'instock') ? '✅ In Stock' : '❌ Out of Stock');
            }

            $html .= '<meta itemprop="position" content="' . $position . '">';
            $html .= '</div>';
            $html .= '</li>';
        }

        $html .= '</ol>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Generate SEO-optimized HTML response for product comparison.
     * Designed for featured snippet extraction (table format).
     *
     * @param array $comparison Comparison data from compare_products().
     * @return string HTML response optimized for SEO/AEO.
     */
    public static function format_comparison_response_html($comparison) {
        if (empty($comparison['products']) || count($comparison['products']) < 2) {
            return '<p>Need at least 2 products to compare.</p>';
        }

        $products = $comparison['products'];
        $names = array_column($products, 'name');

        // AEO-optimized direct answer
        $html = '<div class="sentient-ai-comparison">';
        $html .= '<h3>Comparison: ' . esc_html(implode(' vs ', $names)) . '</h3>';

        // Direct answer sentence for featured snippets
        if (isset($comparison['rows']['price'])) {
            $prices = array_column($products, 'raw_price');
            $cheapest_idx = array_search(min($prices), $prices);
            $html .= '<p class="sentient-ai-answer">';
            $html .= esc_html($products[$cheapest_idx]['name']) . ' is the most affordable at ' . wp_strip_all_tags($products[$cheapest_idx]['price']);
            $html .= '.</p>';
        }

        // Comparison table (featured snippet format)
        $html .= '<table class="sentient-ai-comparison-table" itemscope itemtype="https://schema.org/ItemList">';

        // Table header
        $html .= '<thead><tr><th>Feature</th>';
        foreach ($products as $product) {
            $html .= '<th itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">';
            $html .= '<span itemprop="item" itemscope itemtype="https://schema.org/Product">';
            $html .= '<span itemprop="name">' . esc_html($product['name']) . '</span>';
            $html .= '</span></th>';
        }
        $html .= '</tr></thead>';

        // Table body
        $html .= '<tbody>';

        // Price row
        if (isset($comparison['rows']['price'])) {
            $html .= '<tr><td><strong>Price</strong></td>';
            foreach ($products as $i => $product) {
                $best = ($comparison['rows']['price']['best'] === $i) ? ' class="best-value"' : '';
                $html .= '<td' . $best . '>' . wp_strip_all_tags($product['price']);
                if ($best) $html .= ' 👈';
                $html .= '</td>';
            }
            $html .= '</tr>';
        }

        // Rating row
        if (isset($comparison['rows']['rating'])) {
            $html .= '<tr><td><strong>Rating</strong></td>';
            foreach ($products as $i => $product) {
                $rating = $product['rating'];
                $rating_text = $rating['average'] > 0
                    ? $rating['average'] . '/5 (' . $rating['count'] . ' reviews)'
                    : 'No reviews';
                $best = ($comparison['rows']['rating']['best'] === $i) ? ' class="best-value"' : '';
                $html .= '<td' . $best . '>' . $rating_text;
                if ($best) $html .= ' 👈';
                $html .= '</td>';
            }
            $html .= '</tr>';
        }

        // Stock row
        if (isset($comparison['rows']['stock'])) {
            $html .= '<tr><td><strong>Availability</strong></td>';
            foreach ($products as $product) {
                $stock = ($product['stock'] === 'instock') ? '✅ In Stock' : '❌ Out of Stock';
                $html .= '<td>' . $stock . '</td>';
            }
            $html .= '</tr>';
        }

        // Attribute rows
        foreach ($comparison['rows'] as $key => $row) {
            if (in_array($key, ['price', 'rating', 'stock', 'categories'])) continue;
            $html .= '<tr><td><strong>' . esc_html($row['label']) . '</strong></td>';
            foreach ($products as $i => $product) {
                $value = $row['values'][$i] ?? '—';
                $html .= '<td>' . esc_html($value) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';

        // Links
        $html .= '<div class="sentient-ai-comparison-links">';
        foreach ($products as $product) {
            $html .= '<p><a href="' . esc_url($product['url']) . '">' . esc_html($product['name']) . ' →</a></p>';
        }
        $html .= '</div>';

        $html .= '</div>';

        return $html;
    }

    /**
     * Generate JSON-LD schema for product search results.
     * Output this as a <script type="application/ld+json"> tag.
     *
     * @param array $products Array of product info arrays.
     * @param string $query   Search query.
     * @return string JSON-LD schema string.
     */
    public static function generate_product_list_schema($products, $query = '') {
        if (empty($products)) return '';

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => 'Product Search Results' . (!empty($query) ? ' for "' . $query . '"' : ''),
            'numberOfItems' => count($products),
            'itemListElement' => [],
        ];

        foreach ($products as $index => $product) {
            $item = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'item' => [
                    '@type' => 'Product',
                    'name' => $product['name'],
                    'url' => $product['url'],
                ],
            ];

            if (!empty($product['price'])) {
                $raw_price = $product['raw_price'] ?? 0;
                $item['item']['offers'] = [
                    '@type' => 'Offer',
                    'price' => $raw_price,
                    'priceCurrency' => get_woocommerce_currency(),
                    'availability' => ($product['stock'] === 'instock')
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                ];
            }

            if (!empty($product['rating']['count'])) {
                $item['item']['aggregateRating'] = [
                    '@type' => 'AggregateRating',
                    'ratingValue' => $product['rating']['average'],
                    'reviewCount' => $product['rating']['count'],
                ];
            }

            if (!empty($product['sku'])) {
                $item['item']['sku'] = $product['sku'];
            }

            $schema['itemListElement'][] = $item;
        }

        return wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * Generate JSON-LD schema for product comparison.
     *
     * @param array $comparison Comparison data from compare_products().
     * @return string JSON-LD schema string.
     */
    public static function generate_comparison_schema($comparison) {
        if (empty($comparison['products']) || count($comparison['products']) < 2) return '';

        $products = $comparison['products'];
        $names = array_column($products, 'name');

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => 'Product Comparison: ' . implode(' vs ', $names),
            'numberOfItems' => count($products),
            'itemListElement' => [],
        ];

        foreach ($products as $index => $product) {
            $item = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'item' => [
                    '@type' => 'Product',
                    'name' => $product['name'],
                    'url' => $product['url'],
                ],
            ];

            if (!empty($product['raw_price'])) {
                $item['item']['offers'] = [
                    '@type' => 'Offer',
                    'price' => $product['raw_price'],
                    'priceCurrency' => get_woocommerce_currency(),
                    'availability' => ($product['stock'] === 'instock')
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                ];
            }

            if (!empty($product['rating']['count'])) {
                $item['item']['aggregateRating'] = [
                    '@type' => 'AggregateRating',
                    'ratingValue' => $product['rating']['average'],
                    'reviewCount' => $product['rating']['count'],
                ];
            }

            $schema['itemListElement'][] = $item;
        }

        return wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    public static function format_order_response($order_info) {
        if (!empty($order_info['needs_verification'])) {
            if (is_user_logged_in()) {
                return __('I could not find that order on your account. Please check the order number, or send it together with the billing email used at checkout.', 'sentient-ai');
            }
            return __('To protect your privacy, I can only share order details with the customer who placed the order. Please log in to your account, or send the order number together with the billing email used at checkout.', 'sentient-ai');
        }
        $response = "📋 Order #" . $order_info['id'] . "\n\n";
        $response .= "Status: " . ucfirst($order_info['status']) . "\n";
        $response .= "Total: " . $order_info['total'] . "\n";
        if ($order_info['date']) $response .= "Date: " . $order_info['date'] . "\n";
        if (!empty($order_info['items'])) {
            $response .= "\nItems:\n";
            foreach ($order_info['items'] as $item) {
                $response .= "• " . $item['name'] . " x" . $item['quantity'] . " - " . wc_price($item['total']) . "\n";
            }
        }
        return $response;
    }

    public static function get_status() {
        return [
            'woo_active'     => self::is_active(),
            'product_info'   => (bool) get_option('sentient_ai_woo_product_info', true),
            'order_status'   => (bool) get_option('sentient_ai_woo_order_status', false),
            'recommendations' => (bool) get_option('sentient_ai_woo_recommendations', false),
            'cart_info'      => (bool) get_option('sentient_ai_woo_cart_info', false),
            'webhooks'       => (bool) get_option('sentient_ai_woo_webhooks_enabled', false),
            'hpos_ready'     => self::is_active() && self::hpos_enabled(),
        ];
    }

    public static function hpos_enabled() {
        if (!self::is_active()) return false;
        return class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    }
}
