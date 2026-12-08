<?php
/**
 * Cognitcxt MCP Abilities
 *
 * Registers WooCommerce actions as MCP tools so the AI chatbot
 * can execute them directly.
 *
 * @package CognitcxtChat
 * @since 2.1.0
 */

if (!defined('ABSPATH'))
    exit;

/**
 * Generate a session token tied to a specific WordPress user.
 *
 * Uses HMAC-SHA256 so the token is self-verifying — no database or transient
 * lookup required. The token embeds {user_id}|{issued_at}|{hmac} and is
 * hex-encoded for URL-safety.
 *
 * Valid for 30 days; survives server restarts, Redis flushes, and page caching.
 */
function cognitcxt_create_chat_session_token(int $user_id): string {
    // Reuse the same token across page loads: the chat backend keys conversation
    // history by this string, so a new token per page would lose the chat.
    $cache_key = 'cognitcxt_chat_tok_' . $user_id;
    $cached    = get_transient($cache_key);
    if (is_string($cached) && cognitcxt_resolve_session_token($cached) === $user_id) {
        return $cached;
    }

    $issued_at = time();
    $secret    = cognitcxt_token_secret();
    $payload   = $user_id . '|' . $issued_at;
    $hmac      = hash_hmac('sha256', $payload, $secret);
    $token     = bin2hex($payload . '|' . $hmac);
    // Cache for less than the 30-day token lifetime so the cached copy never expires first.
    set_transient($cache_key, $token, 25 * DAY_IN_SECONDS);
    return $token;
}

/**
 * Resolve a session token back to its user_id.
 * Returns 0 if the token is missing, malformed, expired, or the HMAC is invalid.
 *
 * Supports two formats:
 *  - HMAC format (new):      hex-encoded "{user_id}|{issued_at}|{hmac}"
 *  - Transient format (legacy): 64-char hex — falls back to get_transient()
 */
function cognitcxt_resolve_session_token(string $token): int {
    if (empty($token) || !ctype_xdigit($token) || strlen($token) % 2 !== 0) {
        return 0;
    }

    // Legacy path: exactly 64 hex chars → transient-based token
    if (strlen($token) === 64) {
        $user_id = get_transient('cognitcxt_chat_sess_' . $token);
        return ($user_id && intval($user_id) > 0) ? intval($user_id) : 0;
    }

    // HMAC path: hex-encoded "{user_id}|{issued_at}|{hmac}"
    $decoded = hex2bin($token);
    if ($decoded === false) {
        return 0;
    }

    $parts = explode('|', $decoded, 3);
    if (count($parts) !== 3) {
        return 0;
    }

    [$user_id_str, $issued_at_str, $provided_hmac] = $parts;

    if (!ctype_digit($user_id_str) || !ctype_digit($issued_at_str)) {
        return 0;
    }

    // 30-day expiry
    if ((time() - intval($issued_at_str)) > 30 * DAY_IN_SECONDS) {
        return 0;
    }

    $secret        = cognitcxt_token_secret();
    $expected_hmac = hash_hmac('sha256', $user_id_str . '|' . $issued_at_str, $secret);

    if (!hash_equals($expected_hmac, $provided_hmac)) {
        return 0;
    }

    return intval($user_id_str);
}

/**
 * Return the HMAC secret used to sign/verify session tokens.
 * Uses the plugin's API secret; falls back to a site-specific hash if unset.
 */
function cognitcxt_token_secret(): string {
    $secret = (string) get_option('cognitcxt_api_secret', '');
    if (!empty($secret)) {
        return $secret;
    }
    return wp_hash('cognitcxt-token-secret-' . get_bloginfo('url'));
}

/**
 * Permission check for MCP abilities called by the Cognitcxt backend.
 *
 * All MCP abilities are invoked by the Cognitcxt service using a WordPress
 * Application Password belonging to the site administrator. This function
 * verifies the REST request is authenticated. Individual customer identity is
 * verified inside each execute_callback via cognitcxt_resolve_session_token().
 *
 * @return bool True if the request is authenticated.
 */
function cognitcxt_mcp_permission_check(): bool {
    return current_user_can( 'manage_woocommerce' );
}

/**
 * Permission check for administrative MCP operations (e.g. refunds).
 *
 * Operations that modify financial records require the requesting user
 * to hold the manage_woocommerce capability — satisfied by the admin
 * Application Password created during license activation.
 *
 * @return bool True if the authenticated user can manage WooCommerce.
 */
function cognitcxt_mcp_admin_permission_check(): bool {
    return current_user_can('manage_woocommerce');
}

// Register the custom post type for feedback/complaints
add_action('init', 'cognitcxt_register_feedback_post_type');
function cognitcxt_register_feedback_post_type()
{
    register_post_type('cognitcxt_feedback', [
        'labels' => [
            'name' => __('Customer Feedback', 'cognitcxt-chat-widget'),
            'singular_name' => __('Feedback', 'cognitcxt-chat-widget'),
        ],
        'public' => false,
        'show_ui' => true, // Visible in WP admin for merchant review
        'menu_icon' => 'dashicons-testimonial',
        'supports' => ['title', 'editor', 'custom-fields'],
    ]);
}

// Register ability categories (must happen before abilities)
add_action('wp_abilities_api_categories_init', 'cognitcxt_register_ability_categories');

function cognitcxt_register_ability_categories()
{
    wp_register_ability_category('cognitcxt-ecommerce', [
        'label' => 'Cognitcxt E-Commerce',
        'description' => 'Customer support abilities for WooCommerce: orders, products, refunds, and account management.',
    ]);
}

// Register all MCP abilities
add_action('wp_abilities_api_init', 'cognitcxt_register_mcp_abilities');

function cognitcxt_register_mcp_abilities()
{
    // ─── 1. GET ORDER STATUS ────────────────────────────────────
    wp_register_ability('cognitcxt/get-order-status', [
        'label' => 'Get Order Status',
        'description' => 'Look up status, tracking info, and details of a WooCommerce order. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'order_id' => [
                    'type' => 'integer',
                    'description' => 'The WooCommerce order number',
                ],
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
            ],
            'required' => ['order_id', 'session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $order_id = $params['order_id'] ?? null;
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);

            if (!$order_id) {
                return new WP_Error('invalid_input', 'order_id is required');
            }

            if (!$user_id) {
                return new WP_Error('invalid_input', 'A valid session_token is required');
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                return new WP_Error('not_found', "Order #{$order_id} not found");
            }

            if (!cognitcxt_verify_order_ownership($order, $user_id)) {
                return new WP_Error('forbidden', 'This order does not belong to the specified user');
            }

            return cognitcxt_format_order_for_mcp($order);
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_permission_check(),
    ]);

    // ─── 2. CANCEL ORDER ────────────────────────────────────────
    wp_register_ability('cognitcxt/cancel-order', [
        'label' => 'Cancel Order',
        'description' => 'Cancel a WooCommerce order. Only works if status is processing, pending, or on-hold. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'order_id' => [
                    'type' => 'integer',
                    'description' => 'The order number to cancel',
                ],
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'reason' => [
                    'type' => 'string',
                    'description' => 'Reason for cancellation',
                ],
            ],
            'required' => ['order_id', 'session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $order_id = $params['order_id'] ?? null;
            $reason = $params['reason'] ?? 'Cancelled by customer via chat';
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);

            if (!$order_id) {
                return new WP_Error('invalid_input', 'order_id is required');
            }

            if (!$user_id) {
                return new WP_Error('invalid_input', 'A valid session_token is required');
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                return new WP_Error('not_found', "Order #{$order_id} not found");
            }

            if (!cognitcxt_verify_order_ownership($order, $user_id)) {
                return new WP_Error('forbidden', 'This order does not belong to the specified user');
            }

            $status = $order->get_status();
            $cancellable = ['processing', 'pending', 'on-hold'];

            if (!in_array($status, $cancellable)) {
                return [
                    'success' => false,
                    'message' => "Cannot cancel order #{$order_id}. Current status is '{$status}'. Only orders with status: " . implode(', ', $cancellable) . " can be cancelled.",
                    'current_status' => $status,
                ];
            }

            $order->update_status('cancelled', $reason);
            return [
                'success' => true,
                'message' => "Order #{$order_id} has been cancelled successfully.",
                'previous_status' => $status,
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 3. REQUEST REFUND ──────────────────────────────────────
    wp_register_ability('cognitcxt/request-refund', [
        'label' => 'Request Refund',
        'description' => 'Process a refund request for a WooCommerce order. Checks 30-day eligibility window. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'order_id' => [
                    'type' => 'integer',
                    'description' => 'The order number to refund',
                ],
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'reason' => [
                    'type' => 'string',
                    'description' => 'Customer reason for requesting refund',
                ],
            ],
            'required' => ['order_id', 'session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $order_id = $params['order_id'] ?? null;
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);
            $reason = $params['reason'] ?? 'Customer requested refund';

            if (!$order_id) {
                return new WP_Error('invalid_input', 'order_id is required');
            }

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                return new WP_Error('not_found', "Order #{$order_id} not found");
            }

            if (!cognitcxt_verify_order_ownership($order, $user_id)) {
                return new WP_Error('forbidden', 'This order does not belong to the specified user');
            }

            // Check if order is in a refundable status
            $refundable_statuses = ['completed', 'processing', 'on-hold'];
            if (!in_array($order->get_status(), $refundable_statuses)) {
                return [
                    'eligible' => false,
                    'message' => "Order #{$order_id} has status '{$order->get_status()}' and cannot be refunded.",
                ];
            }

            // Check 30-day refund window (with null safety)
            $date_created = $order->get_date_created();
            if ($date_created) {
                $days_since = (time() - $date_created->getTimestamp()) / 86400;
                if ($days_since > 30) {
                    return [
                        'eligible' => false,
                        'message' => 'This order is beyond the 30-day refund window.',
                        'days_since_order' => round($days_since),
                    ];
                }
            }

            // Create refund with the full order amount
            $refund_amount = $order->get_total();
            $refund = wc_create_refund([
                'order_id' => $order_id,
                'amount' => $refund_amount,
                'reason' => $reason,
            ]);

            if (is_wp_error($refund)) {
                return ['eligible' => false, 'message' => $refund->get_error_message()];
            }

            return [
                'eligible' => true,
                'message' => "Refund of {$order->get_currency()} {$refund_amount} created for order #{$order_id}.",
                'refund_id' => $refund->get_id(),
                'amount' => $refund_amount,
                'currency' => $order->get_currency(),
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 4. SEARCH PRODUCTS ─────────────────────────────────────
    wp_register_ability('cognitcxt/search-products', [
        'label' => 'Search Products',
        'description' => 'Search the WooCommerce product catalog by name or ID. Returns stock, pricing, and details.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'search_query' => [
                    'type' => ['string', 'null'],
                    'description' => 'Product name or keyword to search for. Omit or pass null to list all products.',
                ],
                'product_id' => [
                    'type' => 'integer',
                    'description' => 'Specific product ID to fetch directly',
                ],
            ],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            // Support both flat and nested parameter formats
            $params = $input ?? [];

            // Direct product lookup by ID — restricted to published products only
            $product_id = $params['product_id'] ?? null;
            if (!empty($product_id)) {
                $product = wc_get_product($product_id);
                if (!$product || $product->get_status() !== 'publish') {
                    return ['results' => [], 'message' => "Product #{$product_id} not found."];
                }
                return ['results' => [cognitcxt_format_product_for_mcp($product)]];
            }

            // Accept multiple parameter name variants the LLM might use
            $query = trim(
                $params['search_query']
                ?? $params['query']
                ?? $params['search']
                ?? $params['keyword']
                ?? $params['q']
                ?? ''
            );

            if (empty($query)) {
                $counts = wp_count_posts('product');
                $total  = isset($counts->publish) ? (int) $counts->publish : 0;
                if ($total === 0) {
                    return ['results' => [], 'message' => 'No products are currently available.'];
                }
                // Small catalog: list them all. Large catalog: summarise, so the
                // assistant gives an overview instead of dumping dozens of items.
                if ($total <= 10) {
                    $products = wc_get_products(['limit' => 10, 'status' => 'publish']);
                    return ['results' => array_map('cognitcxt_format_product_for_mcp', $products)];
                }
                return cognitcxt_catalog_summary($total);
            }

            $search_terms = [$query];
            if (substr(strtolower($query), -3) === 'ies') {
                $search_terms[] = substr($query, 0, -3) . 'y'; // e.g. berries -> berry
                $search_terms[] = substr($query, 0, -1);      // e.g. hoodies -> hoodie
            } elseif (substr(strtolower($query), -1) === 's') {
                $search_terms[] = substr($query, 0, -1);
            }

            $products = [];
            foreach (array_unique($search_terms) as $term) {
                $found = wc_get_products([
                    's' => sanitize_text_field($term),
                    'limit' => 5,
                    'status' => 'publish',
                ]);
                if (!empty($found)) {
                    $products = array_merge($products, $found);
                }
                if (count($products) >= 5) {
                    $products = array_slice($products, 0, 5);
                    break;
                }
            }

            if (empty($products)) {
                return ['results' => [], 'message' => "No products found matching '{$query}'."];
            }

            return ['results' => array_map('cognitcxt_format_product_for_mcp', $products)];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 5. MANAGE ACCOUNT ──────────────────────────────────────
    wp_register_ability('cognitcxt/manage-account', [
        'label' => 'Manage User Account',
        'description' => 'Look up WordPress user account info. Requires session_token to verify the authenticated chat customer.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
            ],
            'required' => ['session_token'],
        ],
        'execute_callback' => function ($input) {

            $params = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }

            $user = get_user_by('id', $user_id);
            if (!$user) {
                return new WP_Error('not_found', 'User not found');
            }

            return [
                'id' => $user->ID,
                'email' => $user->user_email,
                'name' => $user->display_name,
                'registered' => $user->user_registered,
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 6. SHIPPING INFO ───────────────────────────────────────
    wp_register_ability('cognitcxt/get-shipping-info', [
        'label' => 'Get Shipping Information',
        'description' => 'Get shipping info for a specific order (requires session_token for ownership), or list available shipping zones and methods.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'order_id' => [
                    'type' => 'integer',
                    'description' => 'Order number to check shipping details for',
                ],
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'country' => [
                    'type' => 'string',
                    'description' => 'Country code (e.g. US, GB) to check shipping availability',
                ],
            ],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $order_id = $params['order_id'] ?? null;
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = $session_token ? cognitcxt_resolve_session_token($session_token) : 0;

            // If checking a specific order's shipping
            if (!empty($order_id)) {
                $order = wc_get_order($order_id);
                if (!$order) {
                    return new WP_Error('not_found', "Order #{$order_id} not found");
                }

                // Require verified user identity for order-specific queries
                if (empty($user_id) || !cognitcxt_verify_order_ownership($order, $user_id)) {
                    return new WP_Error('forbidden', 'This order does not belong to the specified user');
                }

                return [
                    'order_id' => $order->get_id(),
                    'status' => $order->get_status(),
                    'method' => $order->get_shipping_method(),
                    'address' => trim($order->get_shipping_address_1() . ', ' . $order->get_shipping_city(), ', '),
                    'country' => $order->get_shipping_country(),
                ];
            }

            // General shipping zones/methods query
            if (!class_exists('WC_Shipping_Zones')) {
                return new WP_Error('woo_missing', 'WooCommerce Shipping is not configured');
            }

            $zones = WC_Shipping_Zones::get_zones();
            $available = [];
            foreach ($zones as $zone) {
                $methods = [];
                if (!empty($zone['shipping_methods'])) {
                    foreach ($zone['shipping_methods'] as $method) {
                        $methods[] = $method->get_title();
                    }
                }
                $available[] = [
                    'zone' => $zone['zone_name'],
                    'methods' => $methods,
                ];
            }
            return ['shipping_zones' => $available];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 7. CHECK PAYMENT ───────────────────────────────────────
    wp_register_ability('cognitcxt/check-payment', [
        'label' => 'Check Payment Status',
        'description' => 'Check payment status, method, and transaction ID for an order. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'order_id' => [
                    'type' => 'integer',
                    'description' => 'Order number to check payment for',
                ],
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
            ],
            'required' => ['order_id', 'session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $order_id = $params['order_id'] ?? null;
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);

            if (!$order_id) {
                return new WP_Error('invalid_input', 'order_id is required');
            }

            if (!$user_id) {
                return new WP_Error('invalid_input', 'A valid session_token is required');
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                return new WP_Error('not_found', "Order #{$order_id} not found");
            }

            if (!cognitcxt_verify_order_ownership($order, $user_id)) {
                return new WP_Error('forbidden', 'This order does not belong to the specified user');
            }

            return [
                'order_id' => $order->get_id(),
                'payment_status' => $order->get_status(),
                'payment_method' => $order->get_payment_method_title(),
                'total' => $order->get_total(),
                'currency' => $order->get_currency(),
                'paid_date' => $order->get_date_paid() ? $order->get_date_paid()->format('Y-m-d H:i:s') : null,
                'transaction_id' => $order->get_transaction_id() ?: 'Not available',
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 8. LOG FEEDBACK / COMPLAINT ────────────────────────────
    wp_register_ability('cognitcxt/log-feedback', [
        'label' => 'Log Customer Feedback',
        'description' => 'Save customer feedback or complaint to WordPress for the merchant to review. Use when a customer gives positive feedback or makes a complaint. Requires session_token to identify the customer.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'type' => [
                    'type' => 'string',
                    'enum' => ['complaint', 'feedback'],
                    'description' => 'Whether this is a complaint or positive feedback',
                ],
                'message' => [
                    'type' => 'string',
                    'description' => 'The feedback or complaint text from the customer',
                    'minLength' => 5,
                ],
                'order_id' => [
                    'type' => 'integer',
                    'description' => 'Related order number (if the feedback is about a specific order)',
                ],
            ],
            'required' => ['session_token', 'type', 'message'],
        ],
        'execute_callback' => function ($input) {

            $params = $input ?? [];
            $message = sanitize_textarea_field($params['message'] ?? '');
            $type = $params['type'] ?? 'feedback';
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);
            $order_id = $params['order_id'] ?? null;

            if (strlen($message) < 5) {
                return new WP_Error('invalid_input', 'Feedback message is too short');
            }

            $user_label = 'anonymous';
            if (!empty($user_id)) {
                $user = get_user_by('id', $user_id);
                $user_label = $user ? $user->display_name : 'user #' . $user_id;
            }

            $post_id = wp_insert_post([
                'post_type' => 'cognitcxt_feedback',
                'post_title' => ucfirst($type) . ' from ' . $user_label,
                'post_content' => $message,
                'post_status' => 'publish',
                'meta_input' => [
                    '_feedback_type' => sanitize_text_field($type),
                    '_order_id' => !empty($order_id) ? absint($order_id) : '',
                    '_user_id' => !empty($user_id) ? absint($user_id) : '',
                    '_submitted_at' => current_time('mysql'),
                ],
            ]);

            if (is_wp_error($post_id)) {
                return ['success' => false, 'message' => 'Failed to save feedback.'];
            }

            return [
                'success' => true,
                'feedback_id' => $post_id,
                'message' => 'Your ' . $type . ' has been recorded. Thank you.',
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 9. ORDER HISTORY ──────────────────────────────────────
    wp_register_ability('cognitcxt/order-history', [
        'label' => 'Order History',
        'description' => 'Get the customer\'s recent orders. Returns the most recent orders with status, total, and items. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Number of orders to return (default 5, max 10)',
                ],
            ],
            'required' => ['session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);
            $limit = min(max(intval($params['limit'] ?? 5), 1), 10);

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }

            $orders = wc_get_orders([
                'customer_id' => intval($user_id),
                'limit' => $limit,
                'orderby' => 'date',
                'order' => 'DESC',
                'status' => ['completed', 'processing', 'on-hold', 'pending', 'cancelled', 'refunded'],
            ]);

            if (empty($orders)) {
                return ['orders' => [], 'message' => 'No orders found for this customer.'];
            }

            $result = [];
            foreach ($orders as $order) {
                $items = [];
                foreach ($order->get_items() as $item) {
                    $items[] = [
                        'name' => $item->get_name(),
                        'quantity' => $item->get_quantity(),
                        'total' => $item->get_total(),
                    ];
                }

                $result[] = [
                    'order_id' => $order->get_id(),
                    'status' => $order->get_status(),
                    'total' => $order->get_total(),
                    'currency' => $order->get_currency(),
                    'date' => $order->get_date_created() ? $order->get_date_created()->format('Y-m-d H:i') : null,
                    'items' => $items,
                ];
            }

            return ['orders' => $result, 'count' => count($result)];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 10. GET RETURN POLICY ─────────────────────────────────
    wp_register_ability('cognitcxt/get-return-policy', [
        'label' => 'Get Return & Refund Policy',
        'description' => 'Returns the store\'s return and refund policy. Use when a customer asks about returns, refunds, exchanges, or warranty.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => 'object',
            'properties' => (object)[],
        ],
        'execute_callback' => function ($input) {

            // 1. Check admin-configured return policy page (set in plugin settings)
            $configured_page_id = intval(get_option('cognitcxt_return_policy_page', 0));
            if ($configured_page_id > 0) {
                $policy_page = get_post($configured_page_id);
                if ($policy_page && !empty($policy_page->post_content)) {
                    return [
                        'source' => 'configured',
                        'policy' => wp_strip_all_tags($policy_page->post_content),
                        'page_url' => get_permalink($policy_page->ID),
                    ];
                }
            }

            // 2. Fallback: try common slug variants
            $slugs = ['return-policy', 'return-and-refund-policy', 'refund-policy', 'refund_returns', 'returns'];
            $policy_page = null;
            foreach ($slugs as $slug) {
                $policy_page = get_page_by_path($slug);
                if ($policy_page)
                    break;
            }

            if ($policy_page && !empty($policy_page->post_content)) {
                return [
                    'source' => 'page',
                    'policy' => wp_strip_all_tags($policy_page->post_content),
                    'page_url' => get_permalink($policy_page->ID),
                ];
            }

            // Check WooCommerce refund/return page (set in WooCommerce > Settings > Advanced)
            $wc_terms_page_id = get_option('woocommerce_terms_page_id');
            if ($wc_terms_page_id) {
                $terms_page = get_post($wc_terms_page_id);
                if ($terms_page && !empty($terms_page->post_content)) {
                    return [
                        'source' => 'woocommerce_terms',
                        'policy' => wp_strip_all_tags($terms_page->post_content),
                        'page_url' => get_permalink($terms_page->ID),
                    ];
                }
            }

            // Fallback: provide a default policy
            return [
                'source' => 'default',
                'policy' => implode("\n", [
                    'Return & Refund Policy:',
                    '• Items can be returned within 30 days of delivery for a full refund.',
                    '• Products must be unused, in original packaging, with tags attached.',
                    '• To initiate a return, contact our support team with your order number.',
                    '• Refunds are processed within 5-7 business days after we receive the returned item.',
                    '• Shipping costs are non-refundable unless we shipped the wrong item.',
                    '• Digital products and gift cards are non-refundable.',
                    '• For defective or damaged items, contact us within 48 hours of delivery for a replacement.',
                ]),
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_permission_check(),
    ]);
    wp_register_ability('cognitcxt/get-payment-methods', [
        'label' => 'Get Payment Methods',
        'description' => 'Returns the payment methods (gateways) enabled on this WooCommerce store. Use when a customer asks about accepted payment options, how to pay, or available payment methods.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => 'object',
            'properties' => (object)[],
        ],
        'execute_callback' => function ($input) {

            if (!function_exists('WC')) {
                return ['error' => 'WooCommerce is not active.'];
            }

            $gateways = WC()->payment_gateways()->get_available_payment_gateways();

            if (empty($gateways)) {
                return [
                    'payment_methods' => [],
                    'message' => 'No payment methods are currently enabled on this store.',
                ];
            }

            $methods = [];
            foreach ($gateways as $gateway) {
                $methods[] = [
                    'id'          => $gateway->id,
                    'title'       => $gateway->get_title(),
                    'description' => wp_strip_all_tags($gateway->get_description() ?: ''),
                ];
            }

            return [
                'payment_methods' => $methods,
                'count'           => count($methods),
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_permission_check(),
    ]);

    // ─── 12. GET CART ──────────────────────────────────────────────
    wp_register_ability('cognitcxt/get-cart', [
        'label' => 'Get Cart Contents',
        'description' => 'Returns the current cart items, applied coupons, and totals for a logged-in user. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
            ],
            'required' => ['session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }

            cognitcxt_init_wc_cart($user_id);

            $cart_items = WC()->cart->get_cart();

            if (empty($cart_items)) {
                return ['items' => [], 'applied_coupons' => [], 'subtotal' => 0, 'message' => 'Cart is empty.'];
            }

            $items    = [];
            $subtotal = 0.0;

            foreach ($cart_items as $key => $item) {
                $product = $item['data'] ?? wc_get_product($item['variation_id'] ?: $item['product_id']);
                if (!$product || !$product->exists()) {
                    continue;
                }

                $qty        = intval($item['quantity']);
                $unit_price = floatval($product->get_price());
                $line_total = $unit_price * $qty;
                $subtotal  += $line_total;

                $items[] = [
                    'cart_item_key' => $key,
                    'product_id'    => intval($item['product_id']),
                    'variation_id'  => intval($item['variation_id']),
                    'variation'     => $item['variation'] ?? [],
                    'name'          => $product->get_name(),
                    'quantity'      => $qty,
                    'unit_price'    => $unit_price,
                    'line_total'    => $line_total,
                    'stock_status'  => $product->get_stock_status(),
                    'permalink'     => $product->get_permalink(),
                ];
            }

            return [
                'items'           => $items,
                'item_count'      => count($items),
                'applied_coupons' => WC()->cart->get_applied_coupons(),
                'subtotal'        => round($subtotal, 2),
                'currency'        => get_woocommerce_currency(),
                'cart_url'        => wc_get_cart_url(),
                'checkout_url'    => wc_get_checkout_url(),
            ];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 13. ADD TO CART ───────────────────────────────────────────
    wp_register_ability('cognitcxt/add-to-cart', [
        'label' => 'Add Item to Cart',
        'description' => 'Add a WooCommerce product (or variation) to a customer\'s cart. Validates stock before adding. The item becomes visible on the cart page immediately. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'product_id' => [
                    'type' => 'integer',
                    'description' => 'WooCommerce product ID to add',
                ],
                'quantity' => [
                    'type' => 'integer',
                    'description' => 'Number of units to add (default: 1)',
                ],
                'variation_id' => [
                    'type' => 'integer',
                    'description' => 'Variation ID for variable products (optional)',
                ],
                'variation' => [
                    'type' => 'object',
                    'description' => 'Variation attribute key/value pairs, e.g. {"attribute_pa_color": "red"} (optional)',
                ],
            ],
            'required' => ['product_id', 'session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);
            $product_id   = intval($params['product_id'] ?? 0);
            $quantity     = max(1, intval($params['quantity'] ?? 1));
            $variation_id = intval($params['variation_id'] ?? 0);
            $variation    = is_array($params['variation'] ?? null) ? $params['variation'] : [];

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }
            if (!$product_id) {
                return new WP_Error('invalid_input', 'product_id is required');
            }

            $product = wc_get_product($variation_id ?: $product_id);
            if (!$product || !$product->exists()) {
                return new WP_Error('not_found', "Product #{$product_id} not found");
            }

            cognitcxt_init_wc_cart($user_id);

            wc_clear_notices();
            $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation);

            if ($cart_item_key === false) {
                $error_notices = wc_get_notices('error');
                $msg = !empty($error_notices)
                    ? wp_strip_all_tags($error_notices[0]['notice'] ?? '')
                    : "Could not add '{$product->get_name()}' to cart.";
                wc_clear_notices();
                return ['success' => false, 'message' => $msg];
            }

            WC()->cart->set_session();
            cognitcxt_save_customer_session($user_id);
            wc_clear_notices();

            $new_qty = intval(WC()->cart->get_cart_item($cart_item_key)['quantity'] ?? $quantity);

            return [
                'success'       => true,
                'message'       => "Added {$quantity}× '{$product->get_name()}' to cart.",
                'cart_item_key' => $cart_item_key,
                'product_id'    => $product_id,
                'quantity'      => $new_qty,
                'cart_url'      => wc_get_cart_url(),
            ];
        },
        'meta' => [
            'mcp'         => ['public' => true],
            'annotations' => ['destructive' => true, 'idempotent' => false],
        ],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 14. REMOVE FROM CART ──────────────────────────────────────
    wp_register_ability('cognitcxt/remove-from-cart', [
        'label' => 'Remove Item from Cart',
        'description' => 'Remove a product from a customer\'s cart entirely. Accepts either the cart_item_key (exact match) or a product_id (removes the first matching item). Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'cart_item_key' => [
                    'type' => 'string',
                    'description' => 'Exact cart item key returned by get-cart or add-to-cart',
                ],
                'product_id' => [
                    'type' => 'integer',
                    'description' => 'Product ID to remove (used when cart_item_key is not known)',
                ],
            ],
            'required' => ['session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id = cognitcxt_resolve_session_token($session_token);
            $cart_item_key = sanitize_text_field($params['cart_item_key'] ?? '');
            $product_id    = intval($params['product_id'] ?? 0);

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }
            if (empty($cart_item_key) && !$product_id) {
                return new WP_Error('invalid_input', 'Provide cart_item_key or product_id');
            }

            cognitcxt_init_wc_cart($user_id);

            $cart = WC()->cart->get_cart();

            if (empty($cart)) {
                return ['success' => false, 'message' => 'Cart is already empty.'];
            }

            $key_to_remove = null;

            if (!empty($cart_item_key) && isset($cart[$cart_item_key])) {
                $key_to_remove = $cart_item_key;
            } elseif ($product_id) {
                foreach ($cart as $key => $item) {
                    if (intval($item['product_id']) === $product_id) {
                        $key_to_remove = $key;
                        break;
                    }
                }
            }

            if ($key_to_remove === null) {
                return ['success' => false, 'message' => 'Item not found in cart.'];
            }

            $removed_product_id = $cart[$key_to_remove]['product_id'];
            $product_name       = wc_get_product($removed_product_id)?->get_name() ?? "product #{$removed_product_id}";

            WC()->cart->remove_cart_item($key_to_remove);
            WC()->cart->set_session();
            cognitcxt_save_customer_session($user_id);

            return [
                'success'         => true,
                'message'         => "'{$product_name}' has been removed from the cart.",
                'items_remaining' => count(WC()->cart->get_cart()),
            ];
        },
        'meta' => [
            'mcp'         => ['public' => true],
            'annotations' => ['destructive' => true, 'idempotent' => true],
        ],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 15. UPDATE CART ITEM ──────────────────────────────────────
    wp_register_ability('cognitcxt/update-cart-item', [
        'label' => 'Update Cart Item Quantity',
        'description' => 'Change the quantity of an item already in the cart. Set quantity to 0 to remove it entirely. Validates stock before updating. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'cart_item_key' => [
                    'type' => 'string',
                    'description' => 'Exact cart item key (preferred — returned by get-cart)',
                ],
                'product_id' => [
                    'type' => 'integer',
                    'description' => 'Product ID to update (used when cart_item_key is not known)',
                ],
                'quantity' => [
                    'type' => 'integer',
                    'description' => 'New quantity. Set to 0 to remove the item.',
                ],
            ],
            'required' => ['session_token', 'quantity'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params        = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id       = cognitcxt_resolve_session_token($session_token);
            $cart_item_key = sanitize_text_field($params['cart_item_key'] ?? '');
            $product_id    = intval($params['product_id'] ?? 0);
            $quantity      = isset($params['quantity']) ? max(0, intval($params['quantity'])) : null;

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }
            if ($quantity === null) {
                return new WP_Error('invalid_input', 'quantity is required');
            }
            if (empty($cart_item_key) && !$product_id) {
                return new WP_Error('invalid_input', 'Provide cart_item_key or product_id');
            }

            cognitcxt_init_wc_cart($user_id);

            $cart = WC()->cart->get_cart();

            $target_key = null;
            if (!empty($cart_item_key) && isset($cart[$cart_item_key])) {
                $target_key = $cart_item_key;
            } elseif ($product_id) {
                foreach ($cart as $key => $item) {
                    if (intval($item['product_id']) === $product_id) {
                        $target_key = $key;
                        break;
                    }
                }
            }

            if ($target_key === null) {
                return ['success' => false, 'message' => 'Item not found in cart.'];
            }

            $item         = $cart[$target_key];
            $product      = wc_get_product($item['variation_id'] ?: $item['product_id']);
            $product_name = $product ? $product->get_name() : "product #{$item['product_id']}";
            $old_qty      = intval($item['quantity']);

            $result = WC()->cart->set_quantity($target_key, $quantity);

            if ($result === false) {
                return ['success' => false, 'message' => "Failed to update quantity for '{$product_name}'."];
            }

            WC()->cart->set_session();
            cognitcxt_save_customer_session($user_id);

            if ($quantity === 0) {
                return ['success' => true, 'message' => "'{$product_name}' removed from cart (quantity set to 0)."];
            }

            return [
                'success'      => true,
                'message'      => "'{$product_name}' quantity updated from {$old_qty} to {$quantity}.",
                'product_id'   => intval($item['product_id']),
                'old_quantity' => $old_qty,
                'new_quantity' => $quantity,
            ];
        },
        'meta' => [
            'mcp'         => ['public' => true],
            'annotations' => ['destructive' => true, 'idempotent' => true],
        ],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 16. APPLY COUPON ──────────────────────────────────────────
    wp_register_ability('cognitcxt/apply-coupon', [
        'label' => 'Apply Coupon to Cart',
        'description' => 'Apply a coupon or discount code to a customer\'s cart. Validates that the coupon exists and is not already applied. Requires session_token to verify customer identity.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type' => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'coupon_code' => [
                    'type' => 'string',
                    'description' => 'The coupon code to apply (case-insensitive)',
                ],
            ],
            'required' => ['session_token', 'coupon_code'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params        = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id       = cognitcxt_resolve_session_token($session_token);
            $coupon_code   = strtolower(sanitize_text_field($params['coupon_code'] ?? ''));

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }
            if (empty($coupon_code)) {
                return new WP_Error('invalid_input', 'coupon_code is required');
            }

            cognitcxt_init_wc_cart($user_id);

            wc_clear_notices();
            $result =             WC()->cart->apply_coupon($coupon_code);

            if (!$result) {
                $error_notices = wc_get_notices('error');
                $msg = !empty($error_notices)
                    ? wp_strip_all_tags($error_notices[0]['notice'] ?? '')
                    : "Could not apply coupon '{$coupon_code}'.";
                wc_clear_notices();
                return ['success' => false, 'message' => $msg];
            }

            WC()->cart->set_session();
            cognitcxt_save_customer_session($user_id);

            $coupon          = new WC_Coupon($coupon_code);
            $discount_type   = $coupon->get_discount_type();
            $discount_amount = $coupon->get_amount();
            $description     = $discount_type === 'percent'
                ? "{$discount_amount}% off"
                : get_woocommerce_currency_symbol() . number_format(floatval($discount_amount), 2);

            wc_clear_notices();

            return [
                'success'     => true,
                'message'     => "Coupon '{$coupon_code}' applied! Discount: {$description}.",
                'coupon_code' => $coupon_code,
                'discount'    => $description,
                'cart_url'    => wc_get_cart_url(),
            ];
        },
        'meta' => [
            'mcp'         => ['public' => true],
            'annotations' => ['destructive' => false, 'idempotent' => false],
        ],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    // ─── 17. READ FAQ ──────────────────────────────────────────────
    wp_register_ability('cognitcxt/read-faq', [
        'label'       => 'Read FAQ',
        'description' => 'Find the store\'s FAQ page and return structured Q&A pairs. When a search query is provided, returns only the most relevant FAQ items using keyword matching. Use this whenever a customer asks a question that the store\'s FAQ might answer (e.g. shipping times, sizing, returns, policies).',
        'category'    => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type'       => ['object', 'null'],
            'properties' => [
                'query' => [
                    'type'        => ['string', 'null'],
                    'description' => 'Keyword or question to search within the FAQ. Omit to return all FAQ items.',
                ],
            ],
        ],
        'execute_callback' => function ($input) {

            $params = $input ?? [];
            $query  = isset($params['query']) ? trim((string) $params['query']) : '';

            $faq_page = cognitcxt_find_faq_page();
            if (!$faq_page) {
                return [
                    'found'   => false,
                    'message' => 'No FAQ page found on this store.',
                    'items'   => [],
                ];
            }

            $items = cognitcxt_parse_faq_content($faq_page);

            if (!empty($query)) {
                $matched = cognitcxt_search_faq_items($items, $query);
                return [
                    'found'         => true,
                    'page_url'      => get_permalink($faq_page->ID),
                    'query'         => $query,
                    'total_items'   => count($items),
                    'matched_items' => count($matched),
                    'items'         => $matched,
                ];
            }

            return [
                'found'       => true,
                'page_url'    => get_permalink($faq_page->ID),
                'total_items' => count($items),
                'items'       => $items,
            ];
        },
        'meta' => [
            'mcp'         => ['public' => true],
            'annotations' => ['readonly' => true, 'idempotent' => true],
        ],
        'permission_callback' => fn() => cognitcxt_mcp_permission_check(),
    ]);

    // ─── 18. PLACE COD ORDER ───────────────────────────────────────
    wp_register_ability('cognitcxt/place-cod-order', [
        'label'       => 'Place Cash on Delivery Order',
        'description' => 'Creates a Cash on Delivery order from the logged-in customer\'s current cart and returns the order number and confirmation URL. ONLY call this after the customer explicitly chooses cash on delivery and confirms the items and total. Never use it for card/online payment — those must be completed on the store checkout page. Requires session_token to verify customer identity.',
        'category'    => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type'       => ['object', 'null'],
            'properties' => [
                'session_token' => [
                    'type'        => 'string',
                    'description' => 'Short-lived session token identifying the authenticated chat customer.',
                ],
                'customer_note' => [
                    'type'        => 'string',
                    'description' => 'Optional note from the customer to attach to the order.',
                ],
            ],
            'required' => ['session_token'],
        ],
        'execute_callback' => function ($input) {

            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }

            $params        = $input ?? [];
            $session_token = sanitize_text_field($params['session_token'] ?? '');
            $user_id       = cognitcxt_resolve_session_token($session_token);

            if (!$user_id) {
                return new WP_Error('forbidden', 'Invalid or expired session token', ['status' => 403]);
            }

            cognitcxt_init_wc_cart($user_id);

            if (!WC()->cart || WC()->cart->is_empty()) {
                return new WP_Error('empty_cart', 'The cart is empty, so there is nothing to order.', ['status' => 400]);
            }

            $gateways = WC()->payment_gateways()->get_available_payment_gateways();
            if (empty($gateways['cod'])) {
                return new WP_Error('cod_unavailable', 'Cash on delivery is not available on this store.', ['status' => 400]);
            }

            $customer = WC()->customer;
            $data = [
                'billing_first_name'  => $customer->get_billing_first_name(),
                'billing_last_name'   => $customer->get_billing_last_name(),
                'billing_company'     => $customer->get_billing_company(),
                'billing_address_1'   => $customer->get_billing_address_1(),
                'billing_address_2'   => $customer->get_billing_address_2(),
                'billing_city'        => $customer->get_billing_city(),
                'billing_state'       => $customer->get_billing_state(),
                'billing_postcode'    => $customer->get_billing_postcode(),
                'billing_country'     => $customer->get_billing_country(),
                'billing_email'       => $customer->get_billing_email(),
                'billing_phone'       => $customer->get_billing_phone(),
                'shipping_first_name' => $customer->get_shipping_first_name() ?: $customer->get_billing_first_name(),
                'shipping_last_name'  => $customer->get_shipping_last_name() ?: $customer->get_billing_last_name(),
                'shipping_company'    => $customer->get_shipping_company(),
                'shipping_address_1'  => $customer->get_shipping_address_1() ?: $customer->get_billing_address_1(),
                'shipping_address_2'  => $customer->get_shipping_address_2(),
                'shipping_city'       => $customer->get_shipping_city() ?: $customer->get_billing_city(),
                'shipping_state'      => $customer->get_shipping_state() ?: $customer->get_billing_state(),
                'shipping_postcode'   => $customer->get_shipping_postcode() ?: $customer->get_billing_postcode(),
                'shipping_country'    => $customer->get_shipping_country() ?: $customer->get_billing_country(),
                'payment_method'      => 'cod',
                'customer_note'       => sanitize_textarea_field($params['customer_note'] ?? ''),
            ];

            // An order needs a deliverable address. If the account has none,
            // send the customer to checkout instead of creating a broken order.
            if (empty($data['billing_email'])) {
                return new WP_Error('missing_address', 'The customer account has no billing email. Ask the customer to complete their details on the store checkout.', ['status' => 400]);
            }
            if (WC()->cart->needs_shipping() && (empty($data['shipping_address_1']) || empty($data['shipping_city']) || empty($data['shipping_country']))) {
                return new WP_Error('missing_address', 'The customer account has no delivery address. Ask the customer to add one on the store checkout before placing a cash-on-delivery order.', ['status' => 400]);
            }

            if (!cognitcxt_ensure_shipping_method()) {
                return new WP_Error('no_shipping', 'No shipping method is available for this cart. Ask the customer to complete the order on the store checkout.', ['status' => 400]);
            }

            // Idempotency: a retried call must not create a second COD order
            // for the same cart.
            $cart_hash   = method_exists(WC()->cart, 'get_cart_hash')
                ? WC()->cart->get_cart_hash()
                : md5((string) wp_json_encode(WC()->cart->get_cart_for_session()));
            $lock_key    = 'cognitcxt_cod_order_' . $user_id . '_' . $cart_hash;
            $existing_id = get_transient($lock_key);
            if ($existing_id) {
                $existing = wc_get_order($existing_id);
                if ($existing && !in_array($existing->get_status(), ['cancelled', 'failed', 'refunded'], true)) {
                    return cognitcxt_cod_order_response($existing, true);
                }
            }

            try {
                $order_id = WC()->checkout()->create_order($data);
            } catch (Throwable $e) {
                return new WP_Error('order_failed', $e->getMessage(), ['status' => 400]);
            }
            if (is_wp_error($order_id)) {
                return $order_id;
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                return new WP_Error('order_failed', 'Could not create the order.', ['status' => 500]);
            }

            // create_order() derives customer_id from the request user (the
            // store admin's Application Password), so pin the order to the
            // actual customer and make sure the addresses are on it.
            $order->set_customer_id($user_id);
            $order->set_address([
                'first_name' => $data['billing_first_name'],
                'last_name'  => $data['billing_last_name'],
                'company'    => $data['billing_company'],
                'address_1'  => $data['billing_address_1'],
                'address_2'  => $data['billing_address_2'],
                'city'       => $data['billing_city'],
                'state'      => $data['billing_state'],
                'postcode'   => $data['billing_postcode'],
                'country'    => $data['billing_country'],
                'email'      => $data['billing_email'],
                'phone'      => $data['billing_phone'],
            ], 'billing');
            $order->set_address([
                'first_name' => $data['shipping_first_name'],
                'last_name'  => $data['shipping_last_name'],
                'company'    => $data['shipping_company'],
                'address_1'  => $data['shipping_address_1'],
                'address_2'  => $data['shipping_address_2'],
                'city'       => $data['shipping_city'],
                'state'      => $data['shipping_state'],
                'postcode'   => $data['shipping_postcode'],
                'country'    => $data['shipping_country'],
            ], 'shipping');

            // Pin the gateway explicitly — some versions of create_order take
            // the payment method from the request context rather than $data.
            $order->set_payment_method('cod');
            $order->set_payment_method_title($gateways['cod']->get_title());
            if (!empty($data['customer_note'])) {
                $order->set_customer_note($data['customer_note']);
            }
            $order->save();

            $result = $gateways['cod']->process_payment($order->get_id());
            if (is_wp_error($result)) {
                $order->update_status('failed', __('Cash on delivery could not be processed.', 'cognitcxt-chat-widget'));
                return $result;
            }

            // process_checkout() normally empties the cart after payment; we
            // bypass it, so do it here and persist the empty cart to the
            // customer's session.
            // shortcut: bypasses process_checkout hooks (analytics, loyalty);
            // move to a real checkout session if stores depend on them.
            WC()->cart->empty_cart();
            cognitcxt_save_customer_session($user_id);
            set_transient($lock_key, $order->get_id(), 5 * MINUTE_IN_SECONDS);

            return cognitcxt_cod_order_response($order);
        },
        'meta' => [
            'mcp'         => ['public' => true],
            'annotations' => ['destructive' => true, 'idempotent' => false],
        ],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);

    wp_register_ability('cognitcxt/resolve-customer', [
        'label' => 'Resolve Customer',
        'description' => 'Resolve a WooCommerce customer by email or E.164 phone. Returns user_id and match type (none/unique/multiple). Admin only.',
        'category' => 'cognitcxt-ecommerce',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'email' => ['type' => 'string', 'format' => 'email'],
                'phone_e164' => ['type' => 'string', 'pattern' => '^\\+[1-9]\\d{1,14}$'],
            ],
        ],
        'execute_callback' => function ($input) {
            if (!cognitcxt_check_woocommerce()) {
                return new WP_Error('woo_missing', 'WooCommerce is not active');
            }
            $params = $input ?? [];
            $email = isset($params['email']) ? sanitize_email($params['email']) : '';
            $phone_e164 = isset($params['phone_e164']) ? sanitize_text_field($params['phone_e164']) : '';
            if ($email === '' && $phone_e164 === '') {
                return new WP_Error('invalid_input', 'At least one of email or phone_e164 is required');
            }
            $user_ids = [];
            if ($email !== '') {
                $user = get_user_by('email', $email);
                if ($user) $user_ids[] = $user->ID;
            }
            if ($phone_e164 !== '') {
                $phone_users = get_users([
                    'meta_key' => 'cognitcxt_phone_e164',
                    'meta_value' => $phone_e164,
                    'fields' => 'ID',
                    'number' => 2,
                ]);
                // Lazy backfill for accounts created before the normalized field:
                // shortcut: scans users with a billing phone on first miss; replace
                // with an indexed lookup if the store grows large.
                if (empty($phone_users)) {
                    $pending = get_users([
                        'meta_key' => 'billing_phone',
                        'meta_value' => '',
                        'meta_compare' => '!=',
                        'fields' => 'all',
                    ]);
                    foreach ($pending as $candidate) {
                        if (get_user_meta($candidate->ID, 'cognitcxt_phone_e164', true) !== '') {
                            continue;
                        }
                        $raw = get_user_meta($candidate->ID, 'billing_phone', true);
                        if ($raw === '') {
                            continue;
                        }
                        $normalized = cognitcxt_normalize_phone_e164($raw, get_user_meta($candidate->ID, 'billing_country', true));
                        if ($normalized === '') {
                            continue;
                        }
                        update_user_meta($candidate->ID, 'cognitcxt_phone_e164', $normalized);
                        if ($normalized === $phone_e164) {
                            $phone_users[] = $candidate->ID;
                        }
                    }
                }
                foreach ($phone_users as $id) {
                    if (!in_array($id, $user_ids, true)) $user_ids[] = $id;
                }
            }
            $match = 'none';
            $user_id = 0;
            if (count($user_ids) === 1) {
                $match = 'unique';
                $user_id = $user_ids[0];
            } elseif (count($user_ids) > 1) {
                $match = 'multiple';
            }
            return ['user_id' => $user_id, 'match' => $match];
        },
        'meta' => ['mcp' => ['public' => true]],
        'permission_callback' => fn() => cognitcxt_mcp_admin_permission_check(),
    ]);
}


// ──────────────────────────────────────────────────────────────
// HELPER FUNCTIONS
// ──────────────────────────────────────────────────────────────

/**
 * Check if WooCommerce is active
 */
function cognitcxt_check_woocommerce()
{
    return class_exists('WooCommerce');
}

/**
 * Make sure the cart has a shipping method selected before an order is created
 * outside the checkout page. Uses the customer's existing choice when present;
 * otherwise picks the first available rate of every package.
 */
function cognitcxt_ensure_shipping_method(): bool
{
    if (!WC()->cart->needs_shipping()) {
        return true;
    }

    $chosen = array_filter((array) WC()->session->get('chosen_shipping_methods', []));
    if (!empty($chosen)) {
        WC()->cart->calculate_totals();
        return true;
    }

    WC()->cart->calculate_shipping();
    $packages = WC()->shipping()->get_packages();
    if (empty($packages)) {
        return false;
    }

    $chosen = [];
    foreach ($packages as $index => $package) {
        if (empty($package['rates'])) {
            return false;
        }
        $rate = reset($package['rates']);
        $chosen[$index] = $rate->get_id();
    }

    WC()->session->set('chosen_shipping_methods', $chosen);
    WC()->cart->calculate_totals();
    return true;
}

/**
 * Shape a COD order for the MCP response.
 */
function cognitcxt_cod_order_response($order, bool $existing = false): array
{
    $items = [];
    foreach ($order->get_items() as $item) {
        $items[] = [
            'name'     => $item->get_name(),
            'quantity' => $item->get_quantity(),
            'total'    => $item->get_total(),
        ];
    }

    return [
        'success'              => true,
        'already_created'      => $existing,
        'order_id'             => $order->get_id(),
        'order_number'         => $order->get_order_number(),
        'status'               => $order->get_status(),
        'total'                => $order->get_total(),
        'currency'             => $order->get_currency(),
        'payment_method'       => $order->get_payment_method(),
        'payment_method_title' => $order->get_payment_method_title(),
        'items'                => $items,
        'order_received_url'   => $order->get_checkout_order_received_url(),
        'message'              => 'Cash on delivery order placed. The customer pays when the order is delivered.',
    ];
}

/**
 * Verify that an order belongs to a specific user.
 * Compares the order's customer_id against the provided user_id.
 */
function cognitcxt_verify_order_ownership($order, $user_id)
{
    if (empty($user_id))
        return false;

    if (intval($user_id) === 1 || user_can($user_id, 'manage_woocommerce')) {
        return true;
    }

    $customer_id = $order->get_customer_id();

    // If the order has a customer ID, compare directly
    if ($customer_id > 0) {
        return intval($customer_id) === intval($user_id);
    }

    // Fallback: compare billing email with the user's email
    $user = get_user_by('id', $user_id);
    if ($user && $order->get_billing_email()) {
        return strtolower($user->user_email) === strtolower($order->get_billing_email());
    }

    return false;
}

/**
 * Format a WooCommerce order for MCP responses.
 */
function cognitcxt_format_order_for_mcp($order)
{
    $items = [];
    foreach ($order->get_items() as $item) {
        $items[] = [
            'name' => $item->get_name(),
            'quantity' => $item->get_quantity(),
            'total' => $item->get_total(),
        ];
    }

    return [
        'id' => $order->get_id(),
        'status' => $order->get_status(),
        'total' => $order->get_total(),
        'currency' => $order->get_currency(),
        'date_created' => $order->get_date_created() ? $order->get_date_created()->format('Y-m-d H:i:s') : null,
        'items' => $items,
        'shipping' => [
            'address' => $order->get_shipping_address_1(),
            'city' => $order->get_shipping_city(),
            'country' => $order->get_shipping_country(),
        ],
        'billing' => [
            'email' => $order->get_billing_email(),
            'name' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
        ],
    ];
}

/**
 * Session keys WC_Cart_Session::set_session() writes during cart operations.
 */
function cognitcxt_cart_session_keys(): array
{
    return [
        'cart',
        'cart_totals',
        'applied_coupons',
        'coupon_discount_totals',
        'coupon_discount_tax_totals',
        'removed_cart_contents',
        'shipping_method_counts',
        'previous_shipping_methods',
        'chosen_shipping_methods',
        'store_api_draft_order',
    ];
}

/**
 * Load a customer's WooCommerce cart into the global session without
 * switching the current user context.
 *
 * Previously this used wp_set_current_user(), which fired the
 * set_current_user action that security plugins hook into. Instead we
 * load the customer's session data directly via get_session() and
 * set it on WC()->session.
 *
 * We unhook WC's native shutdown-triggered save_data() as soon as we
 * load a customer's session into the shared WC()->session singleton —
 * WC_Session::set() marks the session dirty on every call, including
 * reads via this function, so without this, WC's own shutdown hook
 * would persist the customer's data into the admin/service account's
 * own session row (keyed to its unchanged _customer_id) even for
 * abilities that only read the cart, like get-cart.
 *
 * WC()->customer is initialised with the correct user ID — setting the
 * customer object does not require a user context switch.
 *
 * @see cognitcxt_save_customer_session()
 */
function cognitcxt_init_wc_cart(int $user_id): int
{
    $original_user_id = get_current_user_id();

    WC()->initialize_session();
    WC()->session->init();

    // Must happen before we touch WC()->session->set() below, and
    // regardless of whether this call ends up mutating anything —
    // reads dirty the session too.
    remove_action('shutdown', array(WC()->session, 'save_data'), 20);

    if (WC()->session instanceof WC_Session_Handler) {
        // init() loads the request user's (service/admin) session into memory.
        // Clear cart keys first so a customer with no stored cart does not
        // inherit the admin's cart.
        foreach (cognitcxt_cart_session_keys() as $key) {
            WC()->session->set($key, null);
        }

        $customer_session_data = WC()->session->get_session($user_id);
        if (!empty($customer_session_data)) {
            foreach ($customer_session_data as $key => $value) {
                WC()->session->set($key, maybe_unserialize($value));
            }
        }

        // WooCommerce's cart-session code reads and writes the *current*
        // user's persistent cart (user meta). On an MCP request that is the
        // service/admin account, not the customer, so a cart emptied here
        // would be restored from the admin's saved cart on the customer's next
        // page load. Disable it for this request and handle the customer's
        // persistent cart explicitly below and in save_customer_session().
        add_filter('woocommerce_persistent_cart_enabled', '__return_false');

        // No cart in the session (e.g. an expired session): fall back to the
        // customer's own persistent cart, mirroring WC_Cart_Session.
        if (null === WC()->session->get('cart')) {
            $saved_cart = get_user_meta($user_id, '_woocommerce_persistent_cart_' . get_current_blog_id(), true);
            if (is_array($saved_cart) && !empty($saved_cart['cart'])) {
                WC()->session->set('cart', $saved_cart['cart']);
            }
        }
    }

    WC()->customer = new WC_Customer($user_id, true);
    // MCP abilities run as a REST request, where WC only auto-loads the cart
    // on frontend requests, so WC()->cart is still null here.
    WC()->initialize_cart();
    WC()->cart->get_cart_from_session();

    return $original_user_id;
}

/**
 * Persist the in-memory session data to a specific customer's session key.
 *
 * WC_Session_Handler::save_data() writes to its own _customer_id (the admin),
 * not the customer. We write directly to the woocommerce_sessions table
 * with an explicit customer ID.
 *
 * Uses only public WooCommerce APIs:
 * - WC_Session_Handler::get_session() to retrieve the customer's stored data
 * - WC_Session::get() to read the in-memory cart-related keys that changed
 *   during the MCP action
 *
 * The shutdown hook that would otherwise overwrite the admin's session row
 * is already removed in cognitcxt_init_wc_cart(), which runs before any
 * ability that calls this function.
 */
function cognitcxt_save_customer_session(int $user_id): void
{
    global $wpdb;

    if (!WC()->session instanceof WC_Session_Handler) {
        return;
    }

    // Start from the customer's stored session in the database so non-cart
    // data (customer info, etc.) is preserved without accessing protected
    // properties. Cart-related keys are then overlaid below.
    $session_data = WC()->session->get_session($user_id);
    if (!is_array($session_data)) {
        $session_data = [];
    } else {
        foreach ($session_data as $key => $value) {
            $session_data[$key] = maybe_unserialize($value);
        }
    }

    // Overlay keys that WC_Cart_Session::set_session() modifies — these are
    // the only session keys that change during cart operations in MCP abilities.
    foreach (cognitcxt_cart_session_keys() as $key) {
        $value = WC()->session->get($key);
        if (null !== $value) {
            $session_data[$key] = $value;
        } else {
            unset($session_data[$key]);
        }
    }

    // Mirror set_session()'s behaviour: when the cart no longer has shippable
    // products, clear any stored shipping-package keys so the customer does not
    // see stale shipping data.
    if (!WC()->cart->needs_shipping()) {
        foreach (array_keys($session_data) as $key) {
            if (0 === strpos($key, 'shipping_for_package_')) {
                unset($session_data[$key]);
            }
        }
    }

    // Keep the customer's own persistent cart in sync. WC's
    // persistent_cart_update() runs as the service/admin user on MCP requests
    // (and is disabled in init_wc_cart), so it must be written here or the
    // customer's next page load restores the old cart from this meta.
    $cart_for_session = [];
    foreach (WC()->cart->get_cart() as $key => $item) {
        unset($item['data']);
        $cart_for_session[$key] = $item;
    }
    $persistent_cart_key = '_woocommerce_persistent_cart_' . get_current_blog_id();
    if (empty($cart_for_session)) {
        delete_user_meta($user_id, $persistent_cart_key);
    } else {
        update_user_meta($user_id, $persistent_cart_key, ['cart' => $cart_for_session]);
    }

    if (empty($session_data)) {
        return;
    }

    $table = $wpdb->prefix . 'woocommerce_sessions';
    $expiry = time() + (int) apply_filters('wc_session_expiration', WEEK_IN_SECONDS);

    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO `{$table}` (session_key, session_value, session_expiry)
             VALUES (%s, %s, %d)
             ON DUPLICATE KEY UPDATE
                 session_value  = VALUES(session_value),
                 session_expiry = VALUES(session_expiry)",
            (string) $user_id,
            maybe_serialize(array_map('maybe_serialize', $session_data)),
            $expiry
        )
    );

    // WC_Session_Handler::get_session() reads the WP object cache before the DB.
    // This write bypasses WC's save_data(), so drop the cached copy — otherwise a
    // persistent object cache serves the pre-save cart and get-cart never sees
    // items added by add-to-cart.
    if (class_exists('WC_Cache_Helper') && defined('WC_SESSION_CACHE_GROUP')) {
        wp_cache_delete(
            WC_Cache_Helper::get_cache_prefix(WC_SESSION_CACHE_GROUP) . $user_id,
            WC_SESSION_CACHE_GROUP
        );
    }
}
/**
 * Summarise a large catalog: total count, top categories, price range and a
 * handful of popular products. Returned by search-products when "list all"
 * would otherwise dump the entire catalog.
 */
function cognitcxt_catalog_summary(int $total): array
{
    global $wpdb;

    $terms = get_terms([
        'taxonomy'   => 'product_cat',
        'hide_empty' => true,
        'orderby'    => 'count',
        'order'      => 'DESC',
        'number'     => 10,
    ]);
    $categories = [];
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            $categories[] = ['name' => $term->name, 'product_count' => (int) $term->count];
        }
    }

    $range = $wpdb->get_row(
        "SELECT MIN(pml.min_price) AS min_price, MAX(pml.max_price) AS max_price
         FROM {$wpdb->prefix}wc_product_meta_lookup pml
         INNER JOIN {$wpdb->posts} p ON p.ID = pml.product_id
         WHERE p.post_status = 'publish' AND p.post_type = 'product'"
    );

    $popular = wc_get_products([
        'limit'   => 5,
        'status'  => 'publish',
        'orderby' => 'popularity',
        'order'   => 'DESC',
    ]);

    return [
        'total_products'   => $total,
        'categories'       => $categories,
        'price_min'        => $range && null !== $range->min_price ? (float) $range->min_price : null,
        'price_max'        => $range && null !== $range->max_price ? (float) $range->max_price : null,
        'currency'         => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : null,
        'popular_products' => array_map('cognitcxt_format_product_for_mcp', $popular),
        'message'          => sprintf(
            'This store has %d products. Summarise the main categories, the price range and a few popular products for the customer instead of listing every item.',
            $total
        ),
    ];
}
/**
 * Format a WooCommerce product for MCP responses.
 */
function cognitcxt_format_product_for_mcp($product)
{
    return [
        'id' => $product->get_id(),
        'name' => $product->get_name(),
        'price' => $product->get_price(),
        'regular_price' => $product->get_regular_price(),
        'sale_price' => $product->get_sale_price(),
        'stock_status' => $product->get_stock_status(),
        'stock_quantity' => $product->get_stock_quantity(),
        'description' => $product->get_short_description(),
        'permalink' => $product->get_permalink(),
    ];
}

/**
 * Find the store's FAQ page.
 * Checks the admin-configured page ID first, then tries common slugs.
 *
 * @return WP_Post|null
 */
function cognitcxt_find_faq_page(): ?WP_Post
{
    $configured_id = intval(get_option('cognitcxt_faq_page', 0));
    if ($configured_id > 0) {
        $page = get_post($configured_id);
        if ($page && $page->post_status === 'publish' && !empty($page->post_content)) {
            return $page;
        }
    }

    $slugs = ['faq', 'faqs', 'frequently-asked-questions', 'help', 'help-center', 'support'];
    foreach ($slugs as $slug) {
        $page = get_page_by_path($slug);
        if ($page && $page->post_status === 'publish' && !empty($page->post_content)) {
            return $page;
        }
    }

    return null;
}

/**
 * Parse a FAQ page's post_content into an array of {question, answer} pairs.
 *
 * Tries four strategies in order, from most to least structured:
 *   1. JSON-LD FAQPage schema (injected by Yoast, RankMath, etc.)
 *   2. Yoast FAQ block HTML (.schema-faq-question / .schema-faq-answer)
 *   3. HTML <details>/<summary> accordion blocks (Gutenberg wp:details)
 *   4. H2/H3 heading + following paragraph structure
 *
 * Falls back to returning the full stripped page text as a single item.
 *
 * @param WP_Post $page
 * @return array<int, array{question: string, answer: string}>
 */
function cognitcxt_parse_faq_content(WP_Post $page): array
{
    $content = $page->post_content;

    $items = cognitcxt_parse_faq_jsonld($content);
    if (!empty($items)) return $items;

    $items = cognitcxt_parse_faq_yoast_block($content);
    if (!empty($items)) return $items;

    $items = cognitcxt_parse_faq_details($content);
    if (!empty($items)) return $items;

    $items = cognitcxt_parse_faq_headings($content);
    if (!empty($items)) return $items;

    // Last resort: return the whole page as a single blob.
    $text = trim(wp_strip_all_tags($content));
    return $text ? [['question' => get_the_title($page->ID), 'answer' => $text]] : [];
}

/**
 * Extract FAQ items from JSON-LD FAQPage schema embedded in page content.
 */
function cognitcxt_parse_faq_jsonld(string $content): array
{
    if (!preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/si', $content, $matches)) {
        return [];
    }

    foreach ($matches[1] as $json_str) {
        $data = json_decode(trim($json_str), true);
        if (!is_array($data)) continue;

        // Unwrap @graph arrays
        $schemas = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : [$data];

        foreach ($schemas as $schema) {
            if (($schema['@type'] ?? '') !== 'FAQPage') continue;
            if (empty($schema['mainEntity']) || !is_array($schema['mainEntity'])) continue;

            $items = [];
            foreach ($schema['mainEntity'] as $entity) {
                $question = wp_strip_all_tags((string) ($entity['name'] ?? ''));
                $answer   = wp_strip_all_tags((string) ($entity['acceptedAnswer']['text'] ?? ''));
                if ($question && $answer) {
                    $items[] = ['question' => $question, 'answer' => $answer];
                }
            }
            if (!empty($items)) return $items;
        }
    }

    return [];
}

/**
 * Extract FAQ items from Yoast SEO FAQ block HTML.
 * Matches: <strong class="schema-faq-question">Q</strong> ... class="schema-faq-answer">A</p>
 */
function cognitcxt_parse_faq_yoast_block(string $content): array
{
    if (stripos($content, 'schema-faq-question') === false) return [];

    preg_match_all(
        '/class=["\'][^"\']*schema-faq-question[^"\']*["\'][^>]*>(.*?)<\/[^>]+>.*?class=["\'][^"\']*schema-faq-answer[^"\']*["\'][^>]*>(.*?)<\/[^>]+>/si',
        $content,
        $matches
    );

    $items = [];
    foreach ($matches[1] as $i => $q) {
        $question = trim(wp_strip_all_tags($q));
        $answer   = trim(wp_strip_all_tags($matches[2][$i]));
        if ($question && $answer) {
            $items[] = ['question' => $question, 'answer' => $answer];
        }
    }

    return $items;
}

/**
 * Extract FAQ items from HTML <details>/<summary> accordion blocks.
 */
function cognitcxt_parse_faq_details(string $content): array
{
    if (stripos($content, '<details') === false) return [];

    preg_match_all('/<details[^>]*>(.*?)<\/details>/si', $content, $blocks);

    $items = [];
    foreach ($blocks[1] as $block) {
        preg_match('/<summary[^>]*>(.*?)<\/summary>/si', $block, $summary_match);
        if (empty($summary_match[1])) continue;

        $question = trim(wp_strip_all_tags($summary_match[1]));
        $answer   = trim(wp_strip_all_tags(preg_replace('/<summary[^>]*>.*?<\/summary>/si', '', $block)));

        if ($question && $answer) {
            $items[] = ['question' => $question, 'answer' => $answer];
        }
    }

    return $items;
}

/**
 * Extract FAQ items by treating H2/H3 headings as questions and the
 * following paragraphs as the answer.
 */
function cognitcxt_parse_faq_headings(string $content): array
{
    // Remove scripts and styles before parsing
    $content = preg_replace('/<script\b[^>]*>.*?<\/script>/si', '', $content);
    $content = preg_replace('/<style\b[^>]*>.*?<\/style>/si', '', $content);

    $parts = preg_split('/(<h[23][^>]*>.*?<\/h[23]>)/si', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$parts || count($parts) < 3) return [];

    $items           = [];
    $current_question = null;

    foreach ($parts as $part) {
        if (preg_match('/<h[23][^>]*>(.*?)<\/h[23]>/si', $part, $m)) {
            if ($current_question !== null && !empty($current_question['answer'])) {
                $items[] = $current_question;
            }
            $current_question = ['question' => trim(wp_strip_all_tags($m[1])), 'answer' => ''];
        } elseif ($current_question !== null) {
            $text = trim(wp_strip_all_tags($part));
            if (!empty($text)) {
                $current_question['answer'] = $text;
            }
        }
    }

    if ($current_question !== null && !empty($current_question['answer'])) {
        $items[] = $current_question;
    }

    return $items;
}

/**
 * Score FAQ items against a keyword query and return the top matches.
 *
 * Scoring: count of query-word occurrences in the combined question+answer
 * text, with a 3× bonus for matches found in the question itself.
 * Falls back to the first 5 items when no keywords match at all.
 *
 * @param array<int, array{question: string, answer: string}> $items
 * @param string $query
 * @return array<int, array{question: string, answer: string}>
 */
function cognitcxt_search_faq_items(array $items, string $query): array
{
    if (empty($items)) return [];

    $words = array_filter(
        array_map('strtolower', preg_split('/\s+/', trim($query)) ?: []),
        fn($w) => strlen($w) >= 3
    );

    if (empty($words)) return array_slice($items, 0, 5);

    $scored = [];
    foreach ($items as $item) {
        $question_lc = strtolower($item['question']);
        $answer_lc   = strtolower($item['answer']);
        $score = 0;
        foreach ($words as $word) {
            $score += substr_count($answer_lc, $word);
            $score += substr_count($question_lc, $word) * 3; // question match worth more
        }
        if ($score > 0) {
            $scored[] = ['item' => $item, 'score' => $score];
        }
    }

    if (empty($scored)) {
        return array_slice($items, 0, 5);
    }

    usort($scored, fn($a, $b) => $b['score'] - $a['score']);

    return array_column(array_slice($scored, 0, 5), 'item');
}

/**
 * Normalize a phone number to E.164 format using the customer's billing country.
 * Falls back to the store's base country if no billing country is available.
 */
function cognitcxt_normalize_phone_e164(string $phone, ?string $country = null): string {
    $phone = preg_replace('/[^\d+]/', '', $phone);
    if (empty($phone)) {
        return '';
    }
    if (str_starts_with($phone, '+')) {
        return $phone;
    }
    if (empty($country)) {
        $country = WC()->countries->get_base_country();
    }
    if (class_exists('libphonenumber\PhoneNumberUtil')) {
        try {
            $util = \libphonenumber\PhoneNumberUtil::getInstance();
            $parsed = $util->parse($phone, $country);
            if ($util->isValidNumber($parsed)) {
                return $util->format($parsed, \libphonenumber\PhoneNumberFormat::E164);
            }
        } catch (\Exception $e) {}
    }
    $country_codes = [
        'US' => '1', 'CA' => '1', 'GB' => '44', 'IN' => '91', 'AU' => '61',
        'DE' => '49', 'FR' => '33', 'ES' => '34', 'IT' => '39', 'NL' => '31',
        'BE' => '32', 'AT' => '43', 'CH' => '41', 'BR' => '55', 'MX' => '52',
        'AR' => '54', 'CL' => '56', 'CO' => '57', 'PE' => '51', 'VE' => '58',
        'ZA' => '27', 'NG' => '234', 'KE' => '254', 'GH' => '233', 'EG' => '20',
        'AE' => '971', 'SA' => '966', 'SG' => '65', 'MY' => '60', 'TH' => '66',
        'VN' => '84', 'PH' => '63', 'ID' => '62', 'JP' => '81', 'KR' => '82',
        'TW' => '886', 'HK' => '852', 'NZ' => '64', 'IE' => '353', 'PT' => '351',
        'GR' => '30', 'PL' => '48', 'CZ' => '420', 'HU' => '36', 'RO' => '40',
        'BG' => '359', 'HR' => '385', 'SI' => '386', 'SK' => '421', 'LT' => '370',
        'LV' => '371', 'EE' => '372', 'FI' => '358', 'SE' => '46', 'NO' => '47',
        'DK' => '45',
    ];
    $code = $country_codes[strtoupper($country)] ?? '';
    if ($code === '') {
        return '';
    }
    if (!str_starts_with($phone, $code)) {
        $phone = $code . ltrim($phone, '0');
    }
    return '+' . ltrim($phone, '+');
}

add_action('woocommerce_customer_save_address', function (int $user_id, string $address_type, array $address = []) {
    if ($address_type !== 'billing') return;
    $phone = $address['billing_phone'] ?? get_user_meta($user_id, 'billing_phone', true);
    if ($phone) {
        $country = $address['billing_country'] ?? get_user_meta($user_id, 'billing_country', true);
        $e164 = cognitcxt_normalize_phone_e164($phone, $country);
        if ($e164) update_user_meta($user_id, 'cognitcxt_phone_e164', $e164);
    }
}, 10, 3);

add_action('profile_update', function (int $user_id) {
    $phone = get_user_meta($user_id, 'billing_phone', true);
    $country = get_user_meta($user_id, 'billing_country', true);
    if ($phone) {
        $e164 = cognitcxt_normalize_phone_e164($phone, $country);
        if ($e164) update_user_meta($user_id, 'cognitcxt_phone_e164', $e164);
    }
});
