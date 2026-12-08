<?php
/**
 * Plugin settings: defaults, reading, sanitizing and the drawer texts.
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns the single option that stores every setting.
 *
 * @phpstan-type Super5SideCartSettingsShape array{open_on_add: bool, side: string, width: int, fab: string, free_shipping: bool, free_shipping_min: float, suggest: bool, suggest_source: string, suggest_products: int[], suggest_category: int, suggest_count: int, payments: bool, colors: array<string, string>, radius: int, texts: array<string, string>, show_credit: bool}
 */
final class Super5_Side_Cart_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'super5_side_cart_settings';

	/**
	 * Drawer sides, the first one is the default.
	 */
	const SIDES = array( 'right', 'left' );

	/**
	 * Floating cart button modes, the first one is the default.
	 */
	const FAB_MODES = array( 'auto', 'always', 'never' );

	/**
	 * Where suggestions come from, the first one is the default.
	 */
	const SUGGEST_SOURCES = array( 'auto', 'products', 'category' );

	/**
	 * Drawer width range in pixels.
	 */
	const WIDTH_MIN = 320;
	const WIDTH_MAX = 720;

	/**
	 * Corner radius range in pixels.
	 */
	const RADIUS_MAX = 24;

	/**
	 * Most suggestions shown, and most products that can be picked by hand.
	 */
	const SUGGEST_MAX     = 12;
	const PICKED_MAX      = 50;
	const TEXT_MAX_LENGTH = 200;

	/**
	 * Colour settings, keyed by setting, with their CSS token and default.
	 *
	 * @return array<string, array{token: string, default: string}>
	 */
	public static function color_tokens(): array {
		return array(
			'accent'      => array(
				'token'   => '--s5sc-primary',
				'default' => '#1d1d1f',
			),
			'accent_text' => array(
				'token'   => '--s5sc-on-primary',
				'default' => '#ffffff',
			),
			'text'        => array(
				'token'   => '--s5sc-ink',
				'default' => '#1d1d1f',
			),
			'background'  => array(
				'token'   => '--s5sc-page',
				'default' => '#f5f5f6',
			),
			'surface'     => array(
				'token'   => '--s5sc-white',
				'default' => '#ffffff',
			),
			'border'      => array(
				'token'   => '--s5sc-line',
				'default' => '#e2e2e5',
			),
			'progress'    => array(
				'token'   => '--s5sc-ship-bar',
				'default' => '#1d1d1f',
			),
			'success'     => array(
				'token'   => '--s5sc-ship-done',
				'default' => '#1e7a46',
			),
		);
	}

	/**
	 * Colour names for the settings screen.
	 *
	 * @return array<string, string>
	 */
	public static function color_labels(): array {
		return array(
			'accent'      => __( 'Buttons and prices', 'super5-side-cart' ),
			'accent_text' => __( 'Button text', 'super5-side-cart' ),
			'text'        => __( 'Text', 'super5-side-cart' ),
			'background'  => __( 'Drawer background', 'super5-side-cart' ),
			'surface'     => __( 'Header, footer and cards', 'super5-side-cart' ),
			'border'      => __( 'Lines and borders', 'super5-side-cart' ),
			'progress'    => __( 'Free-shipping bar', 'super5-side-cart' ),
			'success'     => __( 'Free shipping reached', 'super5-side-cart' ),
		);
	}

	/**
	 * Default drawer texts, in the site's language.
	 *
	 * Placeholders: %s is the amount left (ship_left), the product name (remove, qty) or the
	 * number of items (count_one, count_many); %d is the stock limit (max).
	 *
	 * @return array<string, string>
	 */
	public static function default_texts(): array {
		return array(
			'title'       => __( 'Cart', 'super5-side-cart' ),
			'close'       => __( 'Close cart', 'super5-side-cart' ),
			'open'        => __( 'Open cart', 'super5-side-cart' ),
			'loading'     => __( 'Loading…', 'super5-side-cart' ),
			'empty_title' => __( 'Your cart is empty', 'super5-side-cart' ),
			'empty_text'  => '',
			'to_shop'     => __( 'Continue shopping', 'super5-side-cart' ),
			/* translators: %s: amount left to spend for free shipping */
			'ship_left'   => __( 'Add <strong>%s</strong> more for free shipping.', 'super5-side-cart' ),
			'ship_done'   => __( 'Your order ships for free!', 'super5-side-cart' ),
			'ship_label'  => __( 'Progress to free shipping', 'super5-side-cart' ),
			'suggest'     => __( 'You may also like', 'super5-side-cart' ),
			'add'         => __( 'Add', 'super5-side-cart' ),
			'choose'      => __( 'Choose', 'super5-side-cart' ),
			'discount'    => __( 'Discount', 'super5-side-cart' ),
			'total'       => __( 'Total', 'super5-side-cart' ),
			'checkout'    => __( 'Checkout', 'super5-side-cart' ),
			'note'        => __( 'Shipping is calculated at checkout.', 'super5-side-cart' ),
			'pay_label'   => __( 'Payment methods', 'super5-side-cart' ),
			'card'        => __( 'Card', 'super5-side-cart' ),
			'cod'         => __( 'Cash on delivery', 'super5-side-cart' ),
			'one_pc'      => __( '1 pc.', 'super5-side-cart' ),
			/* translators: %s: product name */
			'remove'      => __( 'Remove "%s" from the cart', 'super5-side-cart' ),
			'less'        => __( 'Decrease quantity', 'super5-side-cart' ),
			'more'        => __( 'Increase quantity', 'super5-side-cart' ),
			/* translators: %s: product name */
			'qty'         => __( 'Quantity for "%s"', 'super5-side-cart' ),
			/* translators: %d: how many are in stock */
			'max'         => __( 'Only %d available.', 'super5-side-cart' ),
			'count_one'   => '',
			'count_many'  => '',
		);
	}

	/**
	 * Labels of the editable texts on the settings screen.
	 *
	 * @return array<string, string>
	 */
	public static function text_labels(): array {
		return array(
			'title'       => __( 'Drawer title', 'super5-side-cart' ),
			'close'       => __( 'Close button (screen readers)', 'super5-side-cart' ),
			'open'        => __( 'Floating cart button (screen readers)', 'super5-side-cart' ),
			'loading'     => __( 'Loading (screen readers)', 'super5-side-cart' ),
			'empty_title' => __( 'Empty cart title', 'super5-side-cart' ),
			'empty_text'  => __( 'Empty cart text', 'super5-side-cart' ),
			'to_shop'     => __( 'Empty cart button', 'super5-side-cart' ),
			'ship_left'   => __( 'Amount left for free shipping', 'super5-side-cart' ),
			'ship_done'   => __( 'Free shipping reached', 'super5-side-cart' ),
			'ship_label'  => __( 'Free-shipping bar (screen readers)', 'super5-side-cart' ),
			'suggest'     => __( 'Suggestions title', 'super5-side-cart' ),
			'add'         => __( 'Add suggestion button', 'super5-side-cart' ),
			'choose'      => __( 'Choose options button', 'super5-side-cart' ),
			'discount'    => __( 'Discount', 'super5-side-cart' ),
			'total'       => __( 'Total', 'super5-side-cart' ),
			'checkout'    => __( 'Checkout button', 'super5-side-cart' ),
			'note'        => __( 'Note under the button', 'super5-side-cart' ),
			'pay_label'   => __( 'Payment methods (screen readers)', 'super5-side-cart' ),
			'card'        => __( 'Card payment badge', 'super5-side-cart' ),
			'cod'         => __( 'Cash on delivery badge', 'super5-side-cart' ),
			'one_pc'      => __( 'Sold individually', 'super5-side-cart' ),
			'remove'      => __( 'Remove button (screen readers)', 'super5-side-cart' ),
			'less'        => __( 'Decrease button (screen readers)', 'super5-side-cart' ),
			'more'        => __( 'Increase button (screen readers)', 'super5-side-cart' ),
			'qty'         => __( 'Quantity field (screen readers)', 'super5-side-cart' ),
			'max'         => __( 'Stock limit reached', 'super5-side-cart' ),
			'count_one'   => __( 'Item count, one item', 'super5-side-cart' ),
			'count_many'  => __( 'Item count, more items', 'super5-side-cart' ),
		);
	}

	/**
	 * Default settings. The credit link is off until the site owner turns it on.
	 *
	 * @return Super5SideCartSettingsShape
	 */
	public static function defaults(): array {
		$colors = array();
		foreach ( self::color_tokens() as $key => $color ) {
			$colors[ $key ] = $color['default'];
		}

		return array(
			'open_on_add'       => true,
			'side'              => self::SIDES[0],
			'width'             => 440,
			'fab'               => self::FAB_MODES[0],
			'free_shipping'     => true,
			'free_shipping_min' => 0.0,
			'suggest'           => true,
			'suggest_source'    => self::SUGGEST_SOURCES[0],
			'suggest_products'  => array(),
			'suggest_category'  => 0,
			'suggest_count'     => 6,
			'payments'          => true,
			'colors'            => $colors,
			'radius'            => 8,
			'texts'             => array(),
			'show_credit'       => false,
		);
	}

	/**
	 * Current settings, merged with the defaults and type-checked.
	 *
	 * @return Super5SideCartSettingsShape
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );

		return self::clean( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * Runs on the settings form and on every update_option() call. Unticked checkboxes are
	 * absent from the form, so they become false.
	 *
	 * @param mixed $input Raw value.
	 * @return Super5SideCartSettingsShape
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$bools = array( 'open_on_add', 'free_shipping', 'suggest', 'payments', 'show_credit' );
		foreach ( $bools as $key ) {
			$input[ $key ] = ! empty( $input[ $key ] );
		}

		return self::clean( $input );
	}

	/**
	 * One drawer text: the owner's own wording, else the translated default.
	 *
	 * @param string $key Text key.
	 * @return string
	 */
	public static function text( string $key ): string {
		$texts = self::texts();

		return isset( $texts[ $key ] ) ? $texts[ $key ] : '';
	}

	/**
	 * Every drawer text, after the 'super5_side_cart_texts' filter.
	 *
	 * @return array<string, string>
	 */
	public static function texts(): array {
		$texts = self::default_texts();
		foreach ( self::get()['texts'] as $key => $value ) {
			if ( isset( $texts[ $key ] ) && '' !== $value ) {
				$texts[ $key ] = $value;
			}
		}

		/**
		 * Filters the drawer texts.
		 *
		 * @param array<string, string> $texts Texts keyed as in Super5_Side_Cart_Settings::default_texts().
		 */
		$filtered = apply_filters( 'super5_side_cart_texts', $texts );
		if ( is_array( $filtered ) ) {
			foreach ( $filtered as $key => $value ) {
				if ( isset( $texts[ $key ] ) && is_scalar( $value ) ) {
					$texts[ $key ] = (string) $value;
				}
			}
		}

		return $texts;
	}

	/**
	 * A text with its placeholder filled in. Uses replacement, not sprintf(), so a stray "%"
	 * in an owner's own wording can never break the drawer.
	 *
	 * @param string     $key   Text key.
	 * @param string|int $value Value for %s / %d / %1$s.
	 * @return string
	 */
	public static function format( string $key, $value ): string {
		return str_replace( array( '%1$s', '%1$d', '%s', '%d' ), (string) $value, self::text( $key ) );
	}

	/**
	 * "3 items", from the owner's wording or the translated plural.
	 *
	 * @param int $count Number of items.
	 * @return string
	 */
	public static function count_label( int $count ): string {
		$key  = 1 === $count ? 'count_one' : 'count_many';
		$text = self::text( $key );
		if ( '' === $text ) {
			/* translators: %s: number of items in the cart */
			$text = _n( '%s item', '%s items', $count, 'super5-side-cart' );
		}

		return str_replace( array( '%1$s', '%s', '%d' ), number_format_i18n( $count ), $text );
	}

	/**
	 * Forces every setting to its expected type and range.
	 *
	 * @param array<mixed> $values Settings to clean.
	 * @return Super5SideCartSettingsShape
	 */
	private static function clean( array $values ): array {
		$defaults = self::defaults();
		$values   = array_merge( $defaults, $values );

		return array(
			'open_on_add'       => (bool) $values['open_on_add'],
			'side'              => self::pick( $values['side'], self::SIDES ),
			'width'             => self::clamp( $values['width'], self::WIDTH_MIN, self::WIDTH_MAX, $defaults['width'] ),
			'fab'               => self::pick( $values['fab'], self::FAB_MODES ),
			'free_shipping'     => (bool) $values['free_shipping'],
			'free_shipping_min' => self::clean_amount( $values['free_shipping_min'] ),
			'suggest'           => (bool) $values['suggest'],
			'suggest_source'    => self::pick( $values['suggest_source'], self::SUGGEST_SOURCES ),
			'suggest_products'  => self::clean_ids( $values['suggest_products'] ),
			'suggest_category'  => is_scalar( $values['suggest_category'] ) ? absint( $values['suggest_category'] ) : 0,
			'suggest_count'     => self::clamp( $values['suggest_count'], 1, self::SUGGEST_MAX, $defaults['suggest_count'] ),
			'payments'          => (bool) $values['payments'],
			'colors'            => self::clean_colors( $values['colors'] ),
			'radius'            => self::clamp( $values['radius'], 0, self::RADIUS_MAX, $defaults['radius'] ),
			'texts'             => self::clean_texts( $values['texts'] ),
			'show_credit'       => (bool) $values['show_credit'],
		);
	}

	/**
	 * A value from an allow-list, else the list's first (default) value.
	 *
	 * @param mixed    $value   Requested value.
	 * @param string[] $allowed Allowed values, default first.
	 * @return string
	 */
	private static function pick( $value, array $allowed ): string {
		$value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';

		return in_array( $value, $allowed, true ) ? $value : $allowed[0];
	}

	/**
	 * A whole number kept inside a range; anything that is not a number gives the default.
	 *
	 * @param mixed $value    Requested value.
	 * @param int   $min      Lowest value.
	 * @param int   $max      Highest value.
	 * @param int   $fallback Value for non-numbers.
	 * @return int
	 */
	private static function clamp( $value, int $min, int $max, int $fallback ): int {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}

		return max( $min, min( $max, (int) round( (float) $value ) ) );
	}

	/**
	 * A money amount of zero or more (0 = work it out from the shipping zones).
	 *
	 * @param mixed $value Requested amount, with a dot or a comma as the decimal separator.
	 * @return float
	 */
	public static function clean_amount( $value ): float {
		if ( ! is_scalar( $value ) ) {
			return 0.0;
		}
		$value = str_replace( ',', '.', trim( (string) $value ) );
		if ( ! is_numeric( $value ) ) {
			return 0.0;
		}

		return max( 0.0, round( (float) $value, 4 ) );
	}

	/**
	 * Unique positive IDs, at most PICKED_MAX of them.
	 *
	 * @param mixed $value Array or a string separated by commas or spaces.
	 * @return int[]
	 */
	public static function clean_ids( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$ids = array_filter( array_map( 'absint', array_filter( $value, 'is_scalar' ) ) );

		return array_slice( array_values( array_unique( $ids ) ), 0, self::PICKED_MAX );
	}

	/**
	 * Hex colours for every colour setting; an invalid one falls back to its default.
	 *
	 * @param mixed $value Colours keyed by setting.
	 * @return array<string, string>
	 */
	private static function clean_colors( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$colors = array();
		foreach ( self::color_tokens() as $key => $color ) {
			$hex            = isset( $value[ $key ] ) && is_string( $value[ $key ] ) ? sanitize_hex_color( trim( $value[ $key ] ) ) : '';
			$colors[ $key ] = $hex ? strtolower( $hex ) : $color['default'];
		}

		return $colors;
	}

	/**
	 * The owner's own texts: known keys only, plain text, except <strong>/<em> in ship_left.
	 * Empty texts are dropped, so the translated default shows.
	 *
	 * @param mixed $value Texts keyed by text key.
	 * @return array<string, string>
	 */
	private static function clean_texts( $value ): array {
		$value = is_array( $value ) ? $value : array();
		$texts = array();
		foreach ( array_keys( self::default_texts() ) as $key ) {
			if ( ! isset( $value[ $key ] ) || ! is_scalar( $value[ $key ] ) ) {
				continue;
			}
			$text = (string) $value[ $key ];
			if ( 'ship_left' === $key ) {
				$text = trim( wp_kses( $text, self::inline_html() ) );
			} else {
				$text = sanitize_text_field( $text );
			}
			$text = mb_substr( $text, 0, self::TEXT_MAX_LENGTH );
			if ( '' !== $text ) {
				$texts[ $key ] = $text;
			}
		}

		return $texts;
	}

	/**
	 * The only HTML allowed in texts that hold an amount.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function inline_html(): array {
		return array(
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
		);
	}
}
