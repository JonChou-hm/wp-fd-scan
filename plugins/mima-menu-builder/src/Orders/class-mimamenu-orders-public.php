<?php
if (!defined('ABSPATH')) {
    exit;
}

class MimaMenu_Orders_Public {

    public function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_assets']);
        add_action('wp_ajax_mimamenu_get_order_config', [$this, 'ajax_get_config']);
        add_action('wp_ajax_nopriv_mimamenu_get_order_config', [$this, 'ajax_get_config']);
        add_action('wp_ajax_mimamenu_get_item_details', [$this, 'ajax_get_item_details']);
        add_action('wp_ajax_nopriv_mimamenu_get_item_details', [$this, 'ajax_get_item_details']);
        add_action('wp_ajax_mimamenu_submit_order', [$this, 'ajax_submit_order']);
        add_action('wp_ajax_nopriv_mimamenu_submit_order', [$this, 'ajax_submit_order']);
        add_action('wp_ajax_mimamenu_track_order', [$this, 'ajax_track_order']);
        add_action('wp_ajax_nopriv_mimamenu_track_order', [$this, 'ajax_track_order']);
        add_action('wp_ajax_mimamenu_public_order_details', [$this, 'ajax_public_order_details']);
        add_action('wp_ajax_nopriv_mimamenu_public_order_details', [$this, 'ajax_public_order_details']);

                add_action('wp_ajax_mimamenu_get_saved_addresses', [$this, 'ajax_get_saved_addresses']);
        add_action('wp_ajax_nopriv_mimamenu_get_saved_addresses', [$this, 'ajax_get_saved_addresses']);
        add_action('wp_ajax_mimamenu_save_address', [$this, 'ajax_save_address']);
        add_action('wp_ajax_nopriv_mimamenu_save_address', [$this, 'ajax_save_address']);
        add_action('wp_ajax_mimamenu_delete_address', [$this, 'ajax_delete_address']);
        add_action('wp_ajax_nopriv_mimamenu_delete_address', [$this, 'ajax_delete_address']);
add_shortcode('mima_menu_thankyou', [$this, 'shortcode_thankyou']);
        add_shortcode('mimamenu_thankyou', [$this, 'shortcode_thankyou']);
        add_shortcode('mima_menu_order_status', [$this, 'shortcode_status']);
        add_shortcode('mimamenu_order_status', [$this, 'shortcode_status']);
        add_shortcode('mima_menu_checkout', [$this, 'shortcode_checkout']);
        add_shortcode('mimamenu_checkout', [$this, 'shortcode_checkout']);

        // Hidden legacy aliases for auto-created pages from older builds.
        add_shortcode('easymenu_thankyou', [$this, 'shortcode_thankyou']);
        add_shortcode('easymenu_order_status', [$this, 'shortcode_status']);
        add_shortcode('easymenu_checkout', [$this, 'shortcode_checkout']);
    }

    public static function is_enabled() {
        if (function_exists('mimamenu_is_pro_enabled') && !mimamenu_is_pro_enabled()) {
            return false;
        }
        $s = MimaMenu_Orders_Service::get_settings();
        return !empty($s['enabled']);
    }

    private function pro_shortcode_notice($feature) {
        // Pro checkout/order pages are intentionally hidden in the free build for now.
        return '';
    }

    public static function enqueue_front_assets($currency = '') {
        if (!self::is_enabled()) return;

        // IMPORTANT:
        // We render the cart UI into the host page (top window) when the menu is inside an iframe.
        // orders.js already injects the required CSS for the host drawer/button.
        // Loading orders.css was overriding those injected styles (changing drawer position/behavior)
        // and could cause the close button to freeze.
        $orders_js = MIMAMENU_PATH . 'public/orders.js';
        $orders_ver = file_exists($orders_js) ? filemtime($orders_js) : MIMAMENU_VERSION;
        wp_enqueue_script('mimamenu-orders', MIMAMENU_URL . 'public/orders.js', ['jquery'], $orders_ver, true);

        if (function_exists('mimamenu_get_current_frontend_lang') && function_exists('mimamenu_frontend_i18n_labels')) {
            $ezm_front_lang = mimamenu_get_current_frontend_lang();
            $ezm_i18n_map = function_exists('mimamenu_frontend_i18n_all_labels') ? mimamenu_frontend_i18n_all_labels() : array();
            wp_add_inline_script(
                'mimamenu-orders',
                'window.MimaMenuActiveLang=' . wp_json_encode($ezm_front_lang) . ';window.MimaMenuI18n=' . wp_json_encode(mimamenu_frontend_i18n_labels($ezm_front_lang)) . ';window.MimaMenuI18nMap=' . wp_json_encode($ezm_i18n_map) . ';',
                'before'
            );
        }

        // Pass local Leaflet asset URLs to the address picker without using external CDNs.
        wp_add_inline_script(
            'mimamenu-orders',
            'window.MimaMenuLeaflet=window.MimaMenuLeaflet||{css_url:' . wp_json_encode(MIMAMENU_URL . 'assets/vendor/leaflet/leaflet.css') . ',js_url:' . wp_json_encode(MIMAMENU_URL . 'assets/vendor/leaflet/leaflet.js') . '};',
            'before'
        );

        $s = MimaMenu_Orders_Service::get_settings();
        $curr = $currency ? strtoupper(sanitize_text_field($currency)) : '';
        if (!$curr) {
            $active_currencies = get_option('mimamenu_active_currencies', ['USD']);
            if (!is_array($active_currencies) || !$active_currencies) {
                $active_currencies = ['USD'];
            }
            $curr = strtoupper(sanitize_text_field((string) $active_currencies[0]));
        }

        wp_localize_script('mimamenu-orders', 'MimaMenuOrders', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mimamenu_public'),
            'is_logged_in' => is_user_logged_in(),
            'currency' => $curr,
            'poll_interval' => absint($s['poll_interval']),
            'cart_url' => home_url('/cart/'),
            'menu_url' => home_url('/menu/'),
            // Checkout URL is auto-managed from Ordering settings.
            'checkout_url' => MimaMenu_Orders_Service::get_checkout_url(),
            'allow_delivery' => !empty($s['allow_delivery']) ? 1 : 0,
            'allow_pickup' => !empty($s['allow_pickup']) ? 1 : 0,
            'payment_methods' => [
                'delivery' => MimaMenu_Orders_Service::get_payment_methods_for_order_type('delivery'),
                'pickup' => MimaMenu_Orders_Service::get_payment_methods_for_order_type('pickup'),
            ],
        ]);
    }

    public function maybe_enqueue_assets() {
        if (!self::is_enabled()) return;
        global $post;
        if (!is_object($post)) return;

        $content = $post->post_content ?? '';
        if (
            has_shortcode($content, 'mima_menu') ||
            has_shortcode($content, 'mimamenu') ||
            has_shortcode($content, 'mima_menu_order_status') ||
            has_shortcode($content, 'mimamenu_order_status') ||
            has_shortcode($content, 'easymenu_order_status') ||
            has_shortcode($content, 'mima_menu_thankyou') ||
            has_shortcode($content, 'mimamenu_thankyou') ||
            has_shortcode($content, 'easymenu_thankyou') ||
            has_shortcode($content, 'mima_menu_checkout') ||
            has_shortcode($content, 'mimamenu_checkout') ||
            has_shortcode($content, 'easymenu_checkout')
        ) {
            // Respect the currently selected currency on the front-end.
            // Theme1 switches currency by reloading the page with ?cur=XXX.
            // If we enqueue orders.js without passing currency, the cart will render prices without currency.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only currency switch parameter.
        $cur = isset($_GET['cur']) ? sanitize_text_field(wp_unslash($_GET['cur'])) : '';
            self::enqueue_front_assets($cur);
            // Extra assets for the Order Status page
            if (has_shortcode($content, 'mima_menu_order_status') || has_shortcode($content, 'mimamenu_order_status') || has_shortcode($content, 'easymenu_order_status')) {
                $css = MIMAMENU_PATH . 'public/status.css';
                $js  = MIMAMENU_PATH . 'public/status.js';
                $css_ver = file_exists($css) ? filemtime($css) : MIMAMENU_VERSION;
                $js_ver  = file_exists($js) ? filemtime($js) : MIMAMENU_VERSION;
                wp_enqueue_style('mimamenu-order-status', MIMAMENU_URL . 'public/status.css', [], $css_ver);
                wp_enqueue_script('mimamenu-order-status', MIMAMENU_URL . 'public/status.js', ['jquery'], $js_ver, true);
                if (function_exists('mimamenu_get_current_frontend_lang') && function_exists('mimamenu_frontend_i18n_labels')) {
                    $ezm_front_lang = mimamenu_get_current_frontend_lang();
                    $ezm_i18n_map = function_exists('mimamenu_frontend_i18n_all_labels') ? mimamenu_frontend_i18n_all_labels() : [$ezm_front_lang => mimamenu_frontend_i18n_labels($ezm_front_lang)];
                    wp_add_inline_script(
                        'mimamenu-order-status',
                        'window.MimaMenuActiveLang=' . wp_json_encode($ezm_front_lang) . ';window.MimaMenuI18n=' . wp_json_encode(mimamenu_frontend_i18n_labels($ezm_front_lang)) . ';window.MimaMenuI18nMap=' . wp_json_encode($ezm_i18n_map) . ';',
                        'before'
                    );
                }
                wp_localize_script('mimamenu-order-status', 'MimaMenuOrderStatus', [
                    'ajax_url' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('mimamenu_public'),
                    'poll_interval' => absint(MimaMenu_Orders_Service::get_settings()['poll_interval']),
                ]);
            }
        }
    }

    
    public function ajax_get_config() {
        // Public endpoint; we do not hard-fail for nonces on the catalog side.
        try {
        // Public endpoint; we do not hard-fail for nonces on the catalog side.
        $timezone = MimaMenu_Working_Hours::get_timezone();
        $is_open  = MimaMenu_Working_Hours::is_open_now();
$config = [
            'timezone'     => $timezone->getName(),
            'is_open'      => $is_open,
            'server_time'  => (new \DateTimeImmutable('now', $timezone))->format('Y-m-d H:i:s'),
            'checkout_fields' => MimaMenu_Orders_Service::get_checkout_fields(),
            'restaurant_location' => MimaMenu_Orders_Service::get_restaurant_profile_location(),
            'delivery_zones' => MimaMenu_Orders_Service::get_delivery_zones(),
        ];

        $config['next_open_slots'] = MimaMenu_Working_Hours::get_next_open_slots(600, 15, 7);
            wp_send_json_success($config);
        } catch (\Throwable $e) {
            // Never crash the front-end cart if working-hours logic fails on the server.
            $tz = wp_timezone();
            $fallback = [
                'timezone' => $tz->getName(),
                'is_open' => true,
                'server_time' => (new \DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s'),
                'checkout_fields' => MimaMenu_Orders_Service::get_checkout_fields(),
                'restaurant_location' => MimaMenu_Orders_Service::get_restaurant_profile_location(),
                'delivery_zones' => MimaMenu_Orders_Service::get_delivery_zones(),
                'next_open_slots' => [],
            ];
            wp_send_json_success($fallback);
        }
    }

    
    public function ajax_get_item_details() {
        // Public endpoint; keep it stable and safe.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public item details parameter.
        $item_id = isset($_REQUEST['item_id']) ? absint($_REQUEST['item_id']) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public item details parameter.
        $currency = isset($_REQUEST['currency']) ? strtoupper(sanitize_text_field(wp_unslash($_REQUEST['currency']))) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public item details parameter.
        $lang = isset($_REQUEST['lang']) ? strtolower(substr(sanitize_key(wp_unslash($_REQUEST['lang'])), 0, 2)) : '';

        if (!$item_id) {
            wp_send_json_error(['message' => 'missing_item_id'], 400);
        }

        if (!$currency) {
            $currs = get_option('mimamenu_active_currencies', ['USD']);
            $currs = is_array($currs) ? array_values(array_filter(array_map('trim', (array) $currs))) : ['USD'];
            $currency = strtoupper((string) ($currs[0] ?? 'USD'));
        }

        try {
            $details = MimaMenu_Orders_Service::get_item_details($item_id, $currency, $lang);
            if (!$details) {
                wp_send_json_error(['message' => 'not_found'], 404);
            }
            wp_send_json_success($details);
        } catch (\Throwable $e) {
            wp_send_json_error(['message' => 'server_error'], 500);
        }
    }

public function ajax_submit_order() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if ($nonce) {
            wp_verify_nonce($nonce, 'mimamenu_public');
        }

        if (!self::is_enabled()) {
            wp_send_json_error(['message' => 'disabled'], 403);
        }

        $settings = MimaMenu_Orders_Service::get_settings();

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload is decoded first and each value is sanitized before use.
        $payload = isset($_POST['payload']) ? wp_unslash($_POST['payload']) : '';
        $payload = is_string($payload) ? json_decode($payload, true) : null;
        if (!is_array($payload)) {
            wp_send_json_error(['message' => 'bad_payload'], 400);
        }

        $currency = isset($payload['currency']) ? strtoupper(sanitize_text_field($payload['currency'])) : '';
        if (!$currency) {
            $currs = get_option('mimamenu_active_currencies', ['USD']);
            $currs = is_array($currs) ? array_values(array_filter(array_map('trim', (array) $currs))) : ['USD'];
            $currency = strtoupper((string) ($currs[0] ?? 'USD'));
        }

        // Open/Closed + preorder validation
        $is_open_now = MimaMenu_Working_Hours::is_open_now();
        $preorder_for = '';
        if (isset($payload['checkout']) && is_array($payload['checkout']) && isset($payload['checkout']['preorder_for'])) {
            $preorder_for = sanitize_text_field(wp_unslash($payload['checkout']['preorder_for']));
        }

        if (!$is_open_now && $preorder_for === '') {
            wp_send_json_error(['message' => 'closed'], 409);
        }

        if ($preorder_for !== '') {
            // Validate against generated slots (7 days ahead, 15-min interval)
            $slots = MimaMenu_Working_Hours::get_next_open_slots(600, 15, 7);
            $allowed = [];
            foreach ($slots as $s) {
                if (is_array($s) && isset($s['value'])) {
                    $allowed[] = (string) $s['value'];
                }
            }
            if (!in_array($preorder_for, $allowed, true)) {
                wp_send_json_error(['message' => 'invalid_preorder'], 400);
            }
        }

        $order_type = isset($payload['order_type']) ? sanitize_key($payload['order_type']) : 'delivery';
        if (!in_array($order_type, ['delivery','pickup'], true)) $order_type = 'delivery';

        if ($order_type === 'delivery' && empty($settings['allow_delivery'])) {
            wp_send_json_error(['message' => 'delivery_disabled'], 400);
        }
        if ($order_type === 'pickup' && empty($settings['allow_pickup'])) {
            wp_send_json_error(['message' => 'pickup_disabled'], 400);
        }

        $cart = isset($payload['cart']) && is_array($payload['cart']) ? $payload['cart'] : [];
        if (!$cart) {
            wp_send_json_error(['message' => 'empty_cart'], 400);
        }

        $zone_id = isset($payload['zone_id']) ? absint($payload['zone_id']) : 0;
        $tip = isset($payload['tip_amount']) ? (float) $payload['tip_amount'] : null;

        $totals = MimaMenu_Orders_Service::calculate_totals($cart, $currency, $order_type, $zone_id, $tip);

        if (!empty($settings['min_order_enabled'])) {
            $min = (float) $settings['min_order_amount'];
            if ($totals['subtotal'] < $min) {
                wp_send_json_error(['message' => 'min_order', 'min' => $min], 400);
            }
        }

        $checkout = isset($payload['checkout']) && is_array($payload['checkout']) ? $payload['checkout'] : [];
        if ($preorder_for !== '') { $checkout['preorder_for'] = $preorder_for; }

        $fields_def = MimaMenu_Orders_Service::get_checkout_fields();

        $customer_name = '';
        $customer_phone = '';
        $customer_email = '';
        $note = '';

        $pickup_skip_fields = [
            'address',
            'address_name',
            'place_type',
            'building_number',
            'door_number',
            'door',
            'instructions',
            'note_to_driver',
            'preferred_contact_method',
        ];

        foreach ($fields_def as $f) {
            if (empty($f['enabled'])) continue;
            $k = $f['key'];
            $val = isset($checkout[$k]) ? sanitize_text_field($checkout[$k]) : '';
            $required = !empty($f['required']);

            if ($order_type === 'pickup' && in_array($k, $pickup_skip_fields, true)) {
                $required = false;
            }

            if ($required && $val === '') {
                wp_send_json_error(['message' => 'missing_field', 'field' => $k], 400);
            }
            if ($k === 'name') $customer_name = $val;
            if ($k === 'phone') $customer_phone = $val;
            if ($k === 'email') $customer_email = sanitize_email($val);
            if ($k === 'note') $note = sanitize_textarea_field($val);
        }

        $address = isset($payload['address']) && is_array($payload['address']) ? $payload['address'] : [];
        if ($order_type === 'delivery') {
            if (empty($address['address_line']) && !empty($checkout['address'])) {
                $address['address_line'] = sanitize_text_field($checkout['address']);
                $address['address'] = sanitize_text_field($checkout['address']);
            }
            if (empty($address['address_name']) && !empty($checkout['address_name'])) {
                $address['address_name'] = sanitize_text_field($checkout['address_name']);
            }
            if (empty($address['building_number']) && !empty($checkout['building_number'])) {
                $address['building_number'] = sanitize_text_field($checkout['building_number']);
            }
            if (empty($address['door_number']) && !empty($checkout['door_number'])) {
                $address['door_number'] = sanitize_text_field($checkout['door_number']);
            }
            if (empty($address['door']) && !empty($checkout['door'])) {
                $address['door'] = sanitize_text_field($checkout['door']);
            }
            if (empty($address['instructions']) && !empty($checkout['instructions'])) {
                $address['instructions'] = sanitize_text_field($checkout['instructions']);
            }
            if (empty($address['note_to_driver']) && !empty($checkout['note_to_driver'])) {
                $address['note_to_driver'] = sanitize_text_field($checkout['note_to_driver']);
            }

            // Minimal address validation
            $addr_line = isset($address['address_line']) ? sanitize_text_field($address['address_line']) : '';
            if ($addr_line === '') {
                wp_send_json_error(['message' => 'missing_address'], 400);
            }
        } else {
            $address = [];
        }

        if ($order_type === 'delivery') {
            $address_lat = isset($checkout['address_lat']) ? (float) $checkout['address_lat'] : (isset($address['lat']) ? (float) $address['lat'] : 0.0);
            $address_lng = isset($checkout['address_lng']) ? (float) $checkout['address_lng'] : (isset($address['lng']) ? (float) $address['lng'] : 0.0);

            if ($address_lat == 0.0 && $address_lng == 0.0 && !empty($checkout['location']) && is_string($checkout['location'])) {
                $parts = array_map('trim', explode(',', (string) $checkout['location']));
                if (count($parts) === 2) {
                    $address_lat = (float) $parts[0];
                    $address_lng = (float) $parts[1];
                }
            }

            if ($address_lat == 0.0 && $address_lng == 0.0) {
                wp_send_json_error(['message' => 'missing_location'], 400);
            }

            $zone_match = MimaMenu_Orders_Service::match_delivery_zone_for_coordinates($address_lat, $address_lng);
            if (!$zone_match) {
                wp_send_json_error(['message' => 'out_of_delivery_area'], 400);
            }

            if (!empty($zone_match['min_order']) && $totals['subtotal'] < (float) $zone_match['min_order']) {
                wp_send_json_error([
                    'message' => 'min_order_zone',
                    'min' => (float) $zone_match['min_order'],
                    'zone_name' => isset($zone_match['name']) ? $zone_match['name'] : '',
                ], 400);
            }

            $address['lat'] = $address_lat;
            $address['lng'] = $address_lng;
            if (!empty($zone_match['distance_km'])) {
                $address['distance_km'] = (float) $zone_match['distance_km'];
            }
            $address['delivery_zone'] = [
                'index' => isset($zone_match['index']) ? (int) $zone_match['index'] : 0,
                'name' => isset($zone_match['name']) ? (string) $zone_match['name'] : '',
                'zone_type' => isset($zone_match['zone_type']) ? (string) $zone_match['zone_type'] : 'radius',
                'radius_km' => isset($zone_match['radius_km']) ? (float) $zone_match['radius_km'] : 0.0,
                'fee' => isset($zone_match['fee']) ? (float) $zone_match['fee'] : 0.0,
                'min_order' => isset($zone_match['min_order']) ? (float) $zone_match['min_order'] : 0.0,
                'eta' => isset($zone_match['eta']) ? (string) $zone_match['eta'] : '',
            ];

            $totals['delivery_fee'] = isset($zone_match['fee']) ? round((float) $zone_match['fee'], 2) : 0.0;
            $totals['total'] = round((float) $totals['subtotal'] + (float) $totals['delivery_fee'] + (float) $totals['tax_amount'] + (float) $totals['tip_amount'], 2);
        }

        $available_pm = MimaMenu_Orders_Service::get_payment_methods_for_order_type($order_type);
        $allowed_pm = array_values(array_filter(array_map(function($method){
            return isset($method['key']) ? sanitize_key($method['key']) : '';
        }, $available_pm)));
        $pm = isset($payload['payment_method']) ? sanitize_key($payload['payment_method']) : '';
        if ($pm === '' || !in_array($pm, $allowed_pm, true)) {
            $pm = !empty($allowed_pm) ? $allowed_pm[0] : 'cod';
        }

        $order_id = MimaMenu_Orders_DB::insert_order([
            'status' => 'pending',
            'order_type' => $order_type,
            'currency' => $currency,
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'delivery_fee' => $totals['delivery_fee'],
            'tip_amount' => $totals['tip_amount'],
            'total' => $totals['total'],
            'customer_name' => $customer_name,
            'customer_phone' => $customer_phone,
            'customer_email' => $customer_email,
            'address_json' => $address,
            'checkout_fields_json' => $checkout,
            'payment_method' => $pm,
            'payment_status' => 'unpaid',
            'is_preorder' => ($preorder_for !== '' ? 1 : 0),
            'scheduled_for' => ($preorder_for !== '' ? $preorder_for : null),
        ]);

        if (!$order_id) {
            wp_send_json_error(['message' => 'create_failed'], 500);
        }

        // Insert items
        foreach ($cart as $ci) {
            if (!is_array($ci)) {
                continue;
            }

            // Be defensive: support legacy key names and always store a usable item name snapshot.
            $item_id = 0;
            if (isset($ci['item_id'])) {
                $item_id = absint($ci['item_id']);
            } elseif (isset($ci['id'])) {
                $item_id = absint($ci['id']);
            }

            $qty = 1;
            if (isset($ci['qty'])) {
                $qty = max(1, absint($ci['qty']));
            } elseif (isset($ci['quantity'])) {
                $qty = max(1, absint($ci['quantity']));
            }

            $unit = isset($ci['base_price']) ? (float) $ci['base_price'] : (isset($ci['unit_price']) ? (float) $ci['unit_price'] : 0);
            $addons_total = isset($ci['addons_total']) ? (float) $ci['addons_total'] : 0;
            if ($addons_total <= 0 && isset($ci['addons']) && is_array($ci['addons'])) {
                foreach ($ci['addons'] as $a) {
                    if (!is_array($a)) continue;
                    $addons_total += isset($a['price']) ? (float) $a['price'] : 0;
                }
            }
            $line = ($unit + $addons_total) * $qty;

            $name_snapshot = '';
            if (isset($ci['name'])) {
                $name_snapshot = sanitize_text_field($ci['name']);
            } elseif (isset($ci['title'])) {
                $name_snapshot = sanitize_text_field($ci['title']);
            }

            // Fallback to the post title if name is missing (can happen on addon-mapped cart lines).
            if ($name_snapshot === '' && $item_id > 0) {
                $post_obj = get_post($item_id);
                if ($post_obj && !empty($post_obj->post_title)) {
                    $name_snapshot = sanitize_text_field($post_obj->post_title);
                }
            }
            MimaMenu_Orders_DB::insert_order_item($order_id, [
                'item_id' => $item_id,
                'item_name_snapshot' => $name_snapshot,
                'qty' => $qty,
                'unit_price' => $unit,
                'line_total' => $line,
                'addons' => isset($ci['addons']) ? $ci['addons'] : [],
                'notes' => isset($ci['note']) ? $ci['note'] : $note,
            ]);
        }

        MimaMenu_Orders_DB::log_status($order_id, null, 'pending', 0, 'Order created');

        $order = MimaMenu_Orders_DB::get_order($order_id);

        // Prefer redirecting to the public Order Status board (Snoonu-style tracking).
        // If the page hasn't been created yet, create it now (when ordering is enabled).
        $status_id   = (int) get_option('mimamenu_order_status_page_id', 0);
        if (!$status_id) {
            $status_id = (int) MimaMenu_Orders_Service::ensure_order_status_page();
        }
        $thankyou_id = (int) get_option('mimamenu_thankyou_page_id', 0);

        $redirect = '';
        $target_id = 0;
        if ($status_id && get_post_status($status_id)) {
            $target_id = $status_id;
        } elseif ($thankyou_id && get_post_status($thankyou_id)) {
            $target_id = $thankyou_id;
        }

        if ($target_id) {
            $redirect = get_permalink($target_id);
            if ($redirect) {
                $redirect = add_query_arg([
                    'order_id'  => (int) $order_id,
                    'order_key' => $order ? (string) $order->order_key : '',
                ], $redirect);
            }
        }

        wp_send_json_success([
            'order_id' => $order_id,
            'order_key' => $order ? $order->order_key : '',
            'redirect' => $redirect,
        ]);
    }

    
public function ajax_public_order_details() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if ($nonce) {
        wp_verify_nonce($nonce, 'mimamenu_public');
    }

    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $order_key = isset($_POST['order_key']) ? sanitize_text_field(wp_unslash($_POST['order_key'])) : '';

    if (!$order_id || $order_key === '') {
        wp_send_json_error(['message' => 'bad_request'], 400);
    }

    $order = MimaMenu_Orders_DB::get_order($order_id);
    if (!$order) {
        wp_send_json_error(['message' => 'not_found'], 404);
    }

    if (!hash_equals((string)$order->order_key, (string)$order_key)) {
        wp_send_json_error(['message' => 'forbidden'], 403);
    }

    $items_out = $this->get_order_status_items_payload($order_id);

    $addr = null;
    if (!empty($order->address_json)) {
        $decoded = json_decode((string)$order->address_json, true);
        if (is_array($decoded)) $addr = $decoded;
    }

    wp_send_json_success([
        'order_id' => (int)$order->id,
        'status' => (string)$order->status,
        'order_type' => (string)$order->order_type,
        'subtotal' => isset($order->subtotal) ? (float)$order->subtotal : 0.0,
        'delivery_fee' => isset($order->delivery_fee) ? (float)$order->delivery_fee : 0.0,
        'total' => (float)$order->total,
        'currency' => (string)$order->currency,
        'created_at' => class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::format_mysql_utc((string)$order->created_at) : (string)$order->created_at,
        'items' => $items_out,
        'address' => $addr,
    ]);
}

public function ajax_track_order() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if ($nonce) {
            wp_verify_nonce($nonce, 'mimamenu_public');
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $order_key = isset($_POST['order_key']) ? sanitize_text_field(wp_unslash($_POST['order_key'])) : '';
        $phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';

        $order = MimaMenu_Orders_DB::get_order($order_id);
        if (!$order) {
            wp_send_json_error(['message' => 'not_found'], 404);
        }

        if ($order_key && hash_equals((string)$order->order_key, (string)$order_key)) {
            // ok
        } elseif ($phone && !empty($order->customer_phone) && $phone === (string)$order->customer_phone) {
            // ok
        } else {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        wp_send_json_success([
            'order_id' => (int) $order->id,
            'status' => (string) $order->status,
            'order_type' => (string) $order->order_type,
            'total' => (float) $order->total,
            'currency' => (string) $order->currency,
            'created_at' => class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::format_mysql_utc((string) $order->created_at) : (string) $order->created_at,
        ]);
    }

    private function get_order_status_items_payload($order_id) {
        $items = MimaMenu_Orders_DB::get_order_items($order_id);
        $items_out = [];
        if (!is_array($items) || empty($items)) {
            return $items_out;
        }

        global $wpdb;
        $items_table = $wpdb->prefix . 'mimamenu_items';
        $addon_groups_table = $wpdb->prefix . 'mimamenu_addon_groups';
        $addon_items_table  = $wpdb->prefix . 'mimamenu_addon_items';
        $item_addons_table  = $wpdb->prefix . 'mimamenu_item_addons';

        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        $lang = is_string($locale) && $locale !== '' ? strtolower(substr($locale, 0, 2)) : 'en';

        $addon_group_name_col = 'group_names';
        $addon_item_name_col  = 'names';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $has_group_names = $wpdb->get_var("SHOW COLUMNS FROM {$addon_groups_table} LIKE 'group_names'");
        if (empty($has_group_names)) {
            $addon_group_name_col = 'names';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $has_item_names = $wpdb->get_var("SHOW COLUMNS FROM {$addon_items_table} LIKE 'names'");
        if (empty($has_item_names)) {
            $addon_item_name_col = 'item_names';
        }

        $image_cache = [];
        $group_cache = [];
        $choice_group_cache = [];

        foreach ($items as $it) {
            $item_id = isset($it->item_id) ? absint($it->item_id) : 0;
            $image_url = '';
            if ($item_id) {
                if (!isset($image_cache[$item_id])) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                    $image_cache[$item_id] = (string) $wpdb->get_var($wpdb->prepare("SELECT image FROM {$items_table} WHERE id = %d", $item_id));
                }
                $image_url = (string) $image_cache[$item_id];
            }

            $addons = [];
            if (isset($it->addons_json) && $it->addons_json) {
                $decoded = json_decode((string) $it->addons_json, true);
                if (is_array($decoded)) {
                    $addons = $decoded;
                }
            }

            if (!empty($addons) && is_array($addons)) {
                foreach ($addons as &$ad) {
                    if (!is_array($ad)) {
                        continue;
                    }
                    $gid = isset($ad['group_id']) ? absint($ad['group_id']) : 0;
                    $gname = isset($ad['group_name']) ? sanitize_text_field((string) $ad['group_name']) : '';
                    if (!$gid && $gname === '') {
                        $choice_name = isset($ad['name']) ? sanitize_text_field((string) $ad['name']) : '';
                        if ($choice_name !== '' && $item_id) {
                            $cache_key = $item_id . '|' . $choice_name;
                            if (!isset($choice_group_cache[$cache_key])) {
                                $like = '%' . $wpdb->esc_like($choice_name) . '%';
                                $sql = "SELECT ia.addon_id AS gid, ag.{$addon_group_name_col} AS gnames "
                                     . "FROM {$item_addons_table} ia "
                                     . "JOIN {$addon_groups_table} ag ON ag.id = ia.addon_id "
                                     . "JOIN {$addon_items_table} ai ON ai.group_id = ia.addon_id "
                                     . "WHERE ia.item_id = %d AND ai.{$addon_item_name_col} LIKE %s "
                                     . "LIMIT 1";
                                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                                $row = $wpdb->get_row($wpdb->prepare($sql, $item_id, $like), ARRAY_A);
                                $choice_group_cache[$cache_key] = $row ? $row : false;
                            }
                            $row = $choice_group_cache[$cache_key];
                            if (is_array($row) && !empty($row['gid'])) {
                                $gid = absint($row['gid']);
                                $raw = isset($row['gnames']) ? (string) $row['gnames'] : '';
                                if ($raw !== '') {
                                    $picked = '';
                                    $j = json_decode($raw, true);
                                    if (is_array($j)) {
                                        if (isset($j[$lang]) && $j[$lang] !== '') {
                                            $picked = (string) $j[$lang];
                                        } else {
                                            foreach (['en','ar','fa'] as $k) {
                                                if (isset($j[$k]) && $j[$k] !== '') {
                                                    $picked = (string) $j[$k];
                                                    break;
                                                }
                                            }
                                        }
                                    } else {
                                        $picked = $raw;
                                    }
                                    $gname = sanitize_text_field($picked ? $picked : 'Add-ons');
                                }
                            }
                        }
                    }

                    if ($gid && $gname === '') {
                        if (!isset($group_cache[$gid])) {
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                            $raw = (string) $wpdb->get_var($wpdb->prepare("SELECT {$addon_group_name_col} FROM {$addon_groups_table} WHERE id = %d", $gid));
                            $picked = '';
                            if ($raw !== '') {
                                $j = json_decode($raw, true);
                                if (is_array($j)) {
                                    if (isset($j[$lang]) && $j[$lang] !== '') {
                                        $picked = (string) $j[$lang];
                                    } else {
                                        foreach (['en','ar','fa'] as $k) {
                                            if (isset($j[$k]) && $j[$k] !== '') {
                                                $picked = (string) $j[$k];
                                                break;
                                            }
                                        }
                                    }
                                } else {
                                    $picked = $raw;
                                }
                            }
                            $group_cache[$gid] = sanitize_text_field($picked ? $picked : 'Add-ons');
                        }
                        $gname = $group_cache[$gid];
                    }

                    if ($gname !== '') {
                        $ad['group_name'] = $gname;
                    }
                }
                unset($ad);
            }

            $qty = isset($it->qty) ? max(1, (int) $it->qty) : 1;
            $line_total = isset($it->line_total) ? (float) $it->line_total : 0.0;
            $addons_total = 0.0;
            if (!empty($addons)) {
                foreach ($addons as $ad) {
                    if (!is_array($ad)) {
                        continue;
                    }
                    $addons_total += isset($ad['price']) ? (float) $ad['price'] : 0.0;
                }
            }
            $base_unit = isset($it->unit_price) ? (float) $it->unit_price : 0.0;
            if ($base_unit <= 0 && $qty > 0 && $line_total > 0) {
                $base_unit = max(0, ($line_total / $qty) - $addons_total);
            }
            $base_total = $base_unit * $qty;
            $addons_total_all = $addons_total * $qty;
            if ($line_total <= 0) {
                $line_total = $base_total + $addons_total_all;
            }

            $grouped_addons = [];
            if (!empty($addons)) {
                foreach ($addons as $ad) {
                    if (!is_array($ad)) {
                        continue;
                    }
                    $group = isset($ad['group_name']) && $ad['group_name'] !== '' ? (string) $ad['group_name'] : 'Add-ons';
                    if (!isset($grouped_addons[$group])) {
                        $grouped_addons[$group] = [];
                    }
                    $grouped_addons[$group][] = [
                        'name' => isset($ad['name']) ? (string) $ad['name'] : '',
                        'qty' => isset($ad['qty']) ? max(1, absint($ad['qty'])) : 1,
                        'price' => isset($ad['price']) ? (float) $ad['price'] : 0.0,
                    ];
                }
            }

            $name = (string) ($it->item_name_snapshot ?? $it->item_name ?? $it->name ?? $it->title ?? '');
            $items_out[] = [
                'name' => $name !== '' ? $name : 'Item',
                'qty' => $qty,
                'total' => $line_total,
                'base_total' => $base_total,
                'addons_total' => $addons_total_all,
                'notes' => isset($it->notes) ? (string) $it->notes : '',
                'image_url' => $image_url ? esc_url_raw($image_url) : '',
                'grouped_addons' => $grouped_addons,
            ];
        }

        return $items_out;
    }

    private function build_order_status_items_html($items_out, $currency, $lang = '') {
        if (empty($items_out)) {
            return '—';
        }

        $html = '<div class="em-os-items">';
        foreach ($items_out as $it) {
            $name = !empty($it['name']) ? $it['name'] : (function_exists('mimamenu_frontend_label') ? mimamenu_frontend_label('item', $lang) : 'Item');
            $qty  = !empty($it['qty']) ? (int) $it['qty'] : 1;
            $html .= '<div class="em-os-checkout-item">';

            if (!empty($it['image_url'])) {
                $html .= '<div class="em-os-checkout-thumb"><img class="em-os-thumb" src="' . esc_url($it['image_url']) . '" alt="' . esc_attr($name) . '"></div>';
            } else {
                $html .= '<div class="em-os-checkout-thumb em-os-checkout-thumb--empty"></div>';
            }

            $html .= '<div class="em-os-checkout-main">';
            $html .= '<div class="em-os-checkout-name">' . esc_html($name) . '</div>';

            if (!empty($it['grouped_addons']) && is_array($it['grouped_addons'])) {
                $html .= '<div class="em-os-checkout-sub">';
                foreach ($it['grouped_addons'] as $group_name => $choices) {
                    if (!is_array($choices) || empty($choices)) {
                        continue;
                    }
                    $html .= '<div class="em-os-addon-group-title">' . esc_html($group_name) . '</div>';
                    foreach ($choices as $choice) {
                        $price = isset($choice['price']) ? (float) $choice['price'] : 0;
                        $addon_qty = isset($choice['qty']) ? max(1, absint($choice['qty'])) : 1;
                        $qty_html = $addon_qty > 1 ? ' ×' . $addon_qty : '';
                        $price_html = $price > 0 ? ' <span class="em-os-addon-inline-price">(' . esc_html($currency) . ' ' . esc_html(number_format($price, 2)) . ')</span>' : '';
                        $html .= '<div class="em-os-checkout-addon-line">' . esc_html($choice['name']) . esc_html($qty_html) . $price_html . '</div>';
                    }
                }
                $html .= '</div>';
            }

            if (!empty($it['notes'])) {
                $html .= '<div class="em-os-note-box"><div class="em-os-note-title">' . esc_html(function_exists('mimamenu_frontend_label') ? mimamenu_frontend_label('specialRequest', $lang) : 'Special request') . '</div><div class="em-os-note-text">' . esc_html($it['notes']) . '</div></div>';
            }

            $html .= '<div class="em-os-checkout-price">' . esc_html($currency) . ' ' . esc_html(number_format((float) $it['total'], 2)) . '</div>';
            $html .= '</div>';
            $html .= '<div class="em-os-checkout-qty"><span>' . esc_html($qty) . '</span></div>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    public function shortcode_thankyou() {
        if (function_exists('mimamenu_is_pro_enabled') && !mimamenu_is_pro_enabled()) {
            return $this->pro_shortcode_notice(__('Thank You Page', 'mima-menu-builder'));
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only thank-you order parameter.
        $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        if (!$order_id) {
            return '<div class="mimamenu-thankyou">' . esc_html__('Thank you!', 'mima-menu-builder') . '</div>';
        }
        $html = '<div class="mimamenu-thankyou">';
        $html .= '<h3>' . esc_html__('Thank you! Your order has been received.', 'mima-menu-builder') . '</h3>';
        $html .= '<p>' . esc_html__('Order ID:', 'mima-menu-builder') . ' <strong>#' . intval($order_id) . '</strong></p>';
        $html .= '</div>';
        return $html;
    }

    
public function shortcode_status() {
    if (function_exists('mimamenu_is_pro_enabled') && !mimamenu_is_pro_enabled()) {
        return $this->pro_shortcode_notice(__('Order Status', 'mima-menu-builder'));
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order status lookup parameter.
    $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order status lookup key.
        $order_key = isset($_GET['order_key']) ? sanitize_text_field(wp_unslash($_GET['order_key'])) : '';

    if (!$order_id || !$order_key) {
        return '<div class="em-os-wrap"><div class="em-os-card"><h3>Order Status</h3><p>Missing order details.</p></div></div>';
    }

    $order = MimaMenu_Orders_DB::get_order($order_id);
    if (!$order) {
        return '<div class="em-os-wrap"><div class="em-os-card"><h3>Order Status</h3><p>Order not found.</p></div></div>';
    }

    if (!hash_equals((string) $order->order_key, (string) $order_key)) {
        return '<div class="em-os-wrap"><div class="em-os-card"><h3>Order Status</h3><p>Invalid order key.</p></div></div>';
    }

    $status = strtolower((string) ($order->status ?? 'pending'));
    $order_type = strtolower((string) ($order->order_type ?? 'delivery'));
    $currency = (string) ($order->currency ?? '');
    $total = (float) ($order->total ?? 0);
    $created_at = class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::format_mysql_utc((string) ($order->created_at ?? '')) : (string) ($order->created_at ?? '');

    $os_lang = function_exists('mimamenu_get_current_frontend_lang') ? mimamenu_get_current_frontend_lang() : 'en';
    $os_is_rtl = function_exists('mimamenu_frontend_is_rtl_lang') ? mimamenu_frontend_is_rtl_lang($os_lang) : in_array(strtolower(substr($os_lang, 0, 2)), ['ar','fa','ur','he'], true);
    $os_label = function($key, $fallback = '') use ($os_lang) {
        if (function_exists('mimamenu_frontend_label')) {
            $value = mimamenu_frontend_label($key, $os_lang);
            if ($value !== $key && $value !== '') {
                return $value;
            }
        }
        return $fallback !== '' ? $fallback : $key;
    };

    // Map status to step
    $step = 'waiting';
    if (in_array($status, ['accepted','preparing','in_kitchen'], true)) $step = 'preparing';
    if (in_array($status, ['ready','ready_for_pickup','ready_for_delivery'], true)) $step = 'ready';
    if (in_array($status, ['out_for_delivery','delivery_in_progress','on_the_way'], true)) $step = 'out';
    if (in_array($status, ['completed','delivered','done'], true)) $step = 'delivered';

    // Human status text
    $human = $os_label('waitingForConfirmation', 'Waiting for confirmation');
    if (in_array($status, ['accepted','preparing','in_kitchen'], true)) $human = $os_label('preparing', 'Preparing');
    if (in_array($status, ['ready','ready_for_pickup','ready_for_delivery'], true)) $human = $os_label('ready', 'Ready');
    if (in_array($status, ['out_for_delivery','delivery_in_progress','on_the_way'], true)) $human = $os_label('outForDelivery', 'Out for delivery');
    if (in_array($status, ['completed','delivered','done'], true)) $human = $os_label('delivered', 'Delivered');
    if (in_array($status, ['cancelled','canceled'], true)) $human = $os_label('cancelled', 'Cancelled');
    if (in_array($status, ['rejected','failed'], true)) $human = $os_label('rejected', 'Rejected');

    // Short line below the stepper
    $msg_line = $os_label('statusWaitingMessage', 'We\'re confirming your order.');
    if ($step === 'preparing') $msg_line = $os_label('statusPreparingMessage', 'The kitchen is cooking your order.');
    if ($step === 'ready') $msg_line = ($order_type === 'pickup') ? $os_label('statusReadyPickupMessage', 'Ready for pickup.') : $os_label('statusReadyMessage', 'Your order is ready.');
    if ($step === 'out' && $order_type !== 'pickup') $msg_line = $os_label('statusOutMessage', 'Driver is on the way.');
    if ($step === 'delivered') $msg_line = $os_label('statusDeliveredMessage', 'Enjoy your meal!');
    if (in_array($status, ['cancelled','canceled'], true)) $msg_line = $os_label('orderCancelledMessage', 'This order was cancelled.');
    if (in_array($status, ['rejected','failed'], true)) $msg_line = $os_label('orderRejectedMessage', 'This order was rejected.');

    // Items
    $items_out = $this->get_order_status_items_payload($order_id);

    // Address
    $addr = null;
    if (!empty($order->address_json)) {
        $decoded = json_decode((string) $order->address_json, true);
        if (is_array($decoded)) $addr = $decoded;
    }

    // Helper to print address rows safely
    $addr_rows = [];
    if (is_array($addr)) {
        $addr_line = $addr['address'] ?? $addr['full_address'] ?? $addr['label'] ?? '';
        if ($addr_line) {
            $addr_rows[] = '<div class="em-os-addr-row"><span class="k">' . esc_html($os_label('address', 'Address')) . '</span><span class="v">' . esc_html($addr_line) . '</span></div>';
        }

        $addr_name = $addr['address_name'] ?? $addr['name'] ?? '';
        if ($addr_name) {
            $addr_rows[] = '<div class="em-os-addr-row"><span class="k">' . esc_html($os_label('addressName', 'Address name')) . '</span><span class="v">' . esc_html($addr_name) . '</span></div>';
        }

        $place_type = $addr['place_type'] ?? $addr['type'] ?? '';
        if ($place_type) {
            $addr_rows[] = '<div class="em-os-addr-row"><span class="k">' . esc_html($os_label('placeType', 'Place type')) . '</span><span class="v">' . esc_html($place_type) . '</span></div>';
        }

        $building = $addr['building_number'] ?? $addr['building'] ?? '';
        if ($building) {
            $addr_rows[] = '<div class="em-os-addr-row"><span class="k">' . esc_html($os_label('buildingNumber', 'Building')) . '</span><span class="v">' . esc_html($building) . '</span></div>';
        }

        $door = $addr['door'] ?? $addr['door_number'] ?? $addr['name_number_on_door'] ?? '';
        if ($door) {
            $addr_rows[] = '<div class="em-os-addr-row"><span class="k">' . esc_html($os_label('doorNumber', 'Door')) . '</span><span class="v">' . esc_html($door) . '</span></div>';
        }

        $note = $addr['instructions'] ?? $addr['note'] ?? '';
        if ($note) {
            $addr_rows[] = '<div class="em-os-addr-row"><span class="k">' . esc_html($os_label('driverInstructions', 'Instructions')) . '</span><span class="v">' . esc_html($note) . '</span></div>';
        }
    }

    // Items HTML
    $items_html = $this->build_order_status_items_html($items_out, $currency, $os_lang);

    // Snoonu-like stepper config
    $is_pickup = ($order_type === 'pickup');
    $steps = $is_pickup ? ['waiting','preparing','ready','delivered'] : ['waiting','preparing','ready','out','delivered'];
    $cur_idx = array_search($step, $steps, true);
    if ($cur_idx === false) $cur_idx = 0;
    $progress = (count($steps) > 1) ? (($cur_idx / (count($steps) - 1)) * 100) : 100;

    $labels = [
        'waiting'   => $os_label('waiting', 'Waiting'),
        'preparing' => $os_label('preparing', 'Preparing'),
        'ready'     => $os_label('ready', 'Ready'),
        'out'       => $os_label('onTheWay', 'On the way'),
        'delivered' => $is_pickup ? $os_label('completed', 'Completed') : $os_label('delivered', 'Delivered'),
    ];

    $icons = [
        'waiting' => '<svg viewBox="0 0 24 24" class="ezm-ico" aria-hidden="true"><path d="M6 2h12M6 22h12M8 2v6l4 4 4-4V2M8 22v-6l4-4 4 4v6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'preparing' => '<svg viewBox="0 0 24 24" class="ezm-ico" aria-hidden="true"><path d="M4 10a8 8 0 0 1 16 0v1H4v-1Z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M6 11v9h12v-9" fill="none" stroke="currentColor" stroke-width="2"/></svg>',
        'ready' => '<svg viewBox="0 0 24 24" class="ezm-ico" aria-hidden="true"><path d="M21 8l-9 5-9-5 9-5 9 5Z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 8v10l9 5 9-5V8" fill="none" stroke="currentColor" stroke-width="2"/></svg>',
        'out' => '<svg viewBox="0 0 24 24" class="ezm-ico" aria-hidden="true"><path d="M6 16h8l2-6h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="7" cy="18" r="2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17" cy="18" r="2" fill="none" stroke="currentColor" stroke-width="2"/></svg>',
        'delivered' => '<svg viewBox="0 0 24 24" class="ezm-ico" aria-hidden="true"><path d="M6 3v18" fill="none" stroke="currentColor" stroke-width="2"/><path d="M6 4h12l-2 4 2 4H6" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>',
    ];

    ob_start();
    ?>
    <div class="em-os-wrap<?php echo $os_is_rtl ? ' is-rtl' : ''; ?>" dir="<?php echo esc_attr($os_is_rtl ? 'rtl' : 'ltr'); ?>" data-order-id="<?php echo esc_attr($order_id); ?>" data-order-key="<?php echo esc_attr($order_key); ?>">
        <div class="em-os-card em-os-header">
            <div class="em-os-title" id="emOsTitle"><?php echo esc_html($os_label('order', 'Order') . ' #' . $order_id); ?></div>
            <div class="em-os-sub" id="emOsMeta"><?php echo esc_html((($order_type === 'pickup') ? $os_label('pickup', 'Pickup') : $os_label('delivery', 'Delivery')) . ' • ' . $currency . ' ' . number_format($total, 2) . ' • ' . $created_at); ?></div>
        </div>

        <div class="em-os-card">
            <div class="ezm-stepper" id="emOsStepper" data-mode="<?php echo esc_attr($is_pickup ? 'pickup' : 'delivery'); ?>" data-step="<?php echo esc_attr($step); ?>" style="--ezm-progress: <?php echo esc_attr(number_format($progress, 0)); ?>%;">
                <div class="ezm-stepper-track"></div>
                <div class="ezm-stepper-steps" style="<?php echo esc_attr($is_pickup ? 'grid-template-columns: repeat(4, 1fr);' : 'grid-template-columns: repeat(5, 1fr);'); ?>">
                    <?php foreach ($steps as $i => $s):
                        $cls = '';
                        if ($i < $cur_idx) $cls = 'is-done';
                        if ($i === $cur_idx) $cls = 'is-current';
                        $lbl = isset($labels[$s]) ? $labels[$s] : ucfirst($s);
                        $ico = isset($icons[$s]) ? $icons[$s] : '';
                    ?>
                        <div class="ezm-step <?php echo esc_attr($cls); ?>" data-key="<?php echo esc_attr($s); ?>">
                            <div class="ezm-dot"><?php echo wp_kses($ico, ['svg' => ['viewBox' => true, 'viewbox' => true, 'class' => true, 'aria-hidden' => true], 'path' => ['d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true], 'circle' => ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true]]); ?></div>
                            <div class="ezm-label"><?php echo esc_html($lbl); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="em-os-statusline" id="emOsStatusLine"><?php echo esc_html($human); ?></div>
            <div class="em-os-stepline" id="emOsStepMessage"><?php echo esc_html($msg_line); ?></div>
        </div>

        <div class="em-os-grid">
            <div class="em-os-card">
                <div class="em-os-card-title" id="emOsAddressTitle"><?php echo esc_html(($order_type === 'pickup') ? $os_label('pickupDetails', 'Pickup Details') : $os_label('deliveryAddress', 'Delivery Address')); ?></div>
                <div id="emOsAddress">
                    <?php echo $addr_rows ? wp_kses_post(implode('', $addr_rows)) : esc_html('—'); ?>
                </div>
            </div>
            <div class="em-os-card">
                <div class="em-os-card-title" id="emOsSummaryTitle"><?php echo esc_html($os_label('orderSummary', 'Order Summary')); ?></div>
                <div id="emOsItems"><?php echo wp_kses_post($items_html); ?></div>
                <div id="emOsTotals" class="em-os-totals">
                    <div class="em-os-total-row"><span><?php echo esc_html($os_label('subtotal', 'Subtotal')); ?>:</span><strong><?php echo esc_html($currency . ' ' . number_format((float) ($order->subtotal ?? 0), 2)); ?></strong></div>
                    <div class="em-os-total-row"><span><?php echo esc_html(rtrim($os_label('deliveryFee', 'Delivery fee:'), ':')); ?>:</span><strong><?php echo esc_html($currency . ' ' . number_format((float) ($order->delivery_fee ?? 0), 2)); ?></strong></div>
                    <div class="em-os-total-row em-os-total-row--grand"><span><?php echo esc_html($os_label('total', 'Total')); ?></span><strong><?php echo esc_html($currency . ' ' . number_format((float) $total, 2)); ?></strong></div>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}



	public function ajax_get_saved_addresses() {
    check_ajax_referer('mimamenu_public', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_success(['items' => []]);
    }
    $items = get_user_meta(get_current_user_id(), 'mimamenu_saved_addresses', true);
    if (!is_array($items)) $items = [];
    wp_send_json_success(['items' => array_values($items)]);
}

public function ajax_save_address() {
    check_ajax_referer('mimamenu_public', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required']);
    }
    $user_id = get_current_user_id();

    $payload = isset($_POST['address']) && is_array($_POST['address']) ? map_deep(wp_unslash($_POST['address']), 'sanitize_text_field') : [];
    // Sanitize
    $id = !empty($payload['id']) ? sanitize_text_field(wp_unslash($payload['id'])) : '';
    if ($id === '') {
        $id = 'addr_' . wp_generate_password(10, false, false);
    }

    $item = [
        'id' => $id,
        'label' => isset($payload['label']) ? sanitize_text_field(wp_unslash($payload['label'])) : '',
        'type' => isset($payload['type']) ? sanitize_text_field(wp_unslash($payload['type'])) : '',
        'address' => isset($payload['address']) ? sanitize_text_field(wp_unslash($payload['address'])) : '',
        'lat' => isset($payload['lat']) ? floatval($payload['lat']) : 0,
        'lng' => isset($payload['lng']) ? floatval($payload['lng']) : 0,
        'building' => isset($payload['building']) ? sanitize_text_field(wp_unslash($payload['building'])) : '',
        'door' => isset($payload['door']) ? sanitize_text_field(wp_unslash($payload['door'])) : '',
        'instructions' => isset($payload['instructions']) ? sanitize_textarea_field(wp_unslash($payload['instructions'])) : '',
        'updated_at' => time(),
    ];

    $items = get_user_meta($user_id, 'mimamenu_saved_addresses', true);
    if (!is_array($items)) $items = [];
    $items[$id] = $item;
    update_user_meta($user_id, 'mimamenu_saved_addresses', $items);

    wp_send_json_success(['item' => $item, 'items' => array_values($items)]);
}

public function ajax_delete_address() {
    check_ajax_referer('mimamenu_public', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required']);
    }
    $user_id = get_current_user_id();
    $id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
    if ($id === '') {
        wp_send_json_error(['message' => 'Missing id']);
    }
    $items = get_user_meta($user_id, 'mimamenu_saved_addresses', true);
    if (!is_array($items)) $items = [];
    if (isset($items[$id])) {
        unset($items[$id]);
        update_user_meta($user_id, 'mimamenu_saved_addresses', $items);
    }
    wp_send_json_success(['items' => array_values($items)]);
}

    function shortcode_checkout() {
        if (function_exists('mimamenu_is_pro_enabled') && !mimamenu_is_pro_enabled()) {
            return $this->pro_shortcode_notice(__('Checkout', 'mima-menu-builder'));
        }
        // Rendered by JS (public/orders.js). It reads checkout fields from Mima Menu Builder Ordering settings.
        self::enqueue_front_assets();
        return '<div id="ezm-checkout-page" class="ezm-checkout-page"><div class="ezm-checkout-loading">Loading checkout...</div></div>';
    }
}
