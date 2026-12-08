<?php
/**
 * Grafo_Mock_Cart — a minimal WC_Cart subclass used by Grafo for WooCommerce
 * when calculating shipping rates in a headless REST API context.
 *
 * This file is require_once'd only after WooCommerce is fully loaded (i.e.
 * after the 'woocommerce_loaded' action fires), so WC_Cart is guaranteed to
 * be defined before PHP compiles the `extends WC_Cart` declaration.
 *
 * WBS (Weight-Based Shipping) v5.0.9+ reads the cart from $package['cart']
 * and type-checks it as `instanceof WC_Cart`.  An anonymous class fails that
 * check; a named subclass passes it.
 */

if ( class_exists( 'Grafo_Mock_Cart' ) ) {
    return;
}

class Grafo_Mock_Cart extends WC_Cart {

    private $_gw, $_gs, $_contents;
    public $_fees_api = [];

    public function __construct( $w = 0, $s = 0, $contents = [] ) {
        $this->_gw = $w;
        $this->_gs = $s;
        /* $contents mirrors $package['contents']: already shaped like a real
         * WC cart-contents array (each entry has 'data' => WC_Product,
         * 'quantity', 'line_total', etc. — see grafo_create_order()). Some
         * shipping plugins (WBS's PackageConverter, observed via its
         * "rates=0, no exception" behavior once the cart/compound-param
         * fatals were fixed) compute weight/price by walking
         * get_cart_contents() directly rather than trusting
         * get_cart_contents_weight()/get_subtotal(); an empty array here
         * silently zeroes their calculation instead of throwing, which is
         * why this was hard to spot from the logs alone. */
        $this->_contents = $contents;
        // parent::__construct() intentionally skipped — hits DB/session.
    }

    /* Every override below takes (...$args) and ignores it, rather than
     * matching WC_Cart's exact declared signature method-by-method. PHP's
     * "Declaration must be compatible" check requires an overriding method
     * to accept at least as much as its parent does; a variadic signature
     * with zero required parameters accepts any number of arguments of any
     * type, so it is unconditionally compatible with any parent signature
     * made of optional parameters (which every one of these getters is) -
     * regardless of the exact signature a given WooCommerce/WBS version
     * declares. This replaces matching each signature by hand one fatal at
     * a time (get_cart_subtotal()'s mismatched $compound param, fixed in
     * 1.1.17, being the first one actually hit). */
    public function get_cart_contents_weight( ...$args )  { return $this->_gw; }
    public function get_cart_contents_count( ...$args )   {
        $count = 0;
        foreach ( $this->_contents as $item ) {
            $count += (int) ( $item['quantity'] ?? 1 );
        }
        return $count ?: 1;
    }
    public function get_displayed_subtotal( ...$args )    { return $this->_gs; }
    public function get_subtotal( ...$args )               { return $this->_gs; }
    public function get_cart_subtotal( ...$args )          { return $this->_gs; }
    public function get_cart_contents( ...$args )          { return $this->_contents; }
    public function is_empty( ...$args )                   { return false; }
    public function needs_shipping( ...$args )             { return true; }
    public function get_shipping_packages( ...$args )      { return []; }
    public function get_taxes( ...$args )                  { return []; }
    public function get_cart_contents_taxes( ...$args )    { return []; }
    public function get_shipping_taxes( ...$args )         { return []; }
    public function get_fee_taxes( ...$args )              { return []; }
    public function get_tax_totals( ...$args )             { return []; }
    public function get_total( ...$args )                  { return $this->_gs; }
    public function get_cart_contents_total( ...$args )    { return $this->_gs; }

    /* WC_Tax::get_shipping_tax_rates() (called from
     * WC_Shipping_Method::add_rate() while a shipping method is quoting a
     * rate) reads WC()->cart->get_cart_item_tax_classes_for_shipping()
     * directly - not via $package['cart'] - and does count() on whatever
     * it gets back with no is_array() guard. We don't override that
     * method, so PHP falls through to WC_Cart's real implementation, which
     * calls $this->get_cart(), which (when
     * 'woocommerce_load_cart_from_session' hasn't fired, as it never does
     * in a headless REST request) touches $this->session -- a property
     * parent::__construct() would normally set up, but we skip that
     * constructor entirely (it hits DB/session), so $this->session is
     * never initialized. That is what produced
     * "count(): Argument #1 ($value) must be of type Countable|array,
     * string given" (first seen in 1.1.23's diagnostic trace). Overriding
     * both methods directly, derived straight from $this->_contents,
     * avoids get_cart()/$this->session entirely and returns the real
     * array shape (strings keyed by tax class) that count() expects. */
    public function get_cart_item_tax_classes_for_shipping( ...$args ) {
        $classes = [];
        foreach ( $this->_contents as $item ) {
            if ( isset( $item['data'] ) && is_object( $item['data'] ) && method_exists( $item['data'], 'get_tax_class' ) ) {
                $classes[] = $item['data']->get_tax_class();
            }
        }
        return array_unique( $classes );
    }

    public function get_cart( ...$args ) { return array_filter( (array) $this->_contents ); }

    public function add_fee( ...$args ) {
        $this->_fees_api[] = (object) [
            'name'      => $args[0] ?? '',
            'amount'    => (float) ( $args[1] ?? 0 ),
            'total'     => (float) ( $args[1] ?? 0 ),
            'taxable'   => $args[2] ?? false,
            'tax_class' => $args[3] ?? '',
        ];
    }

    public function get_fees( ...$args ) { return $this->_fees_api; }

    public function __call( $k, $a ) { return null; }
}
