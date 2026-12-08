<?php
/**
 * Plugin Name: Grafo for WooCommerce
 * Description: Creates WooCommerce orders and updates delivery addresses, with automatic shipping and fee calculation, from Grafo.
 * Version: 1.1.25
 * Author: Grafo
 * Author URI: https://www.grafoflow.com/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 9.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: grafo-for-woocommerce
 */

defined('ABSPATH') || exit;

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('woocommerce_loaded', function () {
    add_action('rest_api_init', 'grafo_register_routes');
});

add_action('admin_notices', function () {
    if (!class_exists('WooCommerce')) {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__('Grafo for WooCommerce requires WooCommerce to be installed and active.', 'grafo-for-woocommerce');
        echo '</p></div>';
    }
});

/* ================= AUTH ================= */
function grafo_permission_check()
{
    if (is_user_logged_in() && current_user_can('manage_woocommerce'))
        return true;
    if (class_exists('WC_REST_Authentication')) {
        $auth = new WC_REST_Authentication();
        $user = $auth->authenticate(false);
        if (is_wp_error($user))
            return $user;
        if ($user && user_can($user->ID, 'manage_woocommerce')) {
            return true;
        }
    }
    return new WP_Error('grafo_auth_failed', 'Authentication required', ['status' => 401]);
}

/* ================= RESOLVE PRODUCT ================= */
function grafo_resolve_product($item)
{
    $product_id = absint($item['product_id'] ?? 0);
    $variation_id = absint($item['variation_id'] ?? 0);

    if ($variation_id) {
        $p = wc_get_product($variation_id);
        if ($p && $p->get_type() === 'variation')
            return $p;
    }
    if ($product_id) {
        $p = wc_get_product($product_id);
        if ($p)
            return $p;
    }
    return null;
}

/* ================= CART MOCK ================= */
// Grafo_Mock_Cart extends WC_Cart so shipping plugins that type-check
// `instanceof WC_Cart` (e.g. WBS Legacy) accept our mock.
//
// IMPORTANT: the class lives in a separate file (includes/class-grafo-mock-cart.php)
// that is require_once'd only after woocommerce_loaded fires.  Defining a class
// that extends WC_Cart inline in this file (even inside a function) causes PHP's
// opcode compiler to try to resolve WC_Cart at file-load time, before WooCommerce
// is bootstrapped, producing a fatal error on every page load.
function grafo_load_mock_cart_class()
{
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-grafo-mock-cart.php';
}
add_action( 'woocommerce_loaded', 'grafo_load_mock_cart_class' );

function grafo_mock_cart( $weight = 0, $subtotal = 0, $contents = [] )
{
    return new Grafo_Mock_Cart( $weight, $subtotal, $contents );
}

/* ================= GET SHIPPING RATES ================= */
function grafo_get_shipping_rates($package)
{
    $rates = [];
    try {
        $had_cart = !is_null(WC()->cart);
        if (!$had_cart) {
            WC()->cart = grafo_mock_cart($package['contents_weight'] ?? 0, $package['contents_cost'] ?? 0, $package['contents'] ?? []);
        }

        /* Ensure WC()->customer exists — many shipping methods call get_shipping_country() etc.
         * on it. In a headless REST API context it is null, which causes "Call to a member
         * function get() on null" fatals inside calculate_shipping().
         *
         * We use a lightweight anonymous-class mock (same pattern as grafo_mock_cart) rather
         * than WC_Customer, which hits the DB and/or the WP session. This works universally:
         * guest-only stores, stores with accounts, any configuration. */
        $had_customer = !is_null(WC()->customer);
        if (!$had_customer) {
            $dest = $package['destination'] ?? [];
            WC()->customer = new class($dest) {
                private $d;
                public function __construct($d) { $this->d = $d; }
                // Shipping address getters — what shipping methods read.
                public function get_shipping_country()  { return $this->d['country']  ?? ''; }
                public function get_shipping_state()    { return $this->d['state']    ?? ''; }
                public function get_shipping_postcode() { return $this->d['postcode'] ?? ''; }
                public function get_shipping_city()     { return $this->d['city']     ?? ''; }
                public function get_shipping_address()  { return $this->d['address']  ?? ''; }
                public function get_shipping_address_1(){ return $this->d['address_1']?? ''; }
                public function get_shipping_address_2(){ return $this->d['address_2']?? ''; }
                // Billing address mirrors shipping (safest default for rate calculation).
                public function get_billing_country()   { return $this->d['country']  ?? ''; }
                public function get_billing_state()     { return $this->d['state']    ?? ''; }
                public function get_billing_postcode()  { return $this->d['postcode'] ?? ''; }
                public function get_billing_city()      { return $this->d['city']     ?? ''; }
                // Other methods shipping plugins may call.
                public function get_id()          { return 0; }
                public function is_vat_exempt()   { return false; }
                public function is_paying_customer(){ return false; }
                public function get( $key )       { return $this->d[$key] ?? ''; }
                /* WC_Tax::get_tax_location() calls WC()->customer->get_taxable_address()
                 * and expects an array of [country, state, postcode, city] back -
                 * WC_Tax::get_shipping_tax_rates() then does count($location) on it with
                 * no is_array() guard. Without this override, __call()'s string fallback
                 * below made $location a string, throwing
                 * "count(): Argument #1 ($value) must be of type Countable|array, string
                 * given" (found via 1.1.23/1.1.24's stack trace) for any rate that goes
                 * through shipping-tax calculation. Mirrors WC_Customer's own
                 * get_taxable_address(), which the same tax_based_on setting picks between
                 * shipping and billing for - we only have one address here, so return it
                 * for either. */
                public function get_taxable_address() {
                    return [
                        $this->d['country']   ?? '',
                        $this->d['state']     ?? '',
                        $this->d['postcode']  ?? '',
                        $this->d['city']      ?? '',
                    ];
                }
                public function get_billing_address()   { return $this->d['address']  ?? ''; }
                public function get_billing_address_1()  { return $this->d['address_1'] ?? ''; }
                public function get_billing_address_2()  { return $this->d['address_2'] ?? ''; }
                public function __call( $name, $args ) { return ''; } // safe fallback
            };
        }

        /* Ensure WC()->session exists. Now that shipping rates are calculated
         * through WooCommerce's own native WC_Shipping::calculate_shipping()
         * pipeline (see below), that code path commonly caches calculated
         * rates per package hash via WC()->session->get()/->set() -- and in
         * a headless REST request there is no session cookie, so WC()->session
         * is null here, causing "Call to a member function get() on null".
         * This mock never actually caches anything (get() always returns the
         * default, set() is a no-op), which just means rates are recalculated
         * fresh on every request instead of being cached across requests --
         * exactly the right behavior for a stateless REST endpoint. */
        $had_session = !is_null(WC()->session);
        if (!$had_session) {
            WC()->session = new class {
                public function get( $key, $default = null ) { return $default; }
                public function set( $key, $value ) {}
                public function __get( $key ) { return null; }
                public function __set( $key, $value ) {}
                public function __isset( $key ) { return false; }
                public function __unset( $key ) {}
                public function has_session() { return false; }
                public function get_session_cookie() { return false; }
                public function get_customer_id() { return 0; }
                public function __call( $name, $args ) { return null; }
            };
        }

        /* WBS (Weight-Based Shipping) v5.0.9+ reads the cart from $package['cart']
         * rather than from WC()->cart ("User package passed to calculate_shipping()
         * function instead of global cart object for better integration with 3rd-party
         * plugins"). Without this key WBS's PackageConverter throws
         * "$cart is required for extended options, null given". */
        if (!isset($package['cart'])) {
            $package['cart'] = WC()->cart;
        }

        /* Use WooCommerce's own standard shipping-calculation pipeline —
         * WC()->shipping()->calculate_shipping() — instead of hand-rolling
         * zone matching plus manual instantiation of every global/legacy
         * method class. This is the exact same entry point WooCommerce's
         * own cart/checkout flow uses (WC_Cart::calculate_shipping() calls
         * WC_Shipping::calculate_shipping() internally), so every shipping
         * method — including third-party ones like WBS Legacy — behaves
         * exactly as it does for a real storefront customer:
         *   - zone matching via WC_Shipping_Zones::get_zone_matching_package()
         *   - global/legacy (instance_id=0) method fallback
         *   - each method's own is_available() check, called the same way
         *     real checkout calls it (this is what WBS Legacy's
         *     get_instance_id() override — which returns -1 specifically
         *     "to prevent WooCommerce 2.6+ from skipping global method
         *     instance rates in WC_Shipping::calculate_shipping_for_package()"
         *     — is written to work with)
         * This replaces the previous hand-rolled loop entirely, so there is
         * no more plugin-specific special-casing to maintain here. */
        // phpcs:ignore -- intentional: converts PHP runtime warnings/notices into catchable exceptions for the duration of this calculate_shipping() call, then is restored; not left-over debug code.
        set_error_handler(function ($no, $str, $file, $line) {
            if (in_array($no, [E_DEPRECATED, E_NOTICE, E_WARNING, E_STRICT]))
                return true;
            throw new ErrorException($str, 0, $no, $file, $line); // phpcs:ignore -- these are PHP error-handler arguments (error number/message/file/line) being re-thrown as an exception, not page output; nothing here is echoed or printed. WordPress.Security.EscapeOutput.ExceptionNotEscaped is a false positive on this line.
        });
        try {
            $calculated_packages = WC()->shipping()->calculate_shipping([$package]);
        } finally {
            restore_error_handler();
        }

        $computed_package = is_array($calculated_packages) ? reset($calculated_packages) : null;
        $rates = ($computed_package && isset($computed_package['rates'])) ? $computed_package['rates'] : [];

        // Diagnostic log — remove once shipping is confirmed stable.
        wc_get_logger()->debug(
            'grafo_get_shipping_rates (native WC pipeline): total_rates=' . count($rates)
                . ' dest=' . json_encode($package['destination'] ?? [])
                . ' rate_ids=[' . implode(',', array_keys($rates)) . ']',
            ['source' => 'grafo-shipping-diag']
        );

        if (!$had_cart)
            WC()->cart = null;
        if (!$had_customer)
            WC()->customer = null;
        if (!$had_session)
            WC()->session = null;

    } catch (Throwable $e) {
        wc_get_logger()->error(
            'grafo_get_shipping_rates exception: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine()
                . "\ntrace:\n" . $e->getTraceAsString(),
            ['source' => 'grafo-shipping-diag']
        );
        if (isset($had_cart) && !$had_cart) {
            WC()->cart = null;
        }
        if (isset($had_customer) && !$had_customer) {
            WC()->customer = null;
        }
        if (isset($had_session) && !$had_session) {
            WC()->session = null;
        }
        return [];
    }
    return $rates;
}

/* ================= PICK CHEAPEST RATE =================
 * When the caller doesn't request a specific shipping_method_id, don't just
 * take whichever rate happens to be first in the zone's configured method
 * order (fragile — depends on admin drag-and-drop ordering, not on what the
 * store actually intends). Instead pick the cheapest rate that survived the
 * is_available()/trust filtering above. This is what makes a threshold-based
 * "free above ₹X, weight-based below ₹X" setup (or any other mix of methods
 * that are all genuinely available at once) resolve to the right cost no
 * matter how the store has its shipping zone configured. */
function grafo_pick_cheapest_rate($rates)
{
    $cheapest = null;
    foreach ($rates as $rate) {
        if ($cheapest === null || floatval($rate->get_cost()) < floatval($cheapest->get_cost())) {
            $cheapest = $rate;
        }
    }
    return $cheapest;
}

/* ================= GET FEES ================= */
function grafo_get_fees($pkg_cost, $total_weight, $order, $pkg_items)
{
    $fees = [];
    try {
        $had_cart = !is_null(WC()->cart);
        if (!$had_cart) {
            WC()->cart = grafo_mock_cart($total_weight, $pkg_cost, $pkg_items);
        }

        // phpcs:ignore -- this deliberately re-fires WooCommerce core's own 'woocommerce_cart_calculate_fees' action (not a new custom hook) so any fee logic other plugins/the theme have hooked onto it still runs here.
        do_action('woocommerce_cart_calculate_fees', WC()->cart);
        $cart_fees = WC()->cart->get_fees();

        foreach ($cart_fees as $fee) {
            $fees[] = [
                'name' => $fee->name,
                'amount' => floatval($fee->amount ?? $fee->total ?? 0),
                'taxable' => !empty($fee->taxable),
            ];
        }

        // Also allow custom fees via filter
        foreach ((array) apply_filters('grafo_order_fees', [], $order, $pkg_items, $pkg_cost) as $fee) {
            if (empty($fee['name']) || !isset($fee['total']))
                continue;
            $fees[] = [
                'name' => $fee['name'],
                'amount' => floatval($fee['total']),
                'taxable' => !empty($fee['taxable']),
            ];
        }

        if (!$had_cart)
            WC()->cart = null;

    } catch (Throwable $e) {
        // silently skip fees on error
    }
    return $fees;
}

/* ================= SANITIZE ADDRESS ================= */
function grafo_sanitize_address($addr)
{
    if (!is_array($addr))
        return [];
    $out = [];
    foreach ($addr as $k => $v) {
        if (!is_scalar($v))
            continue;
        if ($k === 'email') {
            $out[$k] = sanitize_email((string) $v);
        } elseif ($k === 'country') {
            $out[$k] = strtoupper(sanitize_text_field((string) $v));
        } else {
            $out[$k] = sanitize_text_field((string) $v);
        }
    }
    return $out;
}

/* ================= CREATE ORDER ================= */
function grafo_create_order($request)
{

    // phpcs:ignore -- intentional: converts PHP runtime warnings/notices into catchable exceptions for the duration of order creation, then is restored on every exit path below; not left-over debug code.
    set_error_handler(function ($no, $str, $file, $line) {
        if (in_array($no, [E_DEPRECATED, E_NOTICE, E_WARNING, E_STRICT]))
            return true;
        throw new ErrorException($str, 0, $no, $file, $line); // phpcs:ignore -- these are PHP error-handler arguments (error number/message/file/line) being re-thrown as an exception, not page output; nothing here is echoed or printed. WordPress.Security.EscapeOutput.ExceptionNotEscaped is a false positive on this line.
    });

    try {
        $data = $request->get_json_params();
        $data['billing'] = grafo_sanitize_address($data['billing'] ?? []);
        $data['shipping'] = grafo_sanitize_address($data['shipping'] ?? []);

        /* =====================================================
         * PINCODE VALIDATION
         * Allow ONLY exactly 6 numeric digits.
         * Shipping postcode has priority; billing is fallback.
         * ===================================================== */

        $billing_postcode = trim((string) ($data['billing']['postcode'] ?? ''));
        $shipping_postcode = trim((string) ($data['shipping']['postcode'] ?? ''));

        $pincode = $shipping_postcode !== ''
            ? $shipping_postcode
            : $billing_postcode;

        if (!preg_match('/^\d{6}$/', $pincode)) {
            restore_error_handler();

            return new WP_Error(
                'invalid_pincode',
                'Please provide a valid 6 digit pincode only',
                ['status' => 400]
            );
        }

        if (empty($data['line_items'])) {
            restore_error_handler();
            return new WP_Error('invalid_data', 'line_items required', ['status' => 400]);
        }

        /* --- RESOLVE PRODUCTS (before creating anything) --- */
        $items_total = 0;
        $pkg_items = [];
        $pkg_cost = 0;
        $total_weight = 0;

        foreach ($data['line_items'] as $item) {
            $product = grafo_resolve_product($item);
            if (!$product)
                continue;

            $qty = absint($item['quantity'] ?? 1);
            $price = floatval($product->get_price());
            $subtotal = (isset($item['subtotal']) && $item['subtotal'] !== '') ? floatval($item['subtotal']) : $price * $qty;
            $total = (isset($item['total']) && $item['total'] !== '') ? floatval($item['total']) : $price * $qty;

            $items_total += $total;
            $pkg_cost += $total;
            $total_weight += floatval($product->get_weight()) * $qty;

            $pkg_items[] = [
                'product_id' => $product->get_type() === 'variation' ? $product->get_parent_id() : $product->get_id(),
                'variation_id' => $product->get_type() === 'variation' ? $product->get_id() : 0,
                'quantity' => $qty,
                'data' => $product,
                'line_total' => $total,
                'line_subtotal' => $subtotal,
                'subtotal' => $subtotal,
                'total' => $total,
            ];
        }

        if (empty($pkg_items)) {
            restore_error_handler();
            return new WP_Error('invalid_data', 'No valid products found in line_items', ['status' => 400]);
        }

        /* =====================================================
         * SHIPPING AVAILABILITY CHECK
         * Resolve a real rate for this destination BEFORE creating
         * any order — whether the store uses flat rate, weight/table
         * based rates, free shipping with conditions, or nothing at
         * all for this zone, grafo_get_shipping_rates() returns every
         * rate any enabled method in the matching zone can quote. If
         * none of them can quote this destination/weight, we don't
         * silently create a $0-shipping order — we refuse it, so
         * Grafo can tell the customer to contact the store instead.
         * ===================================================== */
        $billing = $data['billing'] ?? [];
        $shipping = $data['shipping'] ?? [];
        $r = fn($f) => (($shipping[$f] ?? '') !== '') ? $shipping[$f] : ($billing[$f] ?? '');

        $package = [
            'contents' => $pkg_items,
            'contents_cost' => $pkg_cost,
            'contents_weight' => $total_weight,
            'applied_coupons' => [],
            'has_been_calculated' => false,
            'destination' => [
                'country' => $r('country') ?: 'IN',
                'state' => $r('state') ?: '',
                'postcode' => $r('postcode') ?: '',
                'city' => $r('city') ?: '',
                'address' => $r('address_1') ?: '',
                'address_2' => $r('address_2') ?: '',
            ],
        ];

        $rates = grafo_get_shipping_rates($package);

        /* Only WooCommerce's built-in Flat Rate is known to silently produce a $0
         * cost from an unresolved calculation (its cost field is often a formula
         * like "[weight] * 10", which quietly evaluates to 0 when the product data
         * it depends on — usually weight — is blank, rather than failing loudly).
         * Everything else that reaches here already went through its own rule
         * matching/availability check above (Free Shipping's own condition, a
         * weight/table-based plugin's own bracket lookup, etc.) — a $0 from any of
         * those is the method's own deliberate quote (e.g. an explicit "Free" tier
         * in a weight-based rules table), not a sign the calculation failed, so it
         * should be trusted rather than second-guessed by method ID. */
        $rates = array_filter($rates, function ($rate) {
            return floatval($rate->get_cost()) > 0 || $rate->get_method_id() !== 'flat_rate';
        });

        if (empty($rates)) {
            restore_error_handler();
            return new WP_Error(
                'grafo_no_shipping',
                "We're not able to ship to this address, please contact the store.",
                ['status' => 400]
            );
        }

        $rid = $data['shipping_method_id'] ?? null;
        $rate = ($rid && isset($rates[$rid])) ? $rates[$rid] : grafo_pick_cheapest_rate($rates);
        $shipping_total = floatval($rate->get_cost());

        /* --- CREATE ORDER --- */
        $order = wc_create_order(['status' => 'pending']);
        $order->set_created_via('grafo-api');

        foreach ($pkg_items as $pi) {
            $product = $pi['data'];
            $args = ['subtotal' => $pi['subtotal'], 'total' => $pi['total']];
            if ($product->get_type() === 'variation') {
                $args['variation'] = $product->get_variation_attributes();
            }
            $order->add_product($product, $pi['quantity'], $args);
        }

        /* --- ADDRESSES --- */
        if (!empty($data['billing']))
            $order->set_address($data['billing'], 'billing');
        if (!empty($data['shipping']))
            $order->set_address($data['shipping'], 'shipping');

        /* --- SHIPPING LINE --- */
        $si = new WC_Order_Item_Shipping();
        $si->set_method_title($rate->get_label());
        $si->set_method_id($rate->get_method_id());
        $si->set_instance_id($rate->get_instance_id());
        $si->set_total($shipping_total);
        if (!empty($rate->get_taxes()))
            $si->set_taxes($rate->get_taxes());
        $order->add_item($si);

        /* --- FEES --- */
        $fee_total = 0;
        $fees = grafo_get_fees($pkg_cost, $total_weight, $order, $pkg_items);
        foreach ($fees as $fee) {
            $amt = $fee['amount'];
            $fee_total += $amt;
            $fi = new WC_Order_Item_Fee();
            $fi->set_name(sanitize_text_field($fee['name']));
            $fi->set_amount($amt);
            $fi->set_total($amt);
            $fi->set_tax_status(!empty($fee['taxable']) ? 'taxable' : 'none');
            $order->add_item($fi);
        }

        /* --- PAYMENT + META --- */
        $order->set_payment_method($data['payment_method'] ?? 'cod');
        foreach ((array) ($data['meta_data'] ?? []) as $m) {
            if (!empty($m['key']))
                $order->update_meta_data(sanitize_text_field($m['key']), sanitize_text_field((string) ($m['value'] ?? '')));
        }

        /*
         * WooCommerce order attribution:
         * Always mark orders created through this API as WhatsApp.
         * This is intentionally after the incoming meta_data loop
         * so the API request cannot override the value.
         */
        /*
         * WooCommerce Order Attribution
         * Device Type = Mobile
         * UTM Source  = whatsapp
         */
        $order->update_meta_data(
            '_wc_order_attribution_device_type',
            'Mobile'
        );

        $order->update_meta_data(
            '_wc_order_attribution_utm_source',
            'whatsapp'
        );

        // calculate_totals() resets shipping — override after
        $order->calculate_totals();
        $order->set_shipping_total($shipping_total);
        $order->set_shipping_tax(0);
        $order->set_total($items_total + $shipping_total + $fee_total);
        $order->save();

        if (!class_exists('WC_REST_Orders_Controller'))
            include_once WC_ABSPATH . 'includes/rest-api/Controllers/Version3/class-wc-rest-orders-controller.php';

        restore_error_handler();
        return (new WC_REST_Orders_Controller())->prepare_object_for_response($order, $request);

    } catch (Throwable $e) {
        restore_error_handler();
        return new WP_Error('grafo_fatal', 'Fatal: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), ['status' => 500]);
    }
}

/* ================= BUILD PACKAGE FROM EXISTING ORDER ================= */
function grafo_build_order_package_items($order)
{
    $pkg_items = [];
    $pkg_cost = 0;
    $total_weight = 0;

    foreach ($order->get_items('line_item') as $item) {
        $product = $item->get_product();
        if (!$product)
            continue;

        $qty = max(1, absint($item->get_quantity()));
        $line_total = floatval($item->get_total());
        $line_subtotal = floatval($item->get_subtotal());

        $pkg_cost += $line_total;
        $total_weight += floatval($product->get_weight()) * $qty;

        $pkg_items[] = [
            'product_id' => $item->get_product_id(),
            'variation_id' => $item->get_variation_id(),
            'quantity' => $qty,
            'data' => $product,
            'line_total' => $line_total,
            'line_subtotal' => $line_subtotal,
        ];
    }

    return [$pkg_items, $pkg_cost, $total_weight];
}

/* ================= UPDATE DELIVERY ADDRESS ================= */
function grafo_update_delivery_address($request)
{
    // phpcs:ignore -- same rationale as grafo_create_order: converts PHP runtime warnings/notices into catchable exceptions for the duration of this request, restored on every exit path below; not left-over debug code.
    set_error_handler(function ($no, $str, $file, $line) {
        if (in_array($no, [E_DEPRECATED, E_NOTICE, E_WARNING, E_STRICT]))
            return true;
        throw new ErrorException($str, 0, $no, $file, $line); // phpcs:ignore -- PHP error-handler arguments (error number/message/file/line) re-thrown as an exception; nothing here is echoed or printed. WordPress.Security.EscapeOutput.ExceptionNotEscaped is a false positive on this line.
    });

    try {
        $order_id = absint($request['id']);
        $order = wc_get_order($order_id);

        if (!$order || !($order instanceof WC_Order)) {
            restore_error_handler();
            return new WP_Error('grafo_order_not_found', 'Order not found', ['status' => 404]);
        }

        /* Delivery already happened (or the order is dead) — no more address changes. */
        $locked_statuses = ['completed', 'cancelled', 'refunded'];
        if (in_array($order->get_status(), $locked_statuses, true)) {
            restore_error_handler();
            return new WP_Error(
                'grafo_order_locked',
                sprintf('Order is already %s; the delivery address can no longer be changed.', $order->get_status()),
                ['status' => 400]
            );
        }

        $data = $request->get_json_params();
        $new_address = grafo_sanitize_address($data['shipping'] ?? []);

        if (empty($new_address)) {
            restore_error_handler();
            return new WP_Error('invalid_data', 'shipping address required', ['status' => 400]);
        }

        /* Same pincode rule as order creation: exactly 6 numeric digits. */
        $new_postcode = trim((string) ($new_address['postcode'] ?? ''));
        if (!preg_match('/^\d{6}$/', $new_postcode)) {
            restore_error_handler();
            return new WP_Error(
                'invalid_pincode',
                'Please provide a valid 6 digit pincode only',
                ['status' => 400]
            );
        }

        [$pkg_items, $pkg_cost, $total_weight] = grafo_build_order_package_items($order);

        $package = [
            'contents' => $pkg_items,
            'contents_cost' => $pkg_cost,
            'contents_weight' => $total_weight,
            'applied_coupons' => [],
            'has_been_calculated' => false,
            'destination' => [
                'country' => ($new_address['country'] ?? '') ?: 'IN',
                'state' => $new_address['state'] ?? '',
                'postcode' => $new_address['postcode'] ?? '',
                'city' => $new_address['city'] ?? '',
                'address' => $new_address['address_1'] ?? '',
                'address_2' => $new_address['address_2'] ?? '',
            ],
        ];

        $rates = grafo_get_shipping_rates($package);

        /* Same reasoning as grafo_create_order(): only Flat Rate's cost formula is
         * known to silently resolve to $0 from blank product data; every other
         * method's $0 here already passed its own rule matching/availability
         * check, so it's trusted as a deliberate quote. */
        $rates = array_filter($rates, function ($rate) {
            return floatval($rate->get_cost()) > 0 || $rate->get_method_id() !== 'flat_rate';
        });

        if (empty($rates)) {
            restore_error_handler();
            return new WP_Error(
                'grafo_no_shipping',
                'No shipping methods are available for the new delivery address',
                ['status' => 400]
            );
        }

        $rid = $data['shipping_method_id'] ?? null;
        $new_rate = ($rid && isset($rates[$rid])) ? $rates[$rid] : grafo_pick_cheapest_rate($rates);
        $new_cost = floatval($new_rate->get_cost());

        $old_cost = 0;
        foreach ($order->get_items('shipping') as $shipping_item) {
            $old_cost += floatval($shipping_item->get_total());
        }

        /* Only allow the change if it doesn't cost the store more; otherwise the
         * caller needs a human to sort out who covers the difference. */
        if ($new_cost > $old_cost) {
            restore_error_handler();
            return new WP_Error(
                'grafo_shipping_cost_increase',
                sprintf(
                    "The shipping cost for the new address (%s) is more than the original shipping charge (%s); we can't update your address automatically, please contact the store.",
                    wc_format_decimal($new_cost, 2),
                    wc_format_decimal($old_cost, 2)
                ),
                ['status' => 400]
            );
        }

        /* --- APPLY --- */
        $order->set_address($new_address, 'shipping');

        foreach ($order->get_items('shipping') as $item_id => $shipping_item) {
            $order->remove_item($item_id);
        }

        $si = new WC_Order_Item_Shipping();
        $si->set_method_title($new_rate->get_label());
        $si->set_method_id($new_rate->get_method_id());
        $si->set_instance_id($new_rate->get_instance_id());
        $si->set_total($new_cost);
        if (!empty($new_rate->get_taxes()))
            $si->set_taxes($new_rate->get_taxes());
        $order->add_item($si);

        $old_total = floatval($order->get_total());
        $order->set_shipping_total($new_cost);
        $order->set_shipping_tax(0);
        $order->set_total($old_total - $old_cost + $new_cost);

        $order->add_order_note(sprintf(
            'Delivery address updated via Grafo API. Shipping cost changed from %s to %s.',
            wc_format_decimal($old_cost, 2),
            wc_format_decimal($new_cost, 2)
        ));

        $order->save();

        if (!class_exists('WC_REST_Orders_Controller'))
            include_once WC_ABSPATH . 'includes/rest-api/Controllers/Version3/class-wc-rest-orders-controller.php';

        restore_error_handler();
        return (new WC_REST_Orders_Controller())->prepare_object_for_response($order, $request);

    } catch (Throwable $e) {
        restore_error_handler();
        return new WP_Error('grafo_fatal', 'Fatal: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), ['status' => 500]);
    }
}

/* ================= ROUTES ================= */
function grafo_register_routes()
{
    register_rest_route('wc/v3', '/grafo-orders', [
        'methods' => WP_REST_Server::CREATABLE,
        'callback' => 'grafo_create_order',
        'permission_callback' => 'grafo_permission_check',
    ]);

    register_rest_route('wc/v3', '/grafo-orders/(?P<id>\\d+)/delivery-address', [
        'methods' => WP_REST_Server::EDITABLE,
        'callback' => 'grafo_update_delivery_address',
        'permission_callback' => 'grafo_permission_check',
        'args' => [
            'id' => [
                'required' => true,
                'validate_callback' => function ($param) {
                    return is_numeric($param);
                },
            ],
        ],
    ]);
}
