<?php
/**
 * Zineps Shipping REST API (replaces admin-ajax.php for plugin AJAX).
 *
 * @package ZinepsShipping
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return string
 */
function zineps_rest_namespace()
{
    return 'zineps-shipping/v1';
}

/**
 * @param string $route
 * @return string
 */
function zineps_rest_url($route = '')
{
    return rest_url(trailingslashit(zineps_rest_namespace()) . ltrim($route, '/'));
}

/**
 * @param mixed $data
 * @return WP_REST_Response
 */
function zineps_rest_success($data)
{
    return rest_ensure_response(
        [
            'success' => true,
            'data' => $data,
        ]
    );
}

/**
 * @param string|array $message
 * @param int          $status
 * @return WP_REST_Response
 */
function zineps_rest_failure($message, $status = 400)
{
    $data = is_array($message) ? $message : ['message' => (string) $message];
    $response = rest_ensure_response(
        [
            'success' => false,
            'data' => $data,
        ]
    );
    $response->set_status($status);

    return $response;
}

/**
 * @param WP_REST_Request $request
 * @return bool
 */
function zineps_rest_verify_wp_nonce(WP_REST_Request $request)
{
    $nonce = $request->get_header('X-WP-Nonce');
    if (!$nonce) {
        $nonce = (string) $request->get_param('_wpnonce');
    }
    if (!$nonce) {
        $nonce = (string) $request->get_param('security');
    }

    return $nonce !== '' && (wp_verify_nonce($nonce, 'wp_rest') || wp_verify_nonce($nonce, 'zineps-pickup-nonce'));
}

/**
 * Ensures WooCommerce session/cart are available during REST requests.
 *
 * @return bool
 */
function zineps_rest_bootstrap_woocommerce()
{
    if (!function_exists('WC') || !class_exists('WooCommerce')) {
        return false;
    }

    if ((null === WC()->session || null === WC()->customer) && function_exists('wc_load_cart')) {
        wc_load_cart();
    }
    return WC()->session !== null && WC()->customer !== null;
}

/**
 * Copies REST params into $_POST for legacy handler helpers.
 *
 * @param WP_REST_Request $request
 */
function zineps_rest_hydrate_post_from_request(WP_REST_Request $request)
{
    $sources = [
        $request->get_json_params(),
        $request->get_body_params(),
        $request->get_query_params(),
    ];

    foreach ($sources as $params) {
        if (!is_array($params)) {
            continue;
        }
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $_POST[$key] = $value;
                continue;
            }
            $_POST[$key] = is_scalar($value) ? wp_unslash((string) $value) : $value;
        }
    }
}

add_action('rest_api_init', 'zineps_register_rest_routes');
function zineps_register_rest_routes()
{
    $ns = zineps_rest_namespace();

    register_rest_route($ns, '/pickup/launch', [
        'methods' => WP_REST_Server::CREATABLE,
        'callback' => 'zineps_rest_pickup_launch',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route(
        $ns,
        '/pickup/status',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_pickup_status',
            'permission_callback' => '__return_true',
        ]
    );

    register_rest_route(
        $ns,
        '/pickup/session',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_pickup_session',
            'permission_callback' => '__return_true',
        ]
    );

    register_rest_route(
        $ns,
        '/admin/methods/contract-country',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_admin_methods_contract_country',
            'permission_callback' => 'zineps_rest_permission_manage_woocommerce',
        ]
    );

    register_rest_route(
        $ns,
        '/admin/settings/shipping-options',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_admin_refresh_shipping_options',
            'permission_callback' => 'zineps_rest_permission_manage_options',
        ]
    );

    register_rest_route(
        $ns,
        '/admin/labels/modal-data',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_admin_label_modal_data',
            'permission_callback' => 'zineps_rest_permission_edit_shop_orders',
        ]
    );

    register_rest_route(
        $ns,
        '/admin/labels/methods',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_admin_label_methods',
            'permission_callback' => 'zineps_rest_permission_edit_shop_orders',
        ]
    );

    register_rest_route(
        $ns,
        '/admin/labels/pickup-points',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_admin_label_pickup_points',
            'permission_callback' => 'zineps_rest_permission_edit_shop_orders',
        ]
    );

    register_rest_route(
        $ns,
        '/admin/labels/generate',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_admin_label_generate',
            'permission_callback' => 'zineps_rest_permission_edit_shop_orders',
        ]
    );

    register_rest_route(
        $ns,
        '/admin/labels/regenerate',
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'zineps_rest_admin_label_regenerate',
            'permission_callback' => 'zineps_rest_permission_edit_shop_orders',
        ]
    );
}

/**
 * @return bool|WP_Error
 */
function zineps_rest_permission_manage_woocommerce()
{
    return current_user_can('manage_woocommerce') || current_user_can('manage_options');
}

/**
 * @return bool
 */
function zineps_rest_permission_manage_options()
{
    return current_user_can('manage_options');
}

/**
 * @return bool
 */
function zineps_rest_permission_edit_shop_orders()
{
    return current_user_can('edit_shop_orders');
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_pickup_status(WP_REST_Request $request)
{
    if (!zineps_rest_verify_wp_nonce($request)) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    if (!zineps_rest_bootstrap_woocommerce()) {
        return zineps_rest_failure(__('WooCommerce session is not available.', 'zineps-shipping-for-woocommerce'), 500);
    }

    zineps_rest_hydrate_post_from_request($request);
    return zineps_rest_success(zineps_get_pickup_status_data());
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_pickup_session(WP_REST_Request $request)
{
    if (!zineps_rest_verify_wp_nonce($request)) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    if (!zineps_rest_bootstrap_woocommerce()) {
        return zineps_rest_failure(__('WooCommerce session is not available.', 'zineps-shipping-for-woocommerce'), 500);
    }

    zineps_rest_hydrate_post_from_request($request);
    $pickup = isset($_POST['pickup_point']) ? sanitize_text_field(wp_unslash($_POST['pickup_point'])) : '';
    $result = zineps_save_pickup_to_session_data($pickup);
    if ($result === false) {
        return zineps_rest_failure(__('Missing pickup_point', 'zineps-shipping-for-woocommerce'));
    }

    return zineps_rest_success($result);
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_admin_methods_contract_country(WP_REST_Request $request)
{
    if (!wp_verify_nonce((string) $request->get_param('_wpnonce'), 'zineps-admin-methods-nonce')
        && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    zineps_rest_hydrate_post_from_request($request);
    $result = zineps_get_methods_for_contract_country_data();
    if (is_array($result) && isset($result['error'])) {
        return zineps_rest_failure($result['error']);
    }

    return zineps_rest_success($result);
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_admin_refresh_shipping_options(WP_REST_Request $request)
{
    if (!wp_verify_nonce((string) $request->get_param('_wpnonce'), 'zineps-settings-shipping-nonce')
        && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    zineps_rest_hydrate_post_from_request($request);
    $result = zineps_refresh_default_shipping_options_data();
    if (is_array($result) && isset($result['error'])) {
        return zineps_rest_failure($result['error']);
    }

    return zineps_rest_success($result);
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_admin_label_modal_data(WP_REST_Request $request)
{
    if (!wp_verify_nonce((string) $request->get_param('_wpnonce'), 'zineps-print-label-nonce')
        && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    zineps_rest_hydrate_post_from_request($request);
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $result = zineps_get_modal_initial_data($order_id);
    if (is_array($result) && isset($result['error'])) {
        return zineps_rest_failure($result['error']);
    }

    return zineps_rest_success($result);
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_admin_label_methods(WP_REST_Request $request)
{
    if (!wp_verify_nonce((string) $request->get_param('_wpnonce'), 'zineps-print-label-nonce')
        && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    zineps_rest_hydrate_post_from_request($request);
    return zineps_rest_success(zineps_get_methods_for_carrier_data());
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_admin_label_pickup_points(WP_REST_Request $request)
{
    if (!wp_verify_nonce((string) $request->get_param('_wpnonce'), 'zineps-print-label-nonce')
        && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }
    zineps_rest_hydrate_post_from_request($request);
    $result = zineps_get_label_pickup_points_data();
    return isset($result['error']) ? zineps_rest_failure($result['error']) : zineps_rest_success($result);
}

function zineps_rest_admin_label_generate(WP_REST_Request $request)
{
    if (!wp_verify_nonce((string) $request->get_param('_wpnonce'), 'zineps-print-label-nonce')
        && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    zineps_rest_hydrate_post_from_request($request);
    $result = zineps_generate_label_from_modal_data();
    if (is_array($result) && isset($result['error'])) {
        return zineps_rest_failure($result['error']);
    }

    return zineps_rest_success($result);
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function zineps_rest_admin_label_regenerate(WP_REST_Request $request)
{
    if (!wp_verify_nonce((string) $request->get_param('_wpnonce'), 'zineps-print-label-nonce')
        && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }

    zineps_rest_hydrate_post_from_request($request);
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $result = zineps_regenerate_label_reset_data($order_id);
    if (is_array($result) && isset($result['error'])) {
        return zineps_rest_failure($result['error']);
    }

    return zineps_rest_success($result);
}

function zineps_rest_pickup_launch(WP_REST_Request $request)
{
    if (!zineps_rest_verify_wp_nonce($request)) {
        return zineps_rest_failure(__('Invalid security token.', 'zineps-shipping-for-woocommerce'), 403);
    }
    if (!zineps_rest_bootstrap_woocommerce()) {
        return zineps_rest_failure(__('WooCommerce session is not available.', 'zineps-shipping-for-woocommerce'), 500);
    }
    $result = zineps_create_pickup_session($request->get_param('checkout_fields'), $request->get_param('method_id') ?? 0);
    return is_wp_error($result) ? zineps_rest_failure($result->get_error_message()) : zineps_rest_success($result);
}
