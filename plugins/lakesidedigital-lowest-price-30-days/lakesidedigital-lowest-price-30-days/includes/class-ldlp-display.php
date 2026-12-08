<?php
/**
 * Storefront output of the lowest price.
 *
 * @package LowestPrice30Days
 */

defined( 'ABSPATH' ) || exit;

/**
 * Appends the lowest price to the price HTML and provides a shortcode.
 */
class LDLP_Display {

	/**
	 * Hook into WooCommerce.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 20, 2 );
		add_shortcode( 'ldlp_lowest_price', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'style' ) );
	}

	/**
	 * Small style for the notice.
	 */
	public static function style() {
		wp_register_style( 'ldlp', false, array(), LDLP_VERSION );
		wp_enqueue_style( 'ldlp' );
		wp_add_inline_style( 'ldlp', '.ldlp-lowest-price{display:block;font-size:.8em;font-weight:400;opacity:.8;margin-top:.2em}' );
	}

	/**
	 * Append the notice to the price HTML where configured.
	 *
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		if ( ! LDLP_Settings::on( 'enabled' ) || ( is_admin() && ! wp_doing_ajax() ) || ! $product instanceof WC_Product ) {
			return $html;
		}
		if ( ! self::location_enabled( $product ) ) {
			return $html;
		}
		return $html . self::notice( $product );
	}

	/**
	 * Whether output is enabled for the current location.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private static function location_enabled( $product ) {
		$main_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$on_page = is_product() && get_queried_object_id() === $main_id;
		// Variation data is loaded by AJAX on product pages.
		if ( $product->is_type( 'variation' ) ) {
			$on_page = true;
		}
		$where = $on_page ? 'on_product' : 'on_loop';
		/**
		 * Filters whether the lowest price is shown for a product here.
		 *
		 * @param bool       $show    Show.
		 * @param WC_Product $product Product.
		 * @param string     $where   on_product or on_loop.
		 */
		return (bool) apply_filters( 'ldlp_show_lowest_price', LDLP_Settings::on( $where ), $product, $where );
	}

	/**
	 * Notice HTML for a product, or an empty string.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function notice( $product ) {
		if ( $product->is_type( array( 'variable', 'grouped' ) ) ) {
			return ''; // Shown per variation / child product.
		}
		if ( ! $product->is_on_sale() && ! LDLP_Settings::on( 'always', 'no' ) ) {
			return '';
		}
		/**
		 * Filters whether the notice is skipped for a product (e.g. new products).
		 *
		 * @param bool       $skip    Skip.
		 * @param WC_Product $product Product.
		 */
		if ( apply_filters( 'ldlp_skip_notice', false, $product ) ) {
			return '';
		}
		/**
		 * Filters the period in days for a product.
		 *
		 * @param int        $days    Days.
		 * @param WC_Product $product Product.
		 */
		$days   = max( 1, (int) apply_filters( 'ldlp_days', LDLP_Settings::days(), $product ) );
		$lowest = LDLP_History::lowest_before_reduction( $product, $days );
		if ( null === $lowest ) {
			if ( 'hide' === get_option( 'ldlp_fallback', 'regular' ) || '' === $product->get_regular_price() ) {
				return '';
			}
			$lowest = (float) $product->get_regular_price();
		}
		$price = wc_price( wc_get_price_to_display( $product, array( 'price' => $lowest ) ) );
		/**
		 * Filters the notice text template for a product.
		 *
		 * @param string     $text    Text with {price} and {days}.
		 * @param WC_Product $product Product.
		 */
		$text = (string) apply_filters( 'ldlp_text', (string) get_option( 'ldlp_text', '' ), $product );
		if ( '' === trim( $text ) ) {
			$text = LDLP_Settings::default_text();
		}
		$text = str_replace( array( '{days}', '{price}' ), array( (string) $days, '%%LDLP_PRICE%%' ), esc_html( $text ) );
		$text = str_replace( '%%LDLP_PRICE%%', $price, $text );
		return ' <span class="ldlp-lowest-price">' . wp_kses_post( $text ) . '</span>';
	}

	/**
	 * Shortcode [ldlp_lowest_price id="123"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'ldlp_lowest_price' );
		$product = $atts['id'] ? wc_get_product( absint( $atts['id'] ) ) : wc_get_product( get_the_ID() );
		return $product ? self::notice( $product ) : '';
	}
}
