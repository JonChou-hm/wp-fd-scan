<?php
/**
 * The wc-ajax endpoint: drawer contents, and quantity changes.
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles ?wc-ajax=super5_side_cart.
 *
 * Without data it returns the current fragments (drawer contents, the classic mini-cart
 * widget and the theme's own cart fragments). With `key` + `qty` it first sets that cart
 * line to that quantity; 0 removes the line.
 */
final class Super5_Side_Cart_Ajax {

	/**
	 * The wc-ajax action name.
	 */
	const ACTION = 'super5_side_cart';

	/**
	 * Largest quantity the endpoint reads (six digits).
	 */
	const QTY_MAX_DIGITS = 6;

	/**
	 * Message for the drawer from the last quantity change (stock limit, validation).
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * Adds the endpoint.
	 */
	public static function init(): void {
		add_action( 'wc_ajax_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Message to show above the cart lines while the fragments are built.
	 *
	 * @return string
	 */
	public static function error(): string {
		return self::$error;
	}

	/**
	 * Reads the request and answers with JSON.
	 *
	 * No nonce, on purpose and like WooCommerce's own wc-ajax=remove_from_cart and
	 * add_to_cart: the drawer must work on pages served from a full-page cache, where a
	 * nonce in the HTML would be stale or belong to another visitor. The request can only
	 * change the visitor's own cart (WooCommerce's session cookie), so there is nothing a
	 * forged request could do that the visitor could not. Inputs are still checked
	 * strictly: the key must look like a cart key and exist in this cart, and the quantity
	 * must be a whole number of at most six digits, else nothing changes.
	 */
	public static function handle(): void {
		$cart = Super5_Side_Cart_Cart::cart();
		if ( ! $cart ) {
			wp_send_json_error( null, 400 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- No nonce by design, see the method comment.
		$key = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$qty = isset( $_POST['qty'] ) && is_string( $_POST['qty'] ) ? sanitize_text_field( wp_unslash( $_POST['qty'] ) ) : '';
		// phpcs:enable

		$data = self::process( $key, $qty );

		// WooCommerce's cart cookies (items in cart, cart hash) must change before the output starts.
		$cart->maybe_set_cart_cookies();
		nocache_headers();
		wp_send_json( $data );
	}

	/**
	 * Applies an optional quantity change and returns the response data.
	 *
	 * @param string $key Cart item key, or '' to only read.
	 * @param string $qty New quantity as typed, or ''.
	 * @return array{fragments: array<string, string>, count: int, cart_hash: string, changed: bool}
	 */
	public static function process( string $key, string $qty ): array {
		$cart = Super5_Side_Cart_Cart::cart();
		if ( ! $cart ) {
			return array(
				'fragments' => array(),
				'count'     => 0,
				'cart_hash' => '',
				'changed'   => false,
			);
		}

		self::$error = '';
		$changed     = '' !== $key && self::change( $cart, $key, $qty );
		$cart->calculate_totals();

		ob_start();
		woocommerce_mini_cart();
		$mini_cart = (string) ob_get_clean();

		$fragments   = apply_filters(
			'woocommerce_add_to_cart_fragments', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied the way its get_refreshed_fragments() applies it.
			array(
				'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
			)
		);
		self::$error = '';

		$clean = array();
		if ( is_array( $fragments ) ) {
			foreach ( $fragments as $selector => $html ) {
				if ( is_string( $selector ) && is_string( $html ) ) {
					$clean[ $selector ] = $html;
				}
			}
		}

		return array(
			'fragments' => $clean,
			'count'     => (int) $cart->get_cart_contents_count(),
			'cart_hash' => (string) $cart->get_cart_hash(),
			'changed'   => $changed,
		);
	}

	/**
	 * Sets one line's quantity, clamped to what may be bought; 0 removes it.
	 *
	 * @param WC_Cart $cart The cart.
	 * @param string  $key  Cart item key.
	 * @param string  $qty  New quantity as typed.
	 * @return bool Whether the cart changed.
	 */
	private static function change( WC_Cart $cart, string $key, string $qty ): bool {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $key ) || ! preg_match( '/^[0-9]{1,' . self::QTY_MAX_DIGITS . '}$/', $qty ) ) {
			return false;
		}
		$item = $cart->get_cart_item( $key );
		if ( ! $item || ! isset( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
			return false;
		}
		$qty = (int) $qty;
		$max = (int) $item['data']->get_max_purchase_quantity();
		if ( $max > 0 && $qty > $max ) {
			$qty         = $max;
			self::$error = Super5_Side_Cart_Settings::format( 'max', $max );
		}

		$changed = false;
		if ( 0 === $qty ) {
			$changed = $cart->remove_cart_item( $key );
		} elseif ( Super5_Side_Cart_Cart::item_qty( $item ) !== $qty && apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $qty ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own validation, as on the cart page.
			$changed = (bool) $cart->set_quantity( $key, $qty, true );
		}

		// Validation messages (stock, other plugins) belong in the drawer, not on the next page.
		$notices = wc_get_notices( 'error' );
		if ( is_array( $notices ) && $notices ) {
			$first       = reset( $notices );
			$notice      = is_array( $first ) && isset( $first['notice'] ) ? $first['notice'] : $first;
			self::$error = wp_strip_all_tags( is_string( $notice ) ? $notice : '' );
			wc_clear_notices();
		}

		return $changed;
	}
}
