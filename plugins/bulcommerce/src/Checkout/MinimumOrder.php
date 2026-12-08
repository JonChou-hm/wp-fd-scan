<?php
/**
 * Add-on "Minimum order": no order below the amount the shop sets. The amount is the goods in the
 * cart as the buyer pays for them (with VAT, after discounts), without delivery. The cart and the
 * checkout say how much is missing; the block checkout and the classic one both refuse to place it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Vat\Money;

final class MinimumOrder {

	public const OPTION = 'bulcom_min_order';

	/** @return array{enabled:string,amount:string,message:string,color:string} */
	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'enabled' => 'yes' === ( $stored['enabled'] ?? '' ) ? 'yes' : 'no',
			'amount'  => (string) ( $stored['amount'] ?? '' ),
			// Empty means the plugin's own wording / the checkout's own accent colour; see
			// message_template() and bar_colour().
			'message' => (string) ( $stored['message'] ?? '' ),
			'color'   => (string) ( $stored['color'] ?? '' ),
		);
	}

	/** The amount typed ("10", "10,50") in minor units; 0 when there is none. */
	public static function parse( string $amount ): int {
		$amount = str_replace( array( ' ', ',' ), array( '', '.' ), trim( $amount ) );
		if ( ! is_numeric( $amount ) || (float) $amount <= 0 || (float) $amount >= 1e9 ) {
			return 0; // nothing, or more than any order could be
		}
		try {
			return Money::to_minor( (float) $amount );
		} catch ( \InvalidArgumentException $e ) {
			return 0;
		}
	}

	public static function save( bool $enabled, string $amount, string $message = '', string $color = '' ): void {
		$minor = self::parse( $amount );
		update_option(
			self::OPTION,
			array(
				'enabled' => $enabled ? 'yes' : 'no',
				'amount'  => $minor > 0 ? Money::to_decimal( $minor ) : '',
				'message' => mb_substr( trim( sanitize_textarea_field( $message ) ), 0, 300 ),
				'color'   => sanitize_hex_color( $color ) ?: '',
			),
			false
		);
	}

	/**
	 * The shop's own wording for the shortfall, with {minimum} and {missing} standing in for the two
	 * amounts — or '' for the plugin's own sentence. Tokens rather than sprintf's %1$s/%2$s, so a shop
	 * owner's own wording can have a stray percent sign in it without breaking or hiding a placeholder.
	 */
	public static function message_template(): string {
		return trim( self::settings()['message'] );
	}

	/** The progress bar's own accent colour, or '' to use whichever skin draws it (the checkout's own). */
	public static function bar_colour(): string {
		return sanitize_hex_color( self::settings()['color'] ) ?: '';
	}

	/** This shop's own currency and format, stripped down to plain text for a sentence or an attribute. */
	private static function price( int $minor ): string {
		// Through the shop, not through wc_price(): a shop that sells only through FluentCart has no such
		// function, and the sentence that refuses the order has to be sayable there too.
		return \BulCommerce\Store::money( $minor );
	}

	/** A template's {minimum}/{missing} tokens filled in, in the shop's own currency and format. */
	private static function fill_template( string $template, int $minimum, int $missing ): string {
		return str_replace( array( '{minimum}', '{missing}' ), array( self::price( $minimum ), self::price( $missing ) ), $template );
	}

	/**
	 * The minimum in minor units while the add-on is on; 0 otherwise.
	 *
	 * The paid edition's design screens show the real checkout in a frame so a shop owner can see their
	 * own template while they design it — but a test cart rarely happens to clear this minimum, so the
	 * checkout was refused and the frame fell back to its sketch instead of the real page. The filter
	 * lets that one frame see past the minimum; nowhere else is it ever 0 while the add-on is on.
	 */
	public static function minimum(): int {
		$settings = self::settings();
		$minimum  = 'yes' === $settings['enabled'] ? self::parse( $settings['amount'] ) : 0;
		return $minimum > 0 ? (int) apply_filters( 'bulcommerce_minimum_order_minimum', $minimum ) : 0;
	}

	public static function enabled(): bool {
		return self::minimum() > 0;
	}

	/** The goods in the cart as paid (with VAT, after discounts), without delivery. */
	public static function cart_goods( \WC_Cart $cart ): int {
		return Money::to_minor( (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax() );
	}

	/** What the buyer is told, or '' when the cart reaches the minimum (or is empty). */
	public static function shortfall_message( \WC_Cart $cart ): string {
		// An empty cart is not short of anything to buy; progress_of() would otherwise read it as the
		// full minimum still missing, which is right for the bar but not for a sentence about it.
		if ( $cart->is_empty() ) {
			return '';
		}
		$bar = self::progress( $cart );
		if ( ! $bar || $bar['missing'] <= 0 ) {
			return '';
		}
		$custom = self::message_template();
		if ( '' !== $custom ) {
			return self::fill_template( $custom, $bar['minimum'], $bar['missing'] );
		}
		/* translators: 1: minimum order amount, 2: amount still missing */
		return sprintf( __( 'The minimum order is %1$s. Add products for %2$s more to place the order.', 'bulcommerce' ), self::price( $bar['minimum'] ), self::price( $bar['missing'] ) );
	}

	/**
	 * Where a cart stands against the minimum, as numbers a bar can be drawn from. Split out from the
	 * cart so the arithmetic — which has the awkward ends — can be tested on its own.
	 *
	 * @param int $goods   the goods in the cart, in minor units
	 * @param int $minimum the minimum order, in minor units
	 * @return array{minimum:int,goods:int,missing:int,percent:int}
	 */
	public static function progress_of( int $goods, int $minimum ): array {
		$goods   = max( 0, $goods );
		$missing = max( 0, $minimum - $goods );
		if ( $minimum <= 0 ) {
			return array(
				'minimum' => 0,
				'goods'   => $goods,
				'missing' => 0,
				'percent' => 0,
			);
		}
		if ( 0 === $goods ) {
			$percent = 0;
		} elseif ( $missing > 0 ) {
			// A cart one cent short must not round up to a full bar and say "go ahead", and a cart with
			// almost nothing in it must not read as an empty bar, which looks broken rather than empty.
			$percent = max( 2, min( 99, (int) floor( $goods * 100 / $minimum ) ) );
		} else {
			$percent = 100;
		}
		return array(
			'minimum' => $minimum,
			'goods'   => $goods,
			'missing' => $missing,
			'percent' => $percent,
		);
	}

	/**
	 * The same, for the cart in hand. Empty when the add-on is off, so a caller can simply ask.
	 *
	 * @return array{minimum:int,goods:int,missing:int,percent:int}|array{}
	 */
	public static function progress( \WC_Cart $cart ): array {
		$minimum = self::minimum();
		if ( $minimum <= 0 ) {
			return array();
		}
		return self::progress_of( $cart->is_empty() ? 0 : self::cart_goods( $cart ), $minimum );
	}

	/**
	 * How far the cart is from the minimum, drawn rather than described: a bar fills as the cart grows,
	 * with the amount still missing above it. '' once the cart is there, so this can be echoed blind.
	 */
	public static function progress_html( \WC_Cart $cart ): string {
		$bar = self::progress( $cart );
		if ( ! $bar || $bar['missing'] <= 0 ) {
			return '';
		}
		$have   = self::price( $bar['goods'] );
		$want   = self::price( $bar['minimum'] );
		$custom = self::message_template();
		$left   = '' !== $custom
			? self::fill_template( $custom, $bar['minimum'], $bar['missing'] )
			/* translators: %s: the amount the cart is still short of the minimum order */
			: sprintf( __( '%s more to go', 'bulcommerce' ), self::price( $bar['missing'] ) );
		$colour = self::bar_colour();
		$style  = '' !== $colour ? ' style="--bulcom-minorder-accent:' . esc_attr( $colour ) . '"' : '';
		return sprintf(
			'<div class="bulcom-minorder"%6$s>
				<p class="bulcom-minorder__left">%1$s</p>
				<div class="bulcom-minorder__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="%2$d" aria-valuetext="%3$s">
					<span class="bulcom-minorder__fill" style="width:%2$d%%"></span>
				</div>
				<p class="bulcom-minorder__ends"><span>%4$s</span><span>%5$s</span></p>
			</div>',
			esc_html( $left ),
			(int) $bar['percent'],
			/* translators: 1: what is in the cart, 2: the minimum order */
			esc_attr( sprintf( __( '%1$s of %2$s', 'bulcommerce' ), $have, $want ) ),
			esc_html( $have ),
			/* translators: %s: the minimum order amount */
			esc_html( sprintf( __( 'minimum %s', 'bulcommerce' ), $want ) ),
			$style
		);
	}

	/**
	 * Take this add-on's own message out of the queue, leaving every other reason in place. The bar
	 * above says the same thing; printing the sentence as well would say it twice.
	 */
	public static function drop_notice(): void {
		if ( ! function_exists( 'wc_get_notices' ) || ! function_exists( 'wc_set_notices' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$message = self::shortfall_message( WC()->cart );
		$notices = wc_get_notices();
		if ( '' === $message || empty( $notices['error'] ) ) {
			return;
		}
		$notices['error'] = array_values(
			array_filter(
				$notices['error'],
				static fn( $notice ): bool => ( is_array( $notice ) ? ( $notice['notice'] ?? '' ) : (string) $notice ) !== $message
			)
		);
		wc_set_notices( $notices );
	}

	public function register(): void {
		add_action( 'woocommerce_check_cart_items', array( $this, 'classic' ) );
		// The classic checkout replaces its form with "there are some issues with your cart (shown
		// above)" but leaves the messages for the cart page: show them here, where the buyer is.
		add_action( 'woocommerce_cart_has_errors', array( $this, 'show_on_checkout' ) );
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'blocks' ), 10, 2 );
		// The notice above is what WooCommerce's own checkout shortcode checks before deciding whether
		// to render the form at all; a checkout that keeps the shortfall visible instead of replacing
		// itself (bulcommerce_minimum_order_silent) needs the order still refused at the one moment that
		// actually matters — when it is placed, not at every page load.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'block_order' ), 10, 2 );
		// The other shop's checkout. FluentCart knows nothing of WooCommerce's cart, so none of the hooks
		// above ever fired there: the add-on was on, the screen said so, and an order of one lev went
		// through. Its own checkout is one REST route and it asks this once, just before it places the
		// order - which is the moment that matters.
		if ( \BulCommerce\Store::has_fluent() ) {
			add_filter( 'fluent_cart/checkout/validate_before_process', array( $this, 'fluent_checkout' ), 10, 2 );
		}
	}

	/**
	 * The FluentCart checkout, refused while the cart is under the minimum.
	 *
	 * @param mixed $valid true, or another listener's own \WP_Error - which is left alone
	 * @param mixed $data  the posted checkout data, which is not read: the cart is the shop's own state
	 * @return mixed
	 */
	public function fluent_checkout( $valid = true, $data = array() ) {
		if ( is_wp_error( $valid ) || self::minimum() <= 0 ) {
			return $valid;
		}
		$goods = self::fluent_goods();
		if ( null === $goods ) {
			return $valid; // no cart to judge: FluentCart refuses such a checkout on its own
		}
		$bar = self::progress_of( $goods, self::minimum() );
		if ( $bar['missing'] <= 0 ) {
			return $valid;
		}
		$custom  = self::message_template();
		$message = '' !== $custom
			? self::fill_template( $custom, $bar['minimum'], $bar['missing'] )
			/* translators: 1: minimum order amount, 2: amount still missing */
			: sprintf( __( 'The minimum order is %1$s. Add products for %2$s more to place the order.', 'bulcommerce' ), self::price( $bar['minimum'] ), self::price( $bar['missing'] ) );
		return new \WP_Error( 'bulcom_minimum_order', $message );
	}

	/**
	 * The goods in the FluentCart cart as the buyer pays for them, in minor units; null when there is
	 * no cart at all.
	 *
	 * @param mixed $cart the cart to measure, or null for the one being checked out
	 *
	 * The same amount as on the other shop: with VAT, after discounts, and without the delivery or any
	 * fee - a minimum order is about what is bought, and a delivery charge must not be what carries a
	 * cart over it.
	 */
	public static function fluent_goods( $cart = null ): ?int {
		if ( null === $cart ) {
			if ( ! is_callable( array( '\FluentCart\App\Helpers\CartHelper', 'getCart' ) ) ) {
				return null;
			}
			$cart = \FluentCart\App\Helpers\CartHelper::getCart();
		}
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'getEstimatedTotal' ) ) {
			return null;
		}
		$total    = (int) round( (float) $cart->getEstimatedTotal() );
		$shipping = method_exists( $cart, 'getShippingTotal' ) ? (int) round( (float) $cart->getShippingTotal() ) : 0;
		$fees     = method_exists( $cart, 'getFeeTotal' ) ? (int) round( (float) $cart->getFeeTotal() ) : 0;
		return max( 0, $total - $shipping - $fees );
	}

	/** Cart and classic checkout (the block checkout has its own errors below). */
	public function classic(): void {
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		// A checkout that would rather show the shortfall as part of its own page — a bar beside the
		// pay button, say — asks for quiet here, since WooCommerce's shortcode treats any error notice
		// present at this point as a reason to replace the whole form with its "cart has issues" page.
		if ( apply_filters( 'bulcommerce_minimum_order_silent', false ) ) {
			return;
		}
		$message = self::shortfall_message( WC()->cart );
		if ( '' !== $message ) {
			wc_add_notice( $message, 'error' );
		}
	}

	/**
	 * The order is refused here regardless of whether classic() stayed quiet above: the one thing that
	 * must never happen is an order going through under the minimum because something upstream chose
	 * not to show the usual notice.
	 *
	 * @param array<string,mixed> $data
	 * @param \WP_Error|mixed     $errors
	 */
	public function block_order( $data, $errors ): void {
		if ( ! $errors instanceof \WP_Error || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$message = self::shortfall_message( WC()->cart );
		if ( '' !== $message ) {
			$errors->add( 'bulcom_minimum_order', $message );
		}
	}

	public function show_on_checkout(): void {
		if ( function_exists( 'WC' ) && WC()->cart && '' !== self::shortfall_message( WC()->cart ) && function_exists( 'wc_print_notices' ) ) {
			wc_print_notices();
		}
	}

	/**
	 * Block cart and checkout: an error of the cart, which WooCommerce shows and will not place.
	 *
	 * @param \WP_Error $errors
	 * @param \WC_Cart  $cart
	 */
	public function blocks( $errors, $cart ): void {
		if ( ! $errors instanceof \WP_Error || ! $cart instanceof \WC_Cart ) {
			return;
		}
		$message = self::shortfall_message( $cart );
		if ( '' !== $message ) {
			$errors->add( 'bulcom_minimum_order', $message );
		}
	}
}
