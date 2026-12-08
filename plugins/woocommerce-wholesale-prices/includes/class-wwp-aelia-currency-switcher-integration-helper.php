<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_ACS_Integration_Helper' ) ) {

    /**
     * Aelia Currency Switcher Plugin Integration helper class.
     * Credit: Most of the code base is supplied by our friends at Aelia plugin devs.
     */
    class WWP_ACS_Integration_Helper {

        /**
         * Shop's base currency. Used for caching.
         *
         * @var string $_base_currency
         */
        protected static $_base_currency;

        /**
         * Returns shop's base currency. This method implements some simple caching,
         * to avoid calling get_option() too many times.
         *
         * @return string Shop's base currency.
         */
        public static function shop_base_currency() {

            if ( empty( self::$_base_currency ) ) {
                self::$_base_currency = get_option( 'woocommerce_currency' );
            }

            return self::$_base_currency;
        }

        /**
         * Check if Aelia Currency Switcher plugin is installed and active.
         *
         * @return bool Returns True if Aelia Currency Switcher is installed and active. False otherwise.
         */
        public static function aelia_currency_switcher_active() {
            return in_array( 'woocommerce-aelia-currencyswitcher/woocommerce-aelia-currencyswitcher.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true );
        }

        /**
         * Returns the list of the currencies enabled in the Aelia Currency Switcher.
         * If the Currency Switcher is not installed, or active, then the list will
         * only contain the shop base currency.
         *
         * @return array An array of currency codes.
         */
        public static function enabled_currencies() {
            return apply_filters( 'wc_aelia_cs_enabled_currencies', array( self::shop_base_currency() ) );
        }

        /**
         * Returns a product's base currency. A product's base currency is the point
         * of reference to calculate other prices, and it can differ from shop's base
         * currency.
         * For example, if a shop's base currency is USD, a product's base currency
         * can be EUR. In such case, product prices in other currencies can be
         * calculated automatically, as long as the EUR one is entered.
         *
         * This isn't documented but just to be explicit, this returns the shop
         * base currency if product base currency isn't present.
         *
         * @param int    $product_id       A product ID.
         * @param string $default_currency The default currency to use if the product.
         *                                 doesn't have a base currency.
         * @return string A currency code.
         */
        public static function get_product_base_currency( $product_id, $default_currency = null ) {

            if ( empty( $default_currency ) ) {
                $default_currency = self::shop_base_currency();
            }

            return apply_filters( 'wc_aelia_cs_product_base_currency', $default_currency, $product_id );
        }

        /**
         * Whether the request is an admin product save that carries a valid WooCommerce nonce.
         *
         * Aelia stores the product base currency and the per-currency regular prices from the same post, but its
         * own save may run after WWP's (Aelia hooks `woocommerce_process_product_meta_simple` at priority 10 in
         * `wc-aelia-currencyprices-manager.php`, the same hook and priority WWP uses), so during a save the stored values
         * can still be the old ones. The posted
         * values are only trusted when this returns true.
         *
         * When the request carries a `post_ID`, the save only counts for that product, so a nonce-verified save of one
         * product never changes what another product reports.
         *
         * @since 2.4.0
         *
         * @param int $product_id Optional. The product being asked about. Zero skips the product match.
         * @return bool True when `woocommerce_meta_nonce` is a valid `woocommerce_save_data` nonce for this product.
         */
        protected static function is_verified_product_save( $product_id = 0 ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce check.
            if ( empty( $_POST['woocommerce_meta_nonce'] ) || ! is_string( $_POST['woocommerce_meta_nonce'] ) ) {
                return false;
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- compared before the nonce is trusted; only ever narrows.
            if ( $product_id && isset( $_POST['post_ID'] ) && (int) $_POST['post_ID'] !== (int) $product_id ) {
                return false;
            }

            return false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' );
        }

        /**
         * Returns the product base currency posted by the product editor, when that post can be trusted.
         *
         * The post is only trusted on a nonce-verified admin product save, and the value must be a currency
         * WooCommerce knows.
         *
         * @since 2.4.0
         *
         * @param int $product_id Optional. The product being asked about.
         * @return string The posted currency code, or an empty string when there is none or it cannot be trusted.
         */
        protected static function get_posted_product_base_currency( $product_id = 0 ) {
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by is_verified_product_save().
            if ( ! self::is_verified_product_save( $product_id ) || empty( $_POST['_product_base_currency'] ) || ! is_string( $_POST['_product_base_currency'] ) ) {
                return '';
            }

            $currency = sanitize_text_field( wp_unslash( $_POST['_product_base_currency'] ) );
            // phpcs:enable WordPress.Security.NonceVerification.Missing

            return array_key_exists( $currency, get_woocommerce_currencies() ) ? $currency : '';
        }

        /**
         * Returns the base currency of a product as the editor currently sees it.
         *
         * On a nonce-verified admin product save this is the posted `_product_base_currency` (when it is a real
         * currency code), otherwise it is the stored product base currency from {@see self::get_product_base_currency()}.
         *
         * @since 2.4.0
         *
         * @param int $product_id A product ID.
         * @return string A currency code.
         */
        public static function get_effective_product_base_currency( $product_id ) {
            $posted = self::get_posted_product_base_currency( $product_id );

            return '' !== $posted ? $posted : self::get_product_base_currency( $product_id );
        }

        /**
         * Returns the regular price of a product in the product's own base currency.
         *
         * An empty string means Auto: the base currency has no explicit regular price. Otherwise the result is a
         * numeric string greater than zero.
         *
         * - Base currency is the shop currency: the product's `_regular_price`.
         * - Any other base currency: the base currency entry of the `_regular_currency_prices` meta. Aelia stores
         *   that meta as a JSON string, an importer may store a raw array, and both are read. On a nonce-verified
         *   admin product save the posted `_regular_currency_prices` entry is preferred, because Aelia's own save
         *   may run after WWP's. The shop currency `_regular_price` is never used for another base currency, and
         *   Aelia's own getter is not used because it falls back to a shop currency price.
         *
         * @since 2.4.0
         *
         * @param WC_Product $product Product object.
         * @return string Regular price in the product base currency, or an empty string for Auto.
         */
        public static function get_product_base_currency_regular_price( $product ) {
            if ( ! $product instanceof WC_Product ) {
                return '';
            }

            $base_currency = self::get_effective_product_base_currency( $product->get_id() );

            if ( self::shop_base_currency() === $base_currency ) {
                return self::numeric_price_or_empty( $product->get_regular_price( 'edit' ) );
            }

            // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce is verified before the posted value is read, and the value is sanitized and validated as a number.
            if ( self::is_verified_product_save( $product->get_id() ) && isset( $_POST['_regular_currency_prices'] ) && is_array( $_POST['_regular_currency_prices'] ) && array_key_exists( $base_currency, $_POST['_regular_currency_prices'] ) ) {
                $posted = wp_unslash( $_POST['_regular_currency_prices'][ $base_currency ] );

                return is_scalar( $posted ) ? self::numeric_price_or_empty( sanitize_text_field( (string) $posted ) ) : '';
            }
            // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

            $prices = $product->get_meta( '_regular_currency_prices', true );

            if ( is_string( $prices ) ) {
                $prices = json_decode( $prices, true );
            }

            if ( ! is_array( $prices ) || ! isset( $prices[ $base_currency ] ) || ! is_scalar( $prices[ $base_currency ] ) ) {
                return '';
            }

            return self::numeric_price_or_empty( (string) $prices[ $base_currency ] );
        }

        /**
         * Returns a price as a string when it is a number greater than zero, an empty string otherwise.
         *
         * A localized price such as `12,50` is not a number and is treated as Auto. Aelia stores a dot decimal.
         *
         * @since 2.4.0
         *
         * @param mixed $price Price value.
         * @return string The trimmed price, or an empty string.
         */
        protected static function numeric_price_or_empty( $price ) {
            if ( ! is_scalar( $price ) ) {
                return '';
            }

            $price = trim( (string) $price );

            return is_numeric( $price ) && (float) $price > 0 ? $price : '';
        }

        /**
         * Whether the per-product percentage discount is offered for a product under Aelia Currency Switcher.
         *
         * The percentage is computed from the product's regular price, and the stored wholesale price is in the
         * product base currency. So it is only correct to offer it for a simple product whose base currency is the
         * shop currency (always, as without Aelia), or whose base currency has an explicit regular price.
         * Without Aelia it is always offered.
         *
         * @since 2.4.0
         *
         * @param WC_Product $product Product object.
         * @return bool True when the percentage discount is offered.
         */
        public static function is_percentage_discount_available( $product ) {
            if ( ! self::aelia_currency_switcher_active() ) {
                return true;
            }

            if ( ! $product instanceof WC_Product || 'simple' !== $product->get_type() ) {
                return false;
            }

            if ( self::shop_base_currency() === self::get_effective_product_base_currency( $product->get_id() ) ) {
                return true;
            }

            return '' !== self::get_product_base_currency_regular_price( $product );
        }

        /**
         * Advanced integration with WooCommerce Currency Switcher, developed by Aelia
         * (http://aelia.co). This method can be used by any 3rd party plugin to
         * return prices in the active currency. The method allows to specify prices
         * explicitly, thus bypassing automatic FX conversion.
         *
         * @param double $price               The source price.
         * @param array  $prices_per_currency An optional array of currency => value
         *                                    pairs. If an entry is found in this array that matches the $to_currency
         *                                    parameters, such value is taken as is, and the automatic conversion logic
         *                                    is skipped.
         * @param string $to_currency         The target currency. If empty, the active currency is taken.
         * @param string $from_currency       The source currency. If empty, WooCommerce base currency is taken.
         * @return double The price converted from source to destination currency.
         */
        public static function get_price_in_currency( $price, array $prices_per_currency = array(), $to_currency = null, $from_currency = null ) {

            if ( empty( $from_currency ) ) {
                $from_currency = self::shop_base_currency();
            }

            if ( empty( $to_currency ) ) {
                $to_currency = get_woocommerce_currency();
            }

            // If an explicit price was passed for the target currency, just take it.
            if ( ! empty( $prices_per_currency[ $to_currency ] ) ) {
                return $prices_per_currency[ $to_currency ];
            }

            return self::convert( $price, $to_currency, $from_currency );
        }

        /**
         * Converts an amount from one currency to another, using exchange rates.
         *
         * @param float  $amount        The amount to convert.
         * @param string $to_currency   The destination currency.
         * @param string $from_currency The source currency.
         * @return float The amount converted to the target destination currency.
         */
        public static function convert( $amount, $to_currency, $from_currency = null ) {
            return apply_filters( 'wc_aelia_cs_convert', $amount, $from_currency, $to_currency );
        }
    }

}
