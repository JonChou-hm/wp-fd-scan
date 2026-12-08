<?php

if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Checkout_Proxy
{
    const NAMESPACE = 'baha-ecom/v1';

    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes()
    {
        $routes = [
            '/shipping/rates' => ['GET', 'shipping/rates'],
            '/geo/wilayas' => ['GET', 'geo/wilayas'],
            '/geo/communes' => ['GET', 'geo/communes'],
            '/cart/calculate' => ['POST', 'cart/calculate'],
            '/checkout/cart/config' => ['GET', 'checkout/cart/config'],
            '/checkout/cart/calculate' => ['POST', 'checkout/cart/calculate'],
            '/checkout/cart/update' => ['POST', 'checkout/cart/update'],
            '/orders/create' => ['POST', 'orders/create'],
            '/checkout/cart/order' => ['POST', 'checkout/cart/order'],
            '/checkout/uploads' => ['POST', 'checkout/uploads'],
        ];

        foreach ($routes as $route => $definition) {
            register_rest_route(self::NAMESPACE, $route, [
                'methods' => $definition[0],
                'callback' => function ($request) use ($definition) {
                    return $this->proxy($request, $definition[1]);
                },
                // These endpoints power the public storefront checkout. A
                // WordPress REST nonce is tied to an authenticated WP user and
                // therefore cannot authorize anonymous shoppers. Request
                // validation, server-authoritative catalog/cart data,
                // idempotency and fraud controls are enforced in proxy() and
                // the COD Scale checkout API instead.
                'permission_callback' => '__return_true',
            ]);
        }
    }

    private function proxy($request, $laravel_path)
    {
        $payload = $request->get_json_params();
        if (! is_array($payload) || $payload === []) {
            $payload = $request->get_params();
        }

        $payload = is_array($payload) ? $payload : [];
        unset($payload['_wpnonce']);

        if ($laravel_path === 'checkout/cart/update') {
            $this->update_woocommerce_cart($payload['items'] ?? []);
            $payload = $this->with_cart_items($payload, true);
        } elseif ($this->uses_woocommerce_cart($laravel_path)) {
            // WooCommerce owns the cart. Never trust browser-supplied product
            // IDs, variants, quantities, or prices for calculation/order calls.
            $payload = $this->with_cart_items($payload, true);
        }

        if (in_array($laravel_path, ['orders/create', 'checkout/cart/order'], true)) {
            $payload = $this->normalize_order_payload($payload);

            $client_ip = isset($_SERVER['REMOTE_ADDR'])
                ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
                : '';
            if (filter_var($client_ip, FILTER_VALIDATE_IP)) {
                $payload['client_network'] = [
                    'ip' => $client_ip,
                    'user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
                        ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
                        : '',
                ];
            }
        }

        $result = Baha_Ecom_Api::proxy_checkout_request(
            $request->get_method(),
            $laravel_path,
            $payload,
            $request->get_file_params()
        );

        if (! empty($result['body']['success']) && in_array($laravel_path, ['orders/create', 'checkout/cart/order'], true)) {
            $order_id = absint($result['body']['data']['order_id'] ?? $result['body']['order_id'] ?? 0);
            $is_cart_order = $laravel_path === 'checkout/cart/order';
            $mirror_result = null;

            if ($this->order_mirroring_enabled($payload, $result['body'])) {
                $mirror_result = Baha_Ecom_Woo_Order_Mirror::mirror(
                    $payload,
                    is_array($result['body'] ?? null)
                        ? $result['body']
                        : ['data' => ['order_id' => $order_id]],
                    (string) ($payload['idempotency_key'] ?? '')
                );
                $result['body']['data'] = is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
                $woocommerce_order_id = absint($mirror_result['woocommerce_order_id'] ?? 0);
                if ($woocommerce_order_id > 0) {
                    $mirror_result['external_reference_link'] = Baha_Ecom_Woo_Order_Mirror::link_external_reference(
                        $order_id,
                        $woocommerce_order_id
                    );
                }
                $result['body']['data']['woocommerce_mirror'] = $mirror_result;
            }

            if ($is_cart_order) {
                $mirror_succeeded = $this->order_mirror_succeeded($mirror_result);

                $result['body']['data'] = is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
                $result['body']['data']['cart_cleared'] = false;

                if (! $mirror_succeeded) {
                    $result['body']['success'] = false;
                    $result['body']['error_code'] = $mirror_result === null
                        ? 'woocommerce_mirroring_required'
                        : 'woocommerce_mirror_failed';
                    $result['body']['message'] = __('COD Scale saved the order, but WooCommerce could not confirm its local copy. Please retry; your cart has been preserved.', 'cod-scale-bridge');
                    $result['body']['data']['cod_scale_order_created'] = $order_id > 0;
                    $result['status'] = 503;
                } elseif ($this->empty_woocommerce_cart()) {
                    $result['body']['data']['cart_cleared'] = true;
                }
            } elseif ($mirror_result !== null && ! $this->order_mirror_succeeded($mirror_result)) {
                $result['body']['success'] = false;
                $result['body']['error_code'] = 'woocommerce_mirror_failed';
                $result['body']['message'] = __('COD Scale saved the order, but WooCommerce could not confirm its local copy. Please retry with the same form.', 'cod-scale-bridge');
                $result['body']['data']['cod_scale_order_created'] = $order_id > 0;
                $result['status'] = 503;
            }

            $result['body']['order_id'] = $order_id;
            if (! empty($result['body']['success'])) {
                $result['body']['data'] = is_array($result['body']['data'] ?? null) ? $result['body']['data'] : [];
                $native_id = $this->order_mirror_succeeded($mirror_result) ? absint($mirror_result['woocommerce_order_id']) : 0;
                $design = $result['body']['data']['confirmation_design'] ?? null;
                if (is_array($design)) {
                    Baha_Ecom_Checkout::remember_confirmation_design($order_id, $design);
                }
                if ($native_id > 0 && is_array($design) && ($design['schema'] ?? null) === 1 && function_exists('wc_get_order')) {
                    $native_order = wc_get_order($native_id);
                    if ($native_order instanceof WC_Order && absint($native_order->get_meta('_baha_laravel_order_id')) === $order_id
                        && ! $native_order->get_meta('_baha_confirmation_design')) {
                        // Trusted server response only; never accept a design from the shopper payload.
                        $native_order->update_meta_data('_baha_confirmation_design', $design);
                        $native_order->save();
                    }
                }
                $thank_you_url = Baha_Ecom_Checkout::thank_you_page_url($order_id, $native_id);
                if ($thank_you_url !== '') {
                    $result['body']['data']['thank_you_url'] = $thank_you_url;
                }
            }
        }

        return new WP_REST_Response($result['body'], (int) $result['status']);
    }

    /**
     * Native cart checkout is WooCommerce-authoritative. The direct product
     * checkout uses /cart/calculate and must retain its explicitly selected
     * COD Scale product, variant, and quantity even when the shopper already
     * has unrelated products in the WooCommerce session cart.
     */
    private function uses_woocommerce_cart($laravel_path)
    {
        return strpos((string) $laravel_path, 'checkout/cart/') === 0;
    }

    private function normalize_order_payload($payload)
    {
        $payload = is_array($payload) ? $payload : [];
        $payload = $this->decode_context_fields($payload);

        $aliases = [
            'customer_name' => ['full_name', 'billing_first_name', 'name'],
            'customer_phone' => ['phone', 'billing_phone'],
            'customer_email' => ['email', 'billing_email'],
            'country_code' => ['country', 'billing_country'],
            'wilaya' => ['region', 'state', 'billing_state'],
            'commune' => ['city', 'billing_city'],
            'postal_code' => ['postcode', 'zip', 'billing_postcode'],
            'address' => ['billing_address_1', 'address_1'],
            'notes' => ['order_comments', 'customer_note'],
            'shipping_method' => ['shipping_type', 'delivery_method'],
        ];

        foreach ($aliases as $target => $sources) {
            if (isset($payload[$target]) && trim((string) $payload[$target]) !== '') {
                continue;
            }

            foreach ($sources as $source) {
                if (isset($payload[$source]) && trim((string) $payload[$source]) !== '') {
                    $payload[$target] = $payload[$source];
                    break;
                }
            }
        }

        if (empty($payload['source'])) {
            $payload['source'] = 'wordpress';
        }

        if (empty($payload['items']) || ! is_array($payload['items'])) {
            $item = $this->inline_product_item_from_payload($payload);

            if ($item !== []) {
                $payload['items'] = [$item];
            }
        }

        if (! empty($payload['items']) && is_array($payload['items'])) {
            $payload['items'] = array_values(array_filter(array_map([$this, 'normalize_order_item_payload'], $payload['items'])));
        }

        if (empty($payload['idempotency_key']) && ! empty($payload['baha_form_token'])) {
            $site_identity = function_exists('home_url') ? home_url('/') : 'wordpress';
            $payload['idempotency_key'] = 'wordpress-runtime-'.hash(
                'sha256',
                $site_identity.'|'.sanitize_text_field((string) $payload['baha_form_token'])
            );
        }

        return $payload;
    }

    private function decode_context_fields(array $payload): array
    {
        foreach (['pixel_context', 'attribution_context', 'client_signals'] as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key])) {
                continue;
            }

            $raw = sanitize_textarea_field(wp_unslash($payload[$key]));
            if ($raw === '' || strlen($raw) > 32768) {
                unset($payload[$key]);

                continue;
            }

            $decoded = json_decode($raw, true, 8);

            if (is_array($decoded)) {
                $payload[$key] = $this->sanitize_context_value($decoded, 0);
            } else {
                unset($payload[$key]);
            }
        }

        return $payload;
    }

    /**
     * Recursively sanitize the bounded tracking context accepted by the public
     * checkout proxy without permitting arbitrary markup or deep payloads.
     *
     * @param  mixed  $value
     * @param  int  $depth
     * @return mixed
     */
    private function sanitize_context_value($value, $depth)
    {
        if ($depth > 6) {
            return null;
        }

        if (is_array($value)) {
            $sanitized = [];
            foreach (array_slice($value, 0, 100, true) as $key => $item) {
                $safe_key = is_int($key) ? $key : sanitize_key((string) $key);
                if ($safe_key === '') {
                    continue;
                }
                $sanitized[$safe_key] = $this->sanitize_context_value($item, $depth + 1);
            }

            return $sanitized;
        }

        if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
            return $value;
        }

        return substr(sanitize_text_field((string) $value), 0, 2048);
    }

    private function inline_product_item_from_payload(array $payload)
    {
        $product_id = absint($payload['baha_product_id'] ?? $payload['product_id'] ?? 0);
        $variant_id = absint($payload['baha_product_variant_id'] ?? $payload['variant_id'] ?? 0);

        if ($product_id <= 0) {
            return [];
        }

        return $this->normalize_order_item_payload([
            'product_id' => $product_id,
            'baha_product_id' => $product_id,
            'baha_product_variant_id' => $variant_id,
            'product_name' => $payload['product_name'] ?? $payload['name'] ?? '',
            'quantity' => $payload['quantity'] ?? 1,
            'unit_price' => $payload['unit_price'] ?? null,
            'variation_label' => $this->variation_label_from_payload($payload),
        ]);
    }

    private function normalize_order_item_payload($item)
    {
        if (! is_array($item)) {
            return [];
        }

        $product_id = absint($item['baha_product_id'] ?? $item['product_id'] ?? 0);
        $variant_id = absint($item['baha_product_variant_id'] ?? $item['variant_id'] ?? 0);
        $quantity = max(1, absint($item['quantity'] ?? $item['qty'] ?? 1));
        $normalized = [
            'product_id' => $product_id,
            'baha_product_id' => $product_id,
            'baha_product_variant_id' => $variant_id,
            'external_product_id' => absint($item['external_product_id'] ?? 0),
            'external_variant_id' => absint($item['external_variant_id'] ?? 0),
            'product_name' => sanitize_text_field((string) ($item['product_name'] ?? $item['name'] ?? '')),
            'quantity' => $quantity,
            'variation_label' => sanitize_text_field((string) ($item['variation_label'] ?? $item['variation'] ?? '')),
        ];

        if (isset($item['unit_price']) && $item['unit_price'] !== '' && $item['unit_price'] !== null) {
            $normalized['unit_price'] = (float) $item['unit_price'];
        }

        if (isset($item['total_price']) && $item['total_price'] !== '' && $item['total_price'] !== null) {
            $normalized['total_price'] = (float) $item['total_price'];
        }

        return array_filter($normalized, static function ($value) {
            return $value !== '' && $value !== null && $value !== 0;
        });
    }

    private function variation_label_from_payload(array $payload)
    {
        $parts = [];

        foreach (['selected_color', 'baha_selected_color', 'selected_size', 'baha_selected_size'] as $key) {
            if (! empty($payload[$key])) {
                $parts[] = sanitize_text_field((string) $payload[$key]);
            }
        }

        return implode(' / ', array_values(array_unique($parts)));
    }

    private function order_mirroring_enabled(array $payload, array $accepted_result = [])
    {
        if (! class_exists('Baha_Ecom_Woo_Order_Mirror') || ! class_exists('Baha_Ecom_Api')) {
            return false;
        }

        // This is the server response, never the shopper payload. Explicit
        // disabled/invalid policy wins over any older cached enabled schema.
        if (array_key_exists('order_mirroring', $accepted_result['data'] ?? [])) {
            $mirroring = $accepted_result['data']['order_mirroring'];

            return is_array($mirroring)
                && ($mirroring['enabled'] ?? false) === true
                && ($mirroring['target'] ?? '') === 'woocommerce'
                && ($mirroring['direction'] ?? '') === 'laravel_to_woocommerce';
        }

        $first_item = is_array($payload['items'][0] ?? null) ? $payload['items'][0] : [];
        $baha_product_id = absint($first_item['baha_product_id'] ?? $first_item['product_id'] ?? 0);

        if ($baha_product_id <= 0) {
            return false;
        }

        try {
            $schema = Baha_Ecom_Api::get_checkout_schema([
                'placement_mode' => 'inline_checkout',
                'baha_product_id' => $baha_product_id,
            ]);
            $mirroring = is_array($schema)
                ? ($schema['data']['checkout']['order_mirroring'] ?? [])
                : [];

            return ! empty($mirroring['enabled'])
                && ($mirroring['target'] ?? '') === 'woocommerce'
                && ($mirroring['direction'] ?? '') === 'laravel_to_woocommerce';
        } catch (Throwable $exception) {
            return false;
        }
    }

    private function with_cart_items($payload, $replace = false)
    {
        $this->ensure_woocommerce_cart_loaded();

        if (! function_exists('WC') || ! WC() || ! WC()->cart) {
            return $payload;
        }

        $items = [];
        foreach (WC()->cart->get_cart() as $key => $line) {
            $external_product_id = absint($line['product_id'] ?? 0);
            $external_variant_id = absint($line['variation_id'] ?? 0);
            $schema = Baha_Ecom_Api::get_checkout_schema(array_filter([
                'placement_mode' => 'inline_checkout',
                'external_product_id' => $external_product_id,
                'external_variant_id' => $external_variant_id,
            ]));
            $product = is_array($schema) ? ($schema['data']['checkout']['product'] ?? []) : [];
            $wc_product = isset($line['data']) && is_object($line['data']) ? $line['data'] : null;

            $items[] = [
                'key' => (string) $key,
                'product_id' => absint($product['id'] ?? 0),
                'baha_product_id' => absint($product['id'] ?? 0),
                'baha_product_variant_id' => absint($product['selection']['selected_variant_id'] ?? $product['selected_variant']['id'] ?? 0),
                'external_product_id' => $external_product_id,
                'external_variant_id' => $external_variant_id,
                'name' => sanitize_text_field($wc_product && method_exists($wc_product, 'get_name') ? $wc_product->get_name() : ($product['name'] ?? 'Product')),
                'quantity' => max(1, absint($line['quantity'] ?? 1)),
                'unit_price' => (float) ($product['price'] ?? ($wc_product && method_exists($wc_product, 'get_price') ? $wc_product->get_price() : 0)),
            ];
        }

        if ($replace || empty($payload['items'])) {
            $payload['items'] = $items;
        }

        return $payload;
    }

    /**
     * WooCommerce does not initialize its customer session/cart for every
     * custom REST request. The native checkout page can therefore see a full
     * cart while the immediately following COD Scale cart endpoint sees an
     * empty one. Load WooCommerce's canonical cart before projecting it into
     * the provider-neutral checkout payload.
     */
    private function ensure_woocommerce_cart_loaded()
    {
        if (! function_exists('WC') || ! WC()) {
            return;
        }

        if (! empty(WC()->session) && ! empty(WC()->cart)) {
            return;
        }

        if (function_exists('wc_load_cart')) {
            try {
                wc_load_cart();
            } catch (Throwable $exception) {
                do_action('baha_ecom_bridge_cart_load_failed', $exception);
            }
        }
    }

    private function update_woocommerce_cart($items)
    {
        $this->ensure_woocommerce_cart_loaded();

        if (! is_array($items) || ! function_exists('WC') || ! WC() || ! WC()->cart) {
            return;
        }

        foreach ($items as $item) {
            $key = sanitize_text_field((string) ($item['key'] ?? ''));
            $quantity = max(0, absint($item['quantity'] ?? 0));
            if ($key !== '') {
                WC()->cart->set_quantity($key, $quantity, false);
            }
        }

        WC()->cart->calculate_totals();
    }

    private function empty_woocommerce_cart()
    {
        $this->ensure_woocommerce_cart_loaded();

        if (! function_exists('WC') || ! WC() || ! WC()->cart || ! method_exists(WC()->cart, 'empty_cart')) {
            return false;
        }

        WC()->cart->empty_cart();

        return true;
    }

    private function order_mirror_succeeded($mirror_result)
    {
        if (! is_array($mirror_result)) {
            return false;
        }

        return in_array((string) ($mirror_result['status'] ?? ''), ['mirrored', 'already_mirrored'], true)
            && absint($mirror_result['woocommerce_order_id'] ?? 0) > 0;
    }
}
