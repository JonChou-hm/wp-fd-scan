<?php
/**
 * The Inboxy chat widget on the storefront.
 *
 * STAB-WP-007. Before this, a merchant who connected WooCommerce to Inboxy
 * still had no chat on their shop. The way to get one was to copy a script
 * snippet out of the Inboxy dashboard and paste it into a theme file or a
 * third-party "insert headers and footers" plugin — and the next theme update
 * removed it, silently, and they found out when a customer said nobody
 * answered.
 *
 * WHAT THIS DOES AND DELIBERATELY DOES NOT DO
 * -------------------------------------------
 * It injects the loader, decides which pages show it, and tells the widget who
 * the shopper is when WooCommerce already knows. Everything the widget looks
 * like and everything the AI agent says stays in Inboxy: two places to
 * configure one widget is worse than one place a merchant has to click through
 * to.
 *
 * The snippet is BUILT HERE from the documented loader contract rather than
 * pasted from `GET /widget/embed-code`. Rendering markup that Inboxy generates
 * would mean a change on our side silently rewriting HTML on every merchant's
 * storefront; the widget id is the only thing that has to come from the API.
 *
 * PERFORMANCE
 * -----------
 * One `async` script on `wp_footer`, no stylesheet of our own, and nothing
 * fetched until the loader runs. Nothing here is render-blocking.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Injects the Inboxy widget loader into the storefront footer.
 */
class Inboxy_Widget {

	/**
	 * Option holding this feature's settings.
	 */
	const OPTION = 'inboxy_widget';

	/**
	 * Option caching the widget id fetched from Inboxy.
	 */
	const ID_OPTION = 'inboxy_widget_id';

	/**
	 * Where the loader lives.
	 */
	const LOADER_URL = INBOXY_API_URL . '/widget.js';

	/**
	 * Defaults, and therefore the shape of the option.
	 *
	 * `enabled` is off: connecting a store must never put a chat bubble on a
	 * live storefront without the merchant asking for one.
	 *
	 * `hide_on_checkout` is on for the same reason a payment page carries
	 * nothing it does not need. A widget that overlaps a card field costs the
	 * merchant an order, and they will not attribute it to us.
	 *
	 * @return array Default settings.
	 */
	public static function defaults() {
		return array(
			'enabled'          => false,
			'pages'            => array( 'all' ),
			'hide_on_checkout' => true,
			'identify_opt_in'  => false,
		);
	}

	/**
	 * The page selections a merchant can make.
	 *
	 * Shared vocabulary with the OTP module's own page selection, so a
	 * merchant learns it once.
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
	 * Current settings, defaults filled in.
	 *
	 * @return array Settings array with every key present.
	 */
	public static function settings() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$settings = array_merge( self::defaults(), array_intersect_key( $stored, self::defaults() ) );

		// A stored value from an older version, or a hand-edited option, must
		// never reach the page as-is.
		$settings['enabled']          = ! empty( $settings['enabled'] );
		$settings['hide_on_checkout'] = ! empty( $settings['hide_on_checkout'] );
		$settings['identify_opt_in']  = ! empty( $settings['identify_opt_in'] );

		$valid_pages       = array_keys( self::page_choices() );
		$pages             = is_array( $settings['pages'] ) ? $settings['pages'] : array( 'all' );
		$pages             = array_values( array_intersect( $pages, $valid_pages ) );
		$settings['pages'] = empty( $pages ) ? array( 'all' ) : $pages;

		return $settings;
	}

	/**
	 * Sanitise a submitted settings array.
	 *
	 * @param array $raw Untrusted input from the settings form.
	 * @return array A settings array safe to store.
	 */
	public static function sanitize( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		$pages = isset( $raw['pages'] ) && is_array( $raw['pages'] )
			? array_map( 'sanitize_key', $raw['pages'] )
			: array();
		$pages = array_values( array_intersect( $pages, array_keys( self::page_choices() ) ) );

		return array(
			'enabled'          => ! empty( $raw['enabled'] ),
			'pages'            => empty( $pages ) ? array( 'all' ) : $pages,
			'hide_on_checkout' => ! empty( $raw['hide_on_checkout'] ),
			'identify_opt_in'  => ! empty( $raw['identify_opt_in'] ),
		);
	}

	/**
	 * Handle for the enqueued loader script.
	 */
	const HANDLE = 'inboxy-widget-loader';

	/**
	 * Register the enqueue hook.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		// The loader identifies its own API origin by scanning the page for a
		// script whose src ends in `/widget.js`, so the tag must carry no
		// version query string. `?ver=` would still match its regex today, but
		// the contract is "the src is the API root plus /widget.js" and adding
		// to it invites a future mismatch nobody would look for.
		add_filter( 'script_loader_src', array( __CLASS__, 'unversioned_src' ), 10, 2 );
	}

	/**
	 * Strip the version query string from our loader's URL only.
	 *
	 * @param string $src    The script URL WordPress is about to print.
	 * @param string $handle The handle that URL belongs to.
	 * @return string The URL, without `?ver=` when it is ours.
	 */
	public static function unversioned_src( $src, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $src;
		}
		return remove_query_arg( 'ver', $src );
	}

	/**
	 * Ask Inboxy for this company's widget id and cache it.
	 *
	 * Called on connect and from the settings tab's refresh, never on a
	 * storefront request: a shopper's page load must not depend on an outbound
	 * HTTP call to us.
	 *
	 * @return string|WP_Error The widget id, or a WP_Error explaining why there is none.
	 */
	public static function refresh_widget_id() {
		$security = new Inboxy_Security();
		$token    = $security->get_api_token();

		if ( ! $token ) {
			return new WP_Error(
				'inboxy_not_connected',
				__( 'Connect the plugin to Inboxy first.', 'inboxy-for-woocommerce' )
			);
		}

		$api       = new Inboxy_API( $token );
		$widget_id = $api->get_widget_id();

		if ( is_wp_error( $widget_id ) ) {
			return $widget_id;
		}

		update_option( self::ID_OPTION, $widget_id, false );

		return $widget_id;
	}

	/**
	 * The cached widget id, or '' when we have never fetched one.
	 *
	 * @return string Widget id, or ''.
	 */
	public static function widget_id() {
		$id = get_option( self::ID_OPTION, '' );
		return is_string( $id ) ? $id : '';
	}

	/**
	 * Whether the widget should appear on the page currently being rendered.
	 *
	 * @return bool True when every condition to show it is met.
	 */
	public static function should_render() {
		if ( is_admin() ) {
			return false;
		}
		if ( ! Inboxy_Options::get( 'inboxy2_connected', false ) ) {
			return false;
		}

		$settings = self::settings();
		if ( ! $settings['enabled'] || '' === self::widget_id() ) {
			return false;
		}

		// Checkout first, and unconditionally: this is the setting a merchant
		// turns on to protect their payment step, so it has to beat the page
		// selection rather than combine with it.
		if ( $settings['hide_on_checkout'] && function_exists( 'is_checkout' ) && is_checkout() ) {
			return false;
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
	 * Every WooCommerce conditional is guarded with `function_exists`, because
	 * this runs on the front end where a fatal is a white screen on a live
	 * storefront, and a shop can be rendering a page WooCommerce is not
	 * involved in.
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

	/**
	 * The shopper details to hand the widget, if any.
	 *
	 * Only for a signed-in WooCommerce customer, and only when the merchant
	 * left identification on. A guest gets nothing: guessing at who an
	 * anonymous visitor is would be both wrong and, on a shared computer,
	 * a disclosure.
	 *
	 * Inboxy treats these as a prefill and not as an identity — they land in
	 * the same fields the pre-chat form writes and they never mark a visitor
	 * verified — because they travel through the shopper's own browser and are
	 * therefore no more trustworthy than anything the shopper could type.
	 *
	 * @return array Map with any of name/email/phone, or an empty array.
	 */
	private static function visitor() {
		$settings = self::settings();
		if ( ! $settings['identify_opt_in'] || ! is_user_logged_in() ) {
			return array();
		}

		$user = wp_get_current_user();
		if ( ! $user || 0 === $user->ID ) {
			return array();
		}

		$visitor = array();

		$name = trim( (string) get_user_meta( $user->ID, 'billing_first_name', true ) . ' ' . (string) get_user_meta( $user->ID, 'billing_last_name', true ) );
		if ( '' === $name ) {
			$name = (string) $user->display_name;
		}
		if ( '' !== $name ) {
			$visitor['name'] = $name;
		}

		if ( '' !== (string) $user->user_email ) {
			$visitor['email'] = (string) $user->user_email;
		}

		$phone = (string) get_user_meta( $user->ID, 'billing_phone', true );
		if ( '' !== $phone ) {
			$visitor['phone'] = $phone;
		}

		return $visitor;
	}

	/**
	 * The widget's UI language for this page view: `ar` or `en`.
	 *
	 * EC08-W9. The widget renders Arabic and right-to-left only when
	 * `window.inboxy.locale` is `ar`; nothing else sets it on WooCommerce, so
	 * every Arabic store got an English, left-to-right widget. The Salla/Zid
	 * loader reads `<html lang>`; here WordPress already knows the answer.
	 * `determine_locale()` (WP 5.0+) is the locale this request renders in,
	 * which multilingual plugins (WPML, Polylang, TranslatePress) filter per
	 * page, so an English page of a bilingual store stays English. Any `ar*`
	 * locale (ar, ary, ar_SA …) is Arabic; everything else falls back to
	 * English, the only other language the widget ships.
	 *
	 * @return string `ar` or `en`.
	 */
	public static function locale() {
		$wp_locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return 0 === strpos( strtolower( (string) $wp_locale ), 'ar' ) ? 'ar' : 'en';
	}

	/**
	 * Enqueue the loader, with its configuration inlined before it.
	 *
	 * Enqueued rather than printed into `wp_footer` by hand: WordPress owns
	 * script ordering, and a hand-printed tag is invisible to every plugin and
	 * every optimiser that reasons about the queue. `wp_add_inline_script` with
	 * `before` is what guarantees `window.inboxy` exists by the time the
	 * loader parses it, which is the loader's one hard requirement.
	 *
	 * `in_footer` and `async`: nothing above the fold depends on this, so it
	 * must never be on the critical path.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::should_render() ) {
			return;
		}

		$config = array(
			'widgetId' => self::widget_id(),
			'locale'   => self::locale(),
		);

		$visitor = self::visitor();
		if ( ! empty( $visitor ) ) {
			$config['visitor'] = $visitor;
		}

		// These flags are what make it safe to put a customer's own billing
		// name inside a <script> block: `<`, `>`, `&` and `'` come out as
		// escapes, so a name containing `</script>` cannot close it.
		$encoded = wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $encoded ) {
			return;
		}

		// The version is this plugin's, and `unversioned_src()` strips it back
		// out of the printed tag. That looks redundant and is not: a versioned
		// handle stays honest to every WordPress tool that reads the script
		// queue, while the tag itself stays exactly `<api>/widget.js` — which
		// is what the loader matches on to find its own API origin.
		wp_enqueue_script(
			self::HANDLE,
			self::LOADER_URL,
			array(),
			INBOXY_WC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);

		wp_add_inline_script( self::HANDLE, 'window.inboxy = ' . $encoded . ';', 'before' );
	}
}
