<?php
/**
 * Where and how WhatsApp phone login appears on a storefront.
 *
 * STAB-WP-004. Until now there was exactly one behaviour: the popup intercepted
 * add-to-cart, on every product tile, for everyone, with no way to skip it. A
 * merchant who installed the plugin to try phone login had made phone
 * verification mandatory for every add-to-cart on the page, and a merchant who
 * wanted it at checkout, or as a welcome popup, or only behind a button, could
 * not have it.
 *
 * ONE OPTION, NOT EIGHT
 * ---------------------
 * Everything lives in one `inboxy_otp` array. The old code kept four separate
 * options and the new settings would have made it twelve; a settings screen
 * that has to read twelve options to draw itself is a settings screen that
 * eventually reads eleven of them.
 *
 * The four legacy options are still read on upgrade (see
 * `class-inboxy-upgrade.php`) so a merchant who already had phone login keeps
 * working with no re-setup, and keeps the exact behaviour they had:
 * `add_to_cart`.
 *
 * EVERY VALUE IS VALIDATED ON READ, NOT ONLY ON WRITE
 * ---------------------------------------------------
 * `get()` re-validates whatever is in the database. An option can be written by
 * WP-CLI, by a migration, by a half-finished save, or by a plugin nobody
 * audited, and the popup that reads it renders on a live storefront. A value
 * that fails validation falls back to the default rather than reaching the page.
 *
 * NO SESSION-LENGTH SETTING, DELIBERATELY
 * ---------------------------------------
 * STAB-WP-004's list asked for a `remember_days` control. Implementing it would
 * mean calling `wp_set_auth_cookie( $id, true )` and issuing the long-lived
 * cookie that WP-SEC-002 deliberately refused: phone-only authentication is
 * weaker than a password, and a 14-day cookie on it is a bigger grant than the
 * proof behind it justifies. A settings field is not a good enough reason to
 * reverse a security fix, so the session cookie stays and the deviation is
 * recorded in the ticket.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and stores the OTP login settings.
 */
class Inboxy_OTP_Settings {

	/**
	 * The single option holding every OTP setting.
	 */
	const OPTION = 'inboxy_otp';

	/**
	 * Intercept add-to-cart, which is the behaviour that shipped before this.
	 */
	const MODE_ADD_TO_CART = 'add_to_cart';

	/**
	 * Gate the checkout: a guest verifies before the order form appears.
	 */
	const MODE_CHECKOUT = 'checkout';

	/**
	 * Show the popup once per session, after a delay, on the chosen pages.
	 */
	const MODE_SITE_OPEN = 'site_open';

	/**
	 * Only the shortcode and the My Account button open it.
	 */
	const MODE_MANUAL = 'manual';

	/**
	 * Longest delay a merchant can set for `site_open`, in seconds.
	 *
	 * Two minutes. Beyond that the shopper has either bought something or left,
	 * and a popup arriving then reads as a malfunction.
	 */
	const MAX_DELAY = 120;

	/**
	 * The four modes, with the sentence that tells a merchant what each does.
	 *
	 * @return array Map of mode value to array( 'label', 'desc' ).
	 */
	public static function modes() {
		return array(
			self::MODE_ADD_TO_CART => array(
				'label' => __( 'When a shopper adds to cart', 'inboxy-for-woocommerce' ),
				'desc'  => __( 'The popup opens the first time someone tries to add a product. They finish adding it once they are verified.', 'inboxy-for-woocommerce' ),
			),
			self::MODE_CHECKOUT    => array(
				'label' => __( 'At checkout', 'inboxy-for-woocommerce' ),
				// EC08-M5: this used to promise a gate ("before the checkout form
				// appears"). The popup runs in the browser only, the order is not
				// refused server-side, and the block Checkout prints no gate, so
				// the description says exactly that.
				'desc'  => __( 'Guests are asked to verify their phone on WhatsApp when they open the checkout page. This is a check in the browser, not an order block: a shopper can still place an order without it, and on the block-based Checkout the popup may not appear. Do not rely on it as fraud protection for cash-on-delivery orders. Browsing and adding to cart stay open to everyone.', 'inboxy-for-woocommerce' ),
			),
			self::MODE_SITE_OPEN   => array(
				'label' => __( 'When someone opens the site', 'inboxy-for-woocommerce' ),
				'desc'  => __( 'A welcome popup, once per visit, after the delay you choose.', 'inboxy-for-woocommerce' ),
			),
			self::MODE_MANUAL      => array(
				'label' => __( 'Only when the shopper asks', 'inboxy-for-woocommerce' ),
				'desc'  => __( 'Nothing opens on its own. The popup appears from the “Login with WhatsApp” button or the [inboxy_otp_login] shortcode.', 'inboxy-for-woocommerce' ),
			),
		);
	}

	/**
	 * The pages a merchant can restrict the popup to.
	 *
	 * The same vocabulary the Website chat tab uses, so a merchant learns it
	 * once. Only meaningful in `site_open` mode — the other three modes are
	 * triggered by an action, not by a page.
	 *
	 * @return array Map of value to translated label.
	 */
	public static function page_choices() {
		return array(
			'all'      => __( 'Everywhere', 'inboxy-for-woocommerce' ),
			'shop'     => __( 'Shop and category pages', 'inboxy-for-woocommerce' ),
			'product'  => __( 'Product pages', 'inboxy-for-woocommerce' ),
			'cart'     => __( 'Cart', 'inboxy-for-woocommerce' ),
			'checkout' => __( 'Checkout', 'inboxy-for-woocommerce' ),
		);
	}

	/**
	 * The defaults, and therefore the shape of the option.
	 *
	 * `enabled` is off. Connecting a store must never start asking that
	 * store's shoppers for a phone number without the merchant saying so.
	 *
	 * `mode` is `add_to_cart` because that is what shipped before, and an
	 * upgrade must not move a live storefront's behaviour.
	 *
	 * `skippable` is on. A shopper who cannot get past a popup leaves, and the
	 * merchant sees a drop in orders with nothing pointing at the cause.
	 *
	 * @return array Default settings.
	 */
	public static function defaults() {
		return array(
			'enabled'       => false,
			'mode'          => self::MODE_ADD_TO_CART,
			'skippable'     => true,
			'delay_seconds' => 5,
			'pages'         => array( 'all' ),
			'language'      => 'auto',
			'button_text'   => '',
		);
	}

	/**
	 * The button label, resolved.
	 *
	 * Empty means "use ours", which is what lets the default follow the site's
	 * language instead of freezing whatever English string a merchant saw on
	 * the day they installed.
	 *
	 * @param array|null $settings Settings to read, or null to load them.
	 * @return string The label to print on the button.
	 */
	public static function button_text( $settings = null ) {
		$settings = null === $settings ? self::get() : $settings;
		$custom   = trim( (string) $settings['button_text'] );

		return '' !== $custom ? $custom : __( 'Login with WhatsApp', 'inboxy-for-woocommerce' );
	}

	/**
	 * Current settings, validated.
	 *
	 * @return array Settings with every key present and every value in range.
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );

		return self::validate( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Store a settings array after validating it.
	 *
	 * @param array $raw Untrusted input, typically straight from the settings form.
	 * @return array The settings as stored.
	 */
	public static function save( $raw ) {
		$settings = self::validate( is_array( $raw ) ? $raw : array() );
		update_option( self::OPTION, $settings, false );

		return $settings;
	}

	/**
	 * Coerce any array into a valid settings array.
	 *
	 * Used on both read and write, so a value that was never valid cannot
	 * reach a storefront no matter how it got into the database.
	 *
	 * @param array $raw The array to validate.
	 * @return array A settings array safe to act on.
	 */
	public static function validate( array $raw ) {
		$defaults = self::defaults();
		$merged   = array_merge( $defaults, $raw );

		$mode = is_string( $merged['mode'] ) ? $merged['mode'] : '';
		if ( ! array_key_exists( $mode, self::modes() ) ) {
			$mode = $defaults['mode'];
		}

		$delay = is_numeric( $merged['delay_seconds'] ) ? (int) $merged['delay_seconds'] : $defaults['delay_seconds'];
		$delay = max( 0, min( self::MAX_DELAY, $delay ) );

		$language = is_string( $merged['language'] ) ? $merged['language'] : '';
		if ( ! in_array( $language, array( 'auto', 'ar', 'en' ), true ) ) {
			$language = $defaults['language'];
		}

		$pages = is_array( $merged['pages'] ) ? array_map( 'sanitize_key', $merged['pages'] ) : array();
		$pages = array_values( array_intersect( $pages, array_keys( self::page_choices() ) ) );
		if ( empty( $pages ) ) {
			$pages = array( 'all' );
		}

		// Trimmed and length-capped, not escaped: this is printed through
		// esc_html() at every call site, and storing pre-escaped text would
		// double-escape an apostrophe the first time it is edited.
		$button_text = is_string( $merged['button_text'] ) ? trim( $merged['button_text'] ) : '';
		$button_text = mb_substr( wp_strip_all_tags( $button_text ), 0, 60 );

		return array(
			'enabled'       => ! empty( $merged['enabled'] ),
			'mode'          => $mode,
			'skippable'     => ! empty( $merged['skippable'] ),
			'delay_seconds' => $delay,
			'pages'         => $pages,
			'language'      => $language,
			'button_text'   => $button_text,
		);
	}

	/**
	 * The language to ask Inboxy to send the code in.
	 *
	 * `auto` follows the site's own locale, which is the answer a merchant
	 * running an Arabic store expects without having to be asked twice.
	 *
	 * @param array|null $settings Settings to read, or null to load them.
	 * @return string Either 'ar' or 'en'.
	 */
	public static function resolved_language( $settings = null ) {
		$settings = null === $settings ? self::get() : $settings;

		if ( 'auto' !== $settings['language'] ) {
			return $settings['language'];
		}

		return 0 === strpos( (string) get_locale(), 'ar' ) ? 'ar' : 'en';
	}

	/**
	 * Whether the popup's assets belong on the page being rendered.
	 *
	 * Deliberately permissive for the three action-triggered modes: the
	 * shortcode and the My Account button work in every mode, so the script has
	 * to be present wherever a merchant might have put one. The page list only
	 * narrows `site_open`, which is the one mode that opens by itself.
	 *
	 * @param array|null $settings Settings to read, or null to load them.
	 * @return bool True when the OTP assets should load on this request.
	 */
	public static function should_load( $settings = null ) {
		$settings = null === $settings ? self::get() : $settings;

		if ( ! $settings['enabled'] || is_admin() || is_user_logged_in() ) {
			return false;
		}

		if ( self::MODE_SITE_OPEN !== $settings['mode'] ) {
			return true;
		}

		if ( in_array( 'all', $settings['pages'], true ) ) {
			return true;
		}

		foreach ( $settings['pages'] as $page ) {
			if ( self::is_page( $page ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the current request is one of the named WooCommerce pages.
	 *
	 * Every conditional is guarded with `function_exists`, because this runs on
	 * the front end where a fatal is a white screen on a live storefront.
	 *
	 * @param string $page One of the keys from page_choices().
	 * @return bool True when the current request matches that page.
	 */
	private static function is_page( $page ) {
		switch ( $page ) {
			case 'shop':
				return ( function_exists( 'is_shop' ) && is_shop() )
					|| ( function_exists( 'is_product_category' ) && is_product_category() )
					|| ( function_exists( 'is_product_tag' ) && is_product_tag() );
			case 'product':
				return function_exists( 'is_product' ) && is_product();
			case 'cart':
				return function_exists( 'is_cart' ) && is_cart();
			case 'checkout':
				return function_exists( 'is_checkout' ) && is_checkout();
			default:
				return false;
		}
	}
}
