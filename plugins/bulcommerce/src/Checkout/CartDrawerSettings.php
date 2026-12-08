<?php
/**
 * What the shop chooses about the side cart: which side it opens on, the colours of its buttons,
 * every text the buyer reads, and whether it offers a few more products before the buyer goes on
 * to the checkout (the cross-sells of what is in the cart, or products like them).
 *
 * The side cart never holds the checkout itself: its button leads to the shop's own checkout page.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

final class CartDrawerSettings {

	public const OPTION = 'bulcom_cart_drawer';

	/** Which product is shown as the offer of the panel. */
	public const OFFER_OFF    = 'off';
	public const OFFER_AUTO   = 'auto';
	public const OFFER_CHOSEN = 'chosen';

	/** Which products are offered under the cart. */
	public const SUGGEST_NONE  = 'none';
	public const SUGGEST_CROSS = 'cross_sells';
	public const SUGGEST_LIKE  = 'related';

	/** @return array<string,string> */
	public static function defaults(): array {
		return array(
			'side'            => 'right',
			'open_on_add'     => 'yes',
			'floating_button' => 'yes',
			'accent'          => '#0f62d6',
			'accent_text'     => '#ffffff',
			'radius'          => 'medium',
			'title'           => '',
			'empty'           => '',
			'note'            => '',
			'freeship'        => 'yes',
			'freeship_text'   => '',
			'freeship_done'   => '',
			'checkout_label'  => '',
			'cart_label'      => '',
			'show_cart_link'  => 'yes',
			'suggest'         => self::SUGGEST_CROSS,
			'suggest_count'   => '3',
			'suggest_title'   => '',
			'suggest_button'  => '',
			'coupon'          => 'no',
			'coupon_label'    => '',
			'coupon_button'   => '',
			'offer'           => self::OFFER_OFF,
			'offer_product'   => '0',
			'offer_title'     => '',
		);
	}

	/**
	 * What the shop has set, over this panel's own answers.
	 *
	 * The defaults are merged in before the sanitiser runs, and that is the whole point of the line.
	 * sanitize() reads a posted form, where an unticked box is simply absent - so handing it the stored
	 * array alone read every switch the shop has never saved as "off", defaults and all. A shop that
	 * switched the side cart on from its card without opening this screen got a panel that never opened
	 * by itself and had no floating button, although both are declared on by default.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return self::sanitize( array_merge( self::defaults(), $stored ) );
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array<string,string>
	 */
	public static function sanitize( array $input ): array {
		$out   = self::defaults();
		$pick  = static fn( string $key, array $allowed ): string => in_array( (string) ( $input[ $key ] ?? '' ), $allowed, true ) ? (string) $input[ $key ] : '';
		$text  = static fn( string $key ): string => mb_substr( trim( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ) ), 0, 80 );
		$onoff = static fn( string $key ): string => \BulCommerce\Settings::ticked( $input[ $key ] ?? '' ) ? 'yes' : 'no';

		$out['side']            = $pick( 'side', array( 'right', 'left' ) ) ?: $out['side'];
		$out['radius']          = $pick( 'radius', array( 'none', 'medium', 'large' ) ) ?: $out['radius'];
		$out['suggest']         = $pick( 'suggest', array( self::SUGGEST_NONE, self::SUGGEST_CROSS, self::SUGGEST_LIKE ) ) ?: $out['suggest'];
		$out['offer']           = $pick( 'offer', array( self::OFFER_OFF, self::OFFER_AUTO, self::OFFER_CHOSEN ) ) ?: $out['offer'];
		$out['offer_product']   = (string) max( 0, (int) ( $input['offer_product'] ?? 0 ) );
		$out['coupon']          = $onoff( 'coupon' );
		$out['freeship']        = $onoff( 'freeship' );
		$out['open_on_add']     = $onoff( 'open_on_add' );
		$out['floating_button'] = $onoff( 'floating_button' );
		$out['show_cart_link']  = $onoff( 'show_cart_link' );
		$out['accent']          = sanitize_hex_color( (string) ( $input['accent'] ?? '' ) ) ?: $out['accent'];
		$out['accent_text']     = sanitize_hex_color( (string) ( $input['accent_text'] ?? '' ) ) ?: $out['accent_text'];
		$out['suggest_count']   = (string) max( 1, min( 4, (int) ( $input['suggest_count'] ?? 3 ) ) );
		foreach ( array( 'title', 'empty', 'note', 'checkout_label', 'cart_label', 'suggest_title', 'suggest_button', 'coupon_label', 'coupon_button', 'offer_title', 'freeship_text', 'freeship_done' ) as $key ) {
			$out[ $key ] = $text( $key );
		}
		return $out;
	}

	/** @param array<string,mixed> $input */
	public static function save( array $input ): void {
		update_option( self::OPTION, self::sanitize( $input ), false );
	}

	/**
	 * The texts the side cart shows: what the shop wrote, or the plugin's own wording.
	 *
	 * @param array<string,string> $settings
	 * @return array<string,string>
	 */
	public static function texts( array $settings ): array {
		$own = array(
			'title'          => __( 'Your cart', 'bulcommerce' ),
			'empty'          => __( 'Your cart is empty.', 'bulcommerce' ),
			'note'           => __( 'Shipping and discounts are calculated at checkout.', 'bulcommerce' ),
			'checkout_label' => __( 'Checkout', 'bulcommerce' ),
			'cart_label'     => __( 'View cart', 'bulcommerce' ),
			'suggest_title'  => __( 'Goes well with it', 'bulcommerce' ),
			'suggest_button' => __( 'Add', 'bulcommerce' ),
			'coupon_label'   => __( 'Promo code', 'bulcommerce' ),
			'coupon_button'  => __( 'Apply', 'bulcommerce' ),
			'offer_title'    => __( 'Offer of the day', 'bulcommerce' ),
			/* translators: %s: the amount still missing, e.g. "30.00 EUR". */
			'freeship_text'  => __( 'Add %s more and the delivery is free.', 'bulcommerce' ),
			'freeship_done'  => __( 'You have free delivery!', 'bulcommerce' ),
		);
		foreach ( $own as $key => $default ) {
			$own[ $key ] = '' !== ( $settings[ $key ] ?? '' ) ? $settings[ $key ] : $default;
		}
		return $own;
	}

	/** The corner radius of the panel's buttons, as CSS. */
	public static function radius( string $value ): string {
		return match ( $value ) {
			'none'  => '0',
			'large' => '999px',
			default => '10px',
		};
	}
}
