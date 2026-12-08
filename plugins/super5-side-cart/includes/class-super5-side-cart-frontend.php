<?php
/**
 * Front end: assets, the empty drawer shell, the floating cart button and fragments.
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Puts the drawer on the page.
 *
 * The page only carries an empty shell, so cached pages never hold anyone's cart. The
 * contents come from the wc-ajax endpoint (Super5_Side_Cart_Ajax) and from WooCommerce's
 * add-to-cart fragments.
 */
final class Super5_Side_Cart_Frontend {

	/**
	 * Script and style handle.
	 */
	const HANDLE = 'super5-side-cart';

	/**
	 * Fragment key of the drawer contents.
	 */
	const BODY_FRAGMENT = 'div.s5sc__body';

	/**
	 * Whether something was added to the cart by a normal (non-AJAX) form post in this request.
	 *
	 * @var bool
	 */
	private static $added_by_form = false;

	/**
	 * Adds the front-end hooks.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'shell' ), 20 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( __CLASS__, 'fragments' ) );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'remember_form_add' ) );
	}

	/**
	 * Whether the drawer is used on this page: not in the admin, and not on the cart or
	 * checkout pages, where the cart button stays a plain link.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		$enabled = function_exists( 'WC' ) && ! is_admin() && ! is_cart() && ! is_checkout();

		/**
		 * Filters whether the side cart is used on the current page.
		 *
		 * @param bool $enabled Whether it is used.
		 */
		return (bool) apply_filters( 'super5_side_cart_enabled', $enabled );
	}

	/**
	 * Loads the stylesheet, the script and the colour settings.
	 */
	public static function enqueue(): void {
		if ( ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, SUPER5_SIDE_CART_URL . 'assets/css/super5-side-cart.css', array(), SUPER5_SIDE_CART_VERSION );
		wp_add_inline_style( self::HANDLE, self::inline_css() );
		wp_enqueue_script(
			self::HANDLE,
			SUPER5_SIDE_CART_URL . 'assets/js/super5-side-cart.js',
			array(),
			SUPER5_SIDE_CART_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * The settings as CSS custom properties. Every value is a sanitized hex colour or a number.
	 *
	 * @return string
	 */
	public static function inline_css(): string {
		$settings = Super5_Side_Cart_Settings::get();
		$rules    = array();
		foreach ( Super5_Side_Cart_Settings::color_tokens() as $key => $color ) {
			$hex = sanitize_hex_color( $settings['colors'][ $key ] );
			if ( $hex ) {
				$rules[] = $color['token'] . ':' . $hex;
			}
		}
		$rules[] = '--s5sc-width:' . absint( $settings['width'] ) . 'px';
		$rules[] = '--s5sc-radius:' . absint( $settings['radius'] ) . 'px';

		return '#super5-side-cart,#super5-side-cart-fab{' . implode( ';', $rules ) . '}';
	}

	/**
	 * CSS selectors of theme cart buttons that open the drawer instead of the cart page.
	 *
	 * Links to the cart page inside the site header or navigation are matched as well,
	 * in the script.
	 *
	 * @return string[]
	 */
	public static function trigger_selectors(): array {
		$selectors = array(
			'[data-s5sc-open]',
			'[data-mc-open]',
			'.wc-block-mini-cart__button',
			'.cart-contents',
			'.footer-cart-contents',
			'.wcmenucart-contents',
			'.ast-site-header-cart .cart-container',
			'.header-cart-button',
			'.ct-cart-item',
		);

		/**
		 * Filters the CSS selectors of cart buttons that open the side cart.
		 *
		 * @param string[] $selectors CSS selectors.
		 */
		$selectors = apply_filters( 'super5_side_cart_trigger_selectors', $selectors );

		return array_values( array_filter( is_array( $selectors ) ? $selectors : array(), 'is_string' ) );
	}

	/**
	 * Notes a normal (non-AJAX) add to cart, so the drawer opens on the page that follows.
	 */
	public static function remember_form_add(): void {
		if ( ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			self::$added_by_form = true;
		}
	}

	/**
	 * Prints the empty drawer and the floating cart button, once per page.
	 */
	public static function shell(): void {
		if ( ! self::enabled() ) {
			return;
		}
		$settings = Super5_Side_Cart_Settings::get();
		$endpoint = class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( '%%endpoint%%' ) : home_url( '/?wc-ajax=%%endpoint%%' );
		$side     = 'left' === $settings['side'] ? 'left' : 'right';
		$cart_url = wc_get_cart_url();
		$open     = $settings['open_on_add'] && self::$added_by_form;
		?>
		<div class="s5sc s5sc--<?php echo esc_attr( $side ); ?>" id="super5-side-cart" role="dialog" aria-modal="true" aria-labelledby="super5-side-cart-title" data-s5sc data-s5sc-endpoint="<?php echo esc_attr( $endpoint ); ?>" data-s5sc-action="<?php echo esc_attr( Super5_Side_Cart_Ajax::ACTION ); ?>" data-s5sc-cart-url="<?php echo esc_url( $cart_url ); ?>" data-s5sc-open-on-add="<?php echo $settings['open_on_add'] ? '1' : '0'; ?>" data-s5sc-fab="<?php echo esc_attr( $settings['fab'] ); ?>" data-s5sc-triggers="<?php echo esc_attr( implode( ', ', self::trigger_selectors() ) ); ?>"<?php echo $open ? ' data-s5sc-autoopen="1"' : ''; ?> hidden>
			<div class="s5sc__backdrop" data-s5sc-close></div>
			<div class="s5sc__panel" tabindex="-1">
				<div class="s5sc__head">
					<h2 class="s5sc__title" id="super5-side-cart-title"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'title' ) ); ?> <span class="s5sc__count" data-s5sc-count></span></h2>
					<button class="s5sc__close" type="button" data-s5sc-close>
						<?php Super5_Side_Cart_Renderer::icon( 'close' ); ?>
						<span class="s5sc-sr"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'close' ) ); ?></span>
					</button>
				</div>
				<div class="s5sc__body is-loading" aria-busy="true">
					<div class="s5sc__skeleton" aria-hidden="true"><span></span><span></span><span></span></div>
					<p class="s5sc-sr"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'loading' ) ); ?></p>
				</div>
			</div>
		</div>
		<?php if ( 'never' !== $settings['fab'] ) : ?>
			<a class="s5sc-fab s5sc-fab--<?php echo esc_attr( $side ); ?>" id="super5-side-cart-fab" href="<?php echo esc_url( $cart_url ); ?>" data-s5sc-open data-s5sc-fab-button<?php echo 'auto' === $settings['fab'] ? ' hidden' : ''; ?>>
				<?php Super5_Side_Cart_Renderer::icon( 'bag' ); ?>
				<span class="s5sc-sr"><?php echo esc_html( Super5_Side_Cart_Settings::text( 'open' ) ); ?></span>
				<span class="s5sc-fab__count" data-s5sc-header-count></span>
			</a>
		<?php endif; ?>
		<?php
	}

	/**
	 * Adds the drawer contents to WooCommerce's add-to-cart fragments, so it opens up to date.
	 *
	 * @param mixed $fragments Fragments keyed by CSS selector.
	 * @return mixed
	 */
	public static function fragments( $fragments ) {
		if ( is_array( $fragments ) && Super5_Side_Cart_Cart::cart() ) {
			$fragments[ self::BODY_FRAGMENT ] = Super5_Side_Cart_Renderer::body( Super5_Side_Cart_Ajax::error() );
		}

		return $fragments;
	}
}
