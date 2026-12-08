<?php

if (!defined('ABSPATH')) {
    exit;
}

function zineps_pickup_error($message = '')
{
    return new WP_Error('zineps_pickup', $message ?: __('Could not verify your pickup point. Please select it again.', 'zineps-shipping-for-woocommerce'));
}

function zineps_pickup_api_request($path, $body = null)
{
    $credentials = zineps_get_api_credentials();
    if (empty($credentials['client_id']) || empty($credentials['client_secret'])) {
        return zineps_pickup_error();
    }
    $args = [
        'timeout' => 20,
        'redirection' => 0,
        'headers' => [
            'Authorization' => 'Basic ' . base64_encode(trim($credentials['client_id']) . ':' . trim($credentials['client_secret'])),
            'Accept' => 'application/json',
        ],
    ];
    if ($body !== null) {
        $args['headers']['Content-Type'] = 'application/json';
        $args['body'] = wp_json_encode($body);
        $response = wp_remote_post(ZINEPS_API_BASE . $path, $args);
    } else {
        $response = wp_remote_get(ZINEPS_API_BASE . $path, $args);
    }
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return zineps_pickup_error();
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    return is_array($data) ? $data : zineps_pickup_error();
}

function zineps_pickup_shop_id()
{
    $id = get_option('zineps_pickup_shop_id', '');
    if (!$id) {
        add_option('zineps_pickup_shop_id', wp_generate_uuid4(), '', false);
        $id = get_option('zineps_pickup_shop_id');
    }
    return $id;
}

function zineps_pickup_context($method)
{
    $classic = array_key_exists('billing_country', $_POST);
    $prefix = $classic && (empty($_POST['ship_to_different_address']) || wc_ship_to_billing_address_only()) ? 'billing_' : 'shipping_';
    $address = [];
    foreach (['country', 'city', 'postcode'] as $field) {
        $key = $prefix . $field;
        $getter = 'get_shipping_' . $field;
        $address[$field] = array_key_exists($key, $_POST) && is_scalar($_POST[$key])
            ? sanitize_text_field(wp_unslash($_POST[$key])) : ($classic ? '' : (string) WC()->customer->{$getter}());
    }
    $address['country'] = strtoupper(trim($address['country']));
    $address['postcode'] = strtoupper(preg_replace('/\s+/', '', $address['postcode']));
    return [
        'instance' => (int) $method->instance_id,
        'carrier' => zineps_get_carrier_code_for_instance($method),
        'contract' => (string) $method->get_option('zineps_carrier'),
        'product' => (string) $method->get_option('zineps_method'),
        'address' => array_map('trim', $address),
        'api' => ZINEPS_API_BASE,
        'credential' => wp_hash(wp_json_encode(zineps_get_api_credentials())),
    ];
}

function zineps_clear_pickup_selection()
{
    if (WC()->session) {
        WC()->session->set('zineps_verified_pickup', null);
        WC()->session->set('zineps_pickup_point', '');
    }
}

function zineps_clear_verified_pickup()
{
    zineps_clear_pickup_selection();
    if (WC()->session) {
        WC()->session->set('zineps_pending_pickup', null);
    }
}

function zineps_verified_pickup($method)
{
    $selection = WC()->session ? WC()->session->get('zineps_verified_pickup') : null;
    $chosen = WC()->session ? (array) WC()->session->get('chosen_shipping_methods') : [];
    if (!is_array($selection) || count($chosen) !== 1
        || zineps_parse_zineps_shipping_instance_id(reset($chosen)) !== (int) $method->instance_id
        || $method->get_option('zineps_pickup_point') !== 'yes'
        || $selection['context'] !== zineps_pickup_context($method)) {
        if ($selection) {
            zineps_clear_pickup_selection();
        }
        return null;
    }
    return $selection;
}

function zineps_pickup_product_id($method, $address)
{
    $contract = (string) $method->get_option('zineps_carrier');
    $data = zineps_get_shipping_data_from_api('', $address['country'], null, ctype_digit($contract) ? (int) $contract : null);
    $ids = [];
    foreach (is_array($data) ? $data : [] as $carrier) {
        if (strcasecmp((string) ($carrier->code ?? ''), zineps_get_carrier_code_for_instance($method)) !== 0) {
            continue;
        }
        foreach (is_array($carrier->shippingMethods ?? null) ? $carrier->shippingMethods : [] as $product) {
            if (is_object($product) && is_string($product->code ?? null) && $product->code === (string) $method->get_option('zineps_method') && !empty($product->isPickupPoint)
                && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i', (string) ($product->id ?? ''))) {
                $ids[] = strtolower($product->id);
            }
        }
    }
    $ids = array_values(array_unique($ids));
    return count($ids) === 1 ? $ids[0] : zineps_pickup_error(__('This shipping method is not configured for pickup selection. Please contact the shop.', 'zineps-shipping-for-woocommerce'));
}

function zineps_save_pickup_checkout($fields)
{
    if (!is_array($fields) || !WC()->customer || !WC()->session
        || (!isset($fields['billing_country']) && !isset($fields['shipping_country']))) {
        return zineps_pickup_error();
    }
    foreach ($fields as $value) {
        if (!is_scalar($value)) {
            return zineps_pickup_error();
        }
    }
    foreach (['billing', 'shipping'] as $type) {
        foreach (['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone'] as $field) {
            $key = $type . '_' . $field;
            $setter = 'set_' . $key;
            if (isset($fields[$key]) && is_scalar($fields[$key]) && is_callable([WC()->customer, $setter])) {
                WC()->customer->{$setter}(sanitize_text_field((string) $fields[$key]));
            }
        }
    }
    if (isset($fields['billing_country']) && (empty($fields['ship_to_different_address']) || wc_ship_to_billing_address_only())) {
        foreach (['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'] as $field) {
            $getter = 'get_billing_' . $field;
            $setter = 'set_shipping_' . $field;
            WC()->customer->{$setter}(WC()->customer->{$getter}());
        }
    }
    WC()->customer->save();
    foreach (['country', 'city', 'postcode'] as $field) {
        $getter = 'get_shipping_' . $field;
        WC()->session->set('customer_shipping_' . $field, WC()->customer->{$getter}());
    }
    $saved = [];
    foreach (zineps_pickup_checkout_field_names() as $key) {
        if (isset($fields[$key]) && is_scalar($fields[$key])) {
            $saved[$key] = sanitize_textarea_field((string) $fields[$key]);
        }
    }
    WC()->session->set('zineps_pickup_checkout_fields', $saved);
    WC()->session->set('zineps_pickup_checkout_reference', wp_generate_uuid4());
    WC()->session->set_customer_session_cookie(true);
    WC()->session->set('zineps_pickup_checkout_notes', sanitize_textarea_field((string) ($fields['order_comments'] ?? '')));
}

function zineps_create_pickup_session($fields, $requested_method_id = null)
{
    try {
        $saved = zineps_save_pickup_checkout($fields);
    } catch (WC_Data_Exception $exception) {
        return zineps_pickup_error(__('Please check your checkout address and contact details.', 'zineps-shipping-for-woocommerce'));
    }
    if (is_wp_error($saved)) {
        return $saved;
    }
    $chosen = WC()->session ? WC()->session->get('chosen_shipping_methods') : [];
    // shortcut: One pickup point per order; add per-package import and label support before enabling split shipping.
    if (!is_array($chosen) || count($chosen) !== 1) {
        return zineps_pickup_error(__('Pickup selection requires a single shipping package.', 'zineps-shipping-for-woocommerce'));
    }
    $method = zineps_get_chosen_pickup_shipping_instance();
    if (!$method || ($requested_method_id !== null && (int) $requested_method_id !== (int) $method->instance_id)) {
        return zineps_pickup_error(__('Your shipping method changed. Please try again.', 'zineps-shipping-for-woocommerce'));
    }
    $context = zineps_pickup_context($method);
    $address = $context['address'];
    if (empty($address['country']) || empty($address['postcode']) || empty($address['city'])) {
        return zineps_pickup_error(__('Enter your country, postcode and city before choosing a pickup point.', 'zineps-shipping-for-woocommerce'));
    }
    $product_id = zineps_pickup_product_id($method, $address);
    if (is_wp_error($product_id)) {
        return $product_id;
    }
    $reference = wp_generate_uuid4();
    $state = wp_generate_password(40, false, false);
    $parts = zineps_parse_address(WC()->customer->get_shipping_address_1());
    $session = zineps_pickup_api_request('PickupSessions', [
        'platform' => 'WooCommerce',
        'platformShopId' => zineps_pickup_shop_id(),
        'checkoutReference' => $reference,
        'carrierProductId' => $product_id,
        'returnMode' => 'Redirect',
        'returnUrl' => add_query_arg(['zineps_pickup_state' => $state], wc_get_checkout_url()),
        'country' => $address['country'],
        'postalCode' => $address['postcode'],
        'city' => $address['city'],
        'street' => $parts['street'],
        'houseNumber' => $parts['number'],
        'language' => str_replace('_', '-', get_locale()),
    ]);
    if (is_wp_error($session)) {
        return $session;
    }
    $launch = $session['launchUrl'] ?? '';
    $url = is_string($launch) ? wp_parse_url($launch) : false;
    $scheme = strtolower($url['scheme'] ?? '');
    $host = strtolower($url['host'] ?? '');
    $secure = $scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true));
    if (!is_string($session['publicToken'] ?? null) || $session['publicToken'] === ''
        || !$secure || $host === '' || isset($url['user']) || isset($url['pass'])) {
        return zineps_pickup_error();
    }
    WC()->session->set('zineps_pending_pickup', [
        'token' => $session['publicToken'], 'state' => $state, 'reference' => $reference,
        'product_id' => $product_id, 'context' => $context,
    ]);
    return ['launchUrl' => $launch];
}

function zineps_pickup_has_string_fields(array $data, array $fields, $required = true)
{
    foreach ($fields as $field) {
        if (!is_string($data[$field] ?? null) && ($required || isset($data[$field]))) {
            return false;
        }
    }
    return true;
}

function zineps_accept_pickup_return($token, $state)
{
    $pending = WC()->session ? WC()->session->get('zineps_pending_pickup') : null;
    $method = zineps_get_chosen_pickup_shipping_instance();
    if (!is_array($pending)) {
        $verified = $method ? zineps_verified_pickup($method) : null;
        return $verified && hash_equals($verified['token'], $token) && hash_equals($verified['state'], $state)
            ? true : zineps_pickup_error();
    }
    if (!$method || !hash_equals($pending['token'], $token)
        || !hash_equals($pending['state'], $state) || $pending['context'] !== zineps_pickup_context($method)) {
        return zineps_pickup_error();
    }
    $result = zineps_pickup_api_request('PickupSessions/' . rawurlencode($token) . '/selection?'
        . http_build_query(['platformShopId' => zineps_pickup_shop_id()]));
    if (is_wp_error($result)) {
        return $result;
    }
    if (!zineps_pickup_has_string_fields($result, ['publicToken', 'platformShopId', 'checkoutReference', 'carrierProductId', 'country', 'postalCode', 'status'])
        || ($result['publicToken'] ?? '') !== $token || ($result['platformShopId'] ?? '') !== zineps_pickup_shop_id()
        || ($result['checkoutReference'] ?? '') !== $pending['reference']
        || strcasecmp((string) ($result['carrierProductId'] ?? ''), $pending['product_id']) !== 0
        || ($result['country'] ?? '') !== $pending['context']['address']['country']
        || strtoupper(preg_replace('/\s+/', '', (string) ($result['postalCode'] ?? ''))) !== $pending['context']['address']['postcode']) {
        return zineps_pickup_error();
    }
    $status = $result['status'] ?? '';
    if ($status === 'Cancelled' || $status === 'Expired') {
        WC()->session->set('zineps_pending_pickup', null);
        return zineps_pickup_error($status === 'Cancelled'
            ? __('Pickup selection cancelled. You can choose a point again.', 'zineps-shipping-for-woocommerce')
            : __('Pickup selection expired. Please choose a point again.', 'zineps-shipping-for-woocommerce'));
    }
    $point = $result['pickupPoint'] ?? null;
    if ($status !== 'Confirmed' || !is_array($point)
        || !zineps_pickup_has_string_fields($point, ['id', 'carrier', 'countryCode'])
        || !zineps_pickup_has_string_fields($point, ['name', 'street', 'houseNumber', 'houseNumberAddition', 'postalCode', 'city'], false)
        || trim($point['id']) === ''
        || strcasecmp((string) ($point['carrier'] ?? ''), $pending['context']['carrier']) !== 0
        || strcasecmp((string) ($point['countryCode'] ?? ''), $pending['context']['address']['country']) !== 0) {
        return zineps_pickup_error();
    }
    WC()->session->set('zineps_verified_pickup', ['context' => $pending['context'], 'point' => $point, 'token' => $token, 'state' => $state, 'reference' => $pending['reference']]);
    WC()->session->set('zineps_pickup_point', $point['id']);
    WC()->session->set('zineps_pending_pickup', null);
    return true;
}

add_action('template_redirect', 'zineps_handle_pickup_return');
function zineps_handle_pickup_return()
{
    if (!is_checkout() || !isset($_GET['zineps_pickup_session'])) {
        return;
    }
    $token = is_string($_GET['zineps_pickup_session']) ? wp_unslash($_GET['zineps_pickup_session']) : '';
    $state = isset($_GET['zineps_pickup_state']) && is_string($_GET['zineps_pickup_state']) ? wp_unslash($_GET['zineps_pickup_state']) : '';
    $result = zineps_accept_pickup_return($token, $state);
    if (is_wp_error($result)) {
        wc_add_notice($result->get_error_message(), 'notice');
    }
    wp_safe_redirect(remove_query_arg(['zineps_pickup_session', 'zineps_pickup_status', 'zineps_pickup_state']));
    exit;
}

function zineps_write_pickup_delivery_meta($item, $point)
{
    $fields = [
        'courier' => 'carrier',
        'delivery_point_id' => 'id',
        'delivery_point_name' => 'name',
        'delivery_point_postcode' => 'postalCode',
        'delivery_point_city' => 'city',
        'delivery_point_country' => 'countryCode',
    ];
    foreach ($fields as $key => $field) {
        if ($point) {
            $item->update_meta_data($key, $point[$field] ?? '');
        } else {
            $item->delete_meta_data($key);
        }
    }
    if ($point) {
        $item->update_meta_data('delivery_point_address', trim(implode(' ', array_filter([
            $point['street'] ?? '', $point['houseNumber'] ?? '', $point['houseNumberAddition'] ?? '',
        ], static function ($value) { return $value !== ''; }))));
    } else {
        $item->delete_meta_data('delivery_point_address');
    }
}

add_filter('woocommerce_order_item_get_formatted_meta_data', 'zineps_hide_pickup_delivery_meta', 10, 2);
function zineps_hide_pickup_delivery_meta($metadata, $item)
{
    if (!is_callable([$item, 'get_method_id']) || $item->get_method_id() !== 'zineps_shipping') {
        return $metadata;
    }
    foreach ($metadata as $id => $meta) {
        if (in_array($meta->key, ['courier', 'delivery_point_id', 'delivery_point_name', 'delivery_point_address', 'delivery_point_postcode', 'delivery_point_city', 'delivery_point_country'], true)) {
            unset($metadata[$id]);
        }
    }
    return $metadata;
}

function zineps_pickup_point_value(array $point, $field)
{
    if ($field === 'postalCode') {
        $value = $point['postalCode'] ?? ($point['zipcode'] ?? '');
    } else {
        $value = $point[$field] ?? '';
    }

    return is_scalar($value) ? trim((string) $value) : '';
}

function zineps_pickup_point_label(array $point)
{
    $street = trim(zineps_pickup_point_value($point, 'street') . ' ' . zineps_pickup_point_value($point, 'houseNumber') . ' ' . zineps_pickup_point_value($point, 'houseNumberAddition'));
    $locality = trim(zineps_pickup_point_value($point, 'postalCode') . ' ' . zineps_pickup_point_value($point, 'city'));

    return implode(', ', array_filter([
        zineps_pickup_point_value($point, 'name'),
        $street,
        $locality,
        zineps_pickup_point_value($point, 'countryCode'),
    ], static function ($value) {
        return $value !== '';
    }));
}

function zineps_format_saved_pickup_point($id, $point)
{
    $id = is_scalar($id) ? trim((string) $id) : '';
    $label = is_array($point) ? zineps_pickup_point_label($point) : '';
    if ($label === '') {
        return $id;
    }

    return $id === '' ? $label : $id . ' - ' . $label;
}

function zineps_pickup_order_address_fields()
{
    return [
        '_zineps_pickup_point_id' => 'id',
        '_zineps_pickup_name' => 'name',
        '_zineps_pickup_street' => 'street',
        '_zineps_pickup_house_number' => 'houseNumber',
        '_zineps_pickup_house_number_addition' => 'houseNumberAddition',
        '_zineps_pickup_postcode' => 'postalCode',
        '_zineps_pickup_city' => 'city',
        '_zineps_pickup_country' => 'countryCode',
    ];
}

function zineps_write_pickup_order_address($order, $point)
{
    if (!is_object($order) || !method_exists($order, 'update_meta_data')) {
        return;
    }

    $point = is_array($point) ? $point : [];
    $has_point = zineps_pickup_point_value($point, 'id') !== '';
    foreach (zineps_pickup_order_address_fields() as $meta_key => $field) {
        if ($has_point) {
            $order->update_meta_data($meta_key, sanitize_text_field(zineps_pickup_point_value($point, $field)));
            continue;
        }
        if (method_exists($order, 'delete_meta_data')) {
            $order->delete_meta_data($meta_key);
        }
    }
}

function zineps_order_pickup_point($order)
{
    $empty = ['id' => '', 'label' => ''];
    if (!is_object($order) || !method_exists($order, 'get_items')) {
        return $empty;
    }

    foreach ($order->get_items('shipping') as $item) {
        if (!is_object($item) || !method_exists($item, 'get_meta')) {
            continue;
        }
        $id = trim((string) $item->get_meta('zineps_pickup'));
        $details = $item->get_meta('_zineps_pickup_details');
        $label = is_array($details) ? zineps_pickup_point_label($details) : '';
        if ($id === '' && $label === '') {
            continue;
        }
        return [
            'id' => $id,
            'label' => $label,
        ];
    }

    if (!method_exists($order, 'get_meta') || trim((string) $order->get_meta('_zineps_pickup_point_id')) === '') {
        return $empty;
    }

    return [
        'id' => trim((string) $order->get_meta('_zineps_pickup_point_id')),
        'label' => zineps_pickup_point_label([
            'name' => $order->get_meta('_zineps_pickup_name'),
            'street' => $order->get_meta('_zineps_pickup_street'),
            'houseNumber' => $order->get_meta('_zineps_pickup_house_number'),
            'houseNumberAddition' => $order->get_meta('_zineps_pickup_house_number_addition'),
            'postalCode' => $order->get_meta('_zineps_pickup_postcode'),
            'city' => $order->get_meta('_zineps_pickup_city'),
            'countryCode' => $order->get_meta('_zineps_pickup_country'),
        ]),
    ];
}

add_action('woocommerce_checkout_create_order', 'zineps_copy_pickup_address_onto_order', 20, 2);
function zineps_copy_pickup_address_onto_order($order, $data = null)
{
    if (!is_object($order) || !method_exists($order, 'get_items')) {
        return;
    }

    $point = [];
    foreach ($order->get_items('shipping') as $item) {
        if (!is_object($item) || !method_exists($item, 'get_meta')) {
            continue;
        }
        $details = $item->get_meta('_zineps_pickup_details');
        $id = trim((string) $item->get_meta('zineps_pickup'));
        if ($id !== '' && is_array($details)) {
            $point = $details;
            $point['id'] = $point['id'] ?? $id;
            break;
        }
    }

    zineps_write_pickup_order_address($order, $point);
}

function zineps_admin_pickup_point_html($pickup, $details)
{
    $display = zineps_format_saved_pickup_point($pickup, is_array($details) ? $details : []);
    if ($display === '') {
        return '';
    }

    return '<p><strong>' . esc_html__('Pickup point', 'zineps-shipping-for-woocommerce') . ':</strong> ' . esc_html($display) . '</p>';
}

add_action('woocommerce_order_details_after_order_table', 'zineps_order_details_pickup_point');
function zineps_order_details_pickup_point($order)
{
    $pickup = zineps_order_pickup_point($order);
    $display = $pickup['label'] === '' ? $pickup['id'] : ($pickup['id'] === '' ? $pickup['label'] : $pickup['id'] . ' - ' . $pickup['label']);
    if ($display === '') {
        return;
    }

    echo '<p class="zineps-order-pickup-point"><strong>' . esc_html__('Pickup point', 'zineps-shipping-for-woocommerce') . ':</strong> ' . esc_html($display) . '</p>';
}

add_filter('woocommerce_email_format_string', 'zineps_pickup_email_placeholders', 20, 2);
function zineps_pickup_email_placeholders($string, $email)
{
    if (!is_string($string) || strpos($string, '{zineps_pickup_') === false) {
        return $string;
    }

    $order = is_object($email) && isset($email->object) ? $email->object : null;
    $pickup = zineps_order_pickup_point($order);

    return str_replace(
        ['{zineps_pickup_point}', '{zineps_pickup_address}'],
        [sanitize_text_field($pickup['id']), sanitize_text_field($pickup['label'])],
        $string
    );
}

add_action('woocommerce_email_order_meta', 'zineps_email_pickup_point', 20, 3);
function zineps_email_pickup_point($order, $sent_to_admin, $plain_text)
{
    $pickup = zineps_order_pickup_point($order);
    if ($pickup['label'] === '') {
        return;
    }
    $display = $pickup['id'] === '' ? $pickup['label'] : $pickup['id'] . ' - ' . $pickup['label'];
    $label = __('Pickup point', 'zineps-shipping-for-woocommerce');

    if ($plain_text) {
        echo $label . ': ' . sanitize_text_field($display) . "\n";
    } else {
        echo '<p><strong>' . esc_html($label) . ':</strong> ' . esc_html($display) . '</p>';
    }
}

add_filter('woocommerce_order_item_display_meta_value', 'zineps_format_order_pickup_meta', 10, 3);
function zineps_format_order_pickup_meta($value, $meta, $item)
{
    if (!is_object($meta) || $meta->key !== 'zineps_pickup') {
        return $value;
    }
    $point = is_object($item) && method_exists($item, 'get_meta') ? $item->get_meta('_zineps_pickup_details') : null;

    return esc_html(zineps_format_saved_pickup_point($value, is_array($point) ? $point : []));
}

add_filter('woocommerce_order_item_display_meta_key', 'zineps_format_order_pickup_meta_key', 10, 2);
function zineps_format_order_pickup_meta_key($key, $meta)
{
    return $meta->key === 'zineps_pickup' ? __('Pickup point', 'zineps-shipping-for-woocommerce') : $key;
}

function zineps_hosted_pickup_status($method)
{
    $selection = zineps_verified_pickup($method);
    $point = $selection['point'] ?? [];
    $id = $point['id'] ?? '';
    $label = $id ? zineps_pickup_point_label($point) : '';
    $html = '<div class="zineps-hosted-pickup"><p>' . esc_html($label) . '</p>'
        . '<input type="hidden" class="zineps-pickup-point" name="zineps_pickup_point" value="' . esc_attr($id) . '">'
        . '<button type="button" class="button zineps-launch-pickup">'
        . esc_html($id ? __('Change pickup point', 'zineps-shipping-for-woocommerce') : __('Select pickup point', 'zineps-shipping-for-woocommerce'))
        . '</button><p class="zineps-pickup-error" role="alert"></p></div>';
    return ['pickup_point' => true, 'html' => $html];
}

function zineps_pickup_checkout_field_names()
{
    $names = ['ship_to_different_address', 'order_comments'];
    foreach (WC()->checkout()->get_checkout_fields() as $group) {
        foreach ($group as $name => $field) {
            if (($field['type'] ?? '') !== 'password' && !preg_match('/password|payment|card|nonce|security|token|account|terms/i', $name)) {
                $names[] = $name;
            }
        }
    }
    return $names;
}

add_filter('woocommerce_checkout_get_value', 'zineps_restore_pickup_checkout_value', 10, 2);
function zineps_restore_pickup_checkout_value($value, $key)
{
    $fields = WC()->session ? WC()->session->get('zineps_pickup_checkout_fields') : [];
    return $value === null && is_array($fields) && array_key_exists($key, $fields) ? $fields[$key] : $value;
}

add_filter('woocommerce_ship_to_different_address_checked', 'zineps_restore_pickup_shipping_toggle');
function zineps_restore_pickup_shipping_toggle($checked)
{
    $fields = WC()->session ? WC()->session->get('zineps_pickup_checkout_fields') : null;
    return is_array($fields) ? !empty($fields['ship_to_different_address']) : $checked;
}

add_action('woocommerce_checkout_create_order', 'zineps_bind_pickup_checkout_to_order');
add_action('woocommerce_store_api_checkout_update_order_from_request', 'zineps_bind_pickup_checkout_to_order', 4);
function zineps_bind_pickup_checkout_to_order($order)
{
    $reference = WC()->session ? WC()->session->get('zineps_pickup_checkout_reference') : null;
    if ($reference && $order instanceof WC_Order) {
        $order->update_meta_data('_zineps_pickup_checkout_reference', $reference);
    }
}

add_action('woocommerce_checkout_order_created', 'zineps_record_pickup_checkout_order');
add_action('woocommerce_store_api_checkout_order_processed', 'zineps_record_pickup_checkout_order');
function zineps_record_pickup_checkout_order($order)
{
    $reference = WC()->session ? WC()->session->get('zineps_pickup_checkout_reference') : null;
    if ($reference && $order->get_meta('_zineps_pickup_checkout_reference') === $reference) {
        WC()->session->set('zineps_pickup_checkout_order_id', $order->get_id());
    }
}

add_action('wp', 'zineps_cleanup_paid_pickup_checkout');
function zineps_cleanup_paid_pickup_checkout()
{
    $order_id = WC()->session ? WC()->session->get('zineps_pickup_checkout_order_id') : null;
    if ($order_id) {
        zineps_finish_pickup_checkout($order_id);
    }
}

add_action('woocommerce_payment_complete', 'zineps_finish_pickup_checkout');
add_action('woocommerce_order_status_changed', 'zineps_finish_pickup_checkout');
add_action('woocommerce_thankyou', 'zineps_finish_pickup_checkout');
function zineps_finish_pickup_checkout($order_id)
{
    $reference = WC()->session ? WC()->session->get('zineps_pickup_checkout_reference') : null;
    $order = wc_get_order($order_id);
    if (!$order || !$reference || $order->has_status(['pending', 'failed', 'cancelled'])
        || $order->get_meta('_zineps_pickup_checkout_reference') !== $reference) {
        return;
    }
    zineps_clear_verified_pickup();
    WC()->session->set('zineps_pickup_checkout_fields', null);
    WC()->session->set('zineps_pickup_checkout_notes', null);
    WC()->session->set('zineps_pickup_checkout_reference', null);
    WC()->session->set('zineps_pickup_checkout_order_id', null);
}

add_action('wp_ajax_zineps_launch_pickup', 'zineps_launch_pickup');
add_action('wp_ajax_nopriv_zineps_launch_pickup', 'zineps_launch_pickup');
function zineps_launch_pickup()
{
    check_ajax_referer('zineps-pickup-nonce', 'security');
    if (!zineps_rest_bootstrap_woocommerce()) {
        wp_send_json_error(['message' => __('WooCommerce session is not available.', 'zineps-shipping-for-woocommerce')], 500);
    }
    $result = zineps_create_pickup_session(isset($_POST['checkout_fields']) ? wp_unslash($_POST['checkout_fields']) : null, (int) ($_POST['method_id'] ?? 0));
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 400);
    }
    wp_send_json_success($result);
}
