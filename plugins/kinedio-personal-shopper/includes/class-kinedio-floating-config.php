<?php
/**
 * Floating chatbot configuration (enabled flag, customizable copy, visibility rules).
 *
 * The floating chat is rendered globally from wp_footer when the merchant enables it from
 * the admin: it does NOT depend on the [kinedio_chat] shortcode anymore.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Floating_Config
 */
class Kinedio_Floating_Config {

	const OPTION_ENABLED          = 'kinedio_floating_enabled';
	const OPTION_TITLE            = 'kinedio_floating_title';
	const OPTION_BUTTON_TEXT      = 'kinedio_floating_button_text';
	const OPTION_PLACEHOLDER      = 'kinedio_floating_placeholder';
	const OPTION_WELCOME_MESSAGE  = 'kinedio_floating_welcome_message';
	const OPTION_VISIBILITY_PAGES = 'kinedio_floating_visibility_pages';
	const OPTION_INCLUDED_IDS     = 'kinedio_floating_included_ids';
	const OPTION_EXCLUDED_IDS     = 'kinedio_floating_excluded_ids';
	const OPTION_DEVICE           = 'kinedio_floating_device';
	const OPTION_USERS            = 'kinedio_floating_users';
	const OPTION_HIDE_CHECKOUT    = 'kinedio_floating_hide_on_checkout';

	/**
	 * Allowed values for each enum-like option.
	 *
	 * @param string $which visibility_pages|device|users.
	 * @return string[]
	 */
	public static function allowed_values( $which ) {
		switch ( $which ) {
			case 'visibility_pages':
				return array( 'everywhere', 'shop_only', 'product_only', 'include_ids', 'exclude_ids' );
			case 'device':
				return array( 'all', 'desktop', 'mobile' );
			case 'users':
				return array( 'all', 'logged_in', 'guests' );
			default:
				return array();
		}
	}

	/**
	 * Recommended defaults (off by default to avoid surprising existing installs).
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'enabled'          => false,
			'title'            => '',
			'button_text'      => '',
			'placeholder'      => '',
			'welcome_message'  => '',
			'visibility_pages' => 'everywhere',
			'included_ids'     => '',
			'excluded_ids'     => '',
			'device'           => 'all',
			'users'            => 'all',
			'hide_on_checkout' => true,
		);
	}

	/**
	 * Current configuration with sanitized values.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_all() {
		$d = self::defaults();
		return array(
			'enabled'          => (bool) get_option( self::OPTION_ENABLED, $d['enabled'] ),
			'title'            => sanitize_text_field( (string) get_option( self::OPTION_TITLE, $d['title'] ) ),
			'button_text'      => sanitize_text_field( (string) get_option( self::OPTION_BUTTON_TEXT, $d['button_text'] ) ),
			'placeholder'      => sanitize_text_field( (string) get_option( self::OPTION_PLACEHOLDER, $d['placeholder'] ) ),
			'welcome_message'  => sanitize_textarea_field( (string) get_option( self::OPTION_WELCOME_MESSAGE, $d['welcome_message'] ) ),
			'visibility_pages' => self::sanitize_enum( 'visibility_pages', get_option( self::OPTION_VISIBILITY_PAGES, $d['visibility_pages'] ) ),
			'included_ids'     => self::sanitize_included_ids( get_option( self::OPTION_INCLUDED_IDS, $d['included_ids'] ) ),
			'excluded_ids'     => self::sanitize_excluded_ids( get_option( self::OPTION_EXCLUDED_IDS, $d['excluded_ids'] ) ),
			'device'           => self::sanitize_enum( 'device', get_option( self::OPTION_DEVICE, $d['device'] ) ),
			'users'            => self::sanitize_enum( 'users', get_option( self::OPTION_USERS, $d['users'] ) ),
			'hide_on_checkout' => (bool) get_option( self::OPTION_HIDE_CHECKOUT, $d['hide_on_checkout'] ),
		);
	}

	/**
	 * Enforce one of the allowed values for an enum-like option.
	 *
	 * @param string $which visibility_pages|device|users.
	 * @param mixed  $raw   Raw value.
	 * @return string
	 */
	public static function sanitize_enum( $which, $raw ) {
		$ok = self::allowed_values( $which );
		$s  = is_string( $raw ) ? sanitize_key( $raw ) : '';
		if ( in_array( $s, $ok, true ) ) {
			return $s;
		}
		$defaults = self::defaults();
		return isset( $defaults[ $which ] ) ? (string) $defaults[ $which ] : ( $ok[0] ?? '' );
	}

	/**
	 * Sanitize callback for the visibility_pages register_setting() entry.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_option_visibility_pages( $raw ) {
		return self::sanitize_enum( 'visibility_pages', $raw );
	}

	/**
	 * Sanitize callback for the device register_setting() entry.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_option_device( $raw ) {
		return self::sanitize_enum( 'device', $raw );
	}

	/**
	 * Sanitize callback for the users register_setting() entry.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_option_users( $raw ) {
		return self::sanitize_enum( 'users', $raw );
	}

	/**
	 * Normalize a comma-separated page/post ID list to a canonical "12, 45, 89" string.
	 *
	 * @param mixed $raw Comma-separated list (or array).
	 * @return string
	 */
	public static function sanitize_id_csv( $raw ) {
		if ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			$parts = preg_split( '/[\s,]+/', (string) $raw );
		}
		$ids = array();
		if ( is_array( $parts ) ) {
			foreach ( $parts as $part ) {
				$n = absint( $part );
				if ( $n > 0 ) {
					$ids[] = $n;
				}
			}
		}
		$ids = array_values( array_unique( $ids ) );
		return implode( ', ', $ids );
	}

	/**
	 * Sanitize callback for the excluded page/post IDs register_setting() entry.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_excluded_ids( $raw ) {
		return self::sanitize_id_csv( $raw );
	}

	/**
	 * Sanitize callback for the included page/post IDs register_setting() entry.
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	public static function sanitize_included_ids( $raw ) {
		return self::sanitize_id_csv( $raw );
	}

	/**
	 * Parsed page/post IDs from a stored CSV option (as int[]).
	 *
	 * @param string $option_name Option key.
	 * @return int[]
	 */
	private static function id_csv_option_to_array( $option_name ) {
		$csv = self::sanitize_id_csv( get_option( $option_name, '' ) );
		if ( '' === $csv ) {
			return array();
		}
		$parts = preg_split( '/[\s,]+/', $csv );
		$out   = array();
		if ( is_array( $parts ) ) {
			foreach ( $parts as $p ) {
				$n = absint( $p );
				if ( $n > 0 ) {
					$out[] = $n;
				}
			}
		}
		return $out;
	}

	/**
	 * Parsed included IDs (as int[]).
	 *
	 * @return int[]
	 */
	public static function included_ids_array() {
		return self::id_csv_option_to_array( self::OPTION_INCLUDED_IDS );
	}

	/**
	 * Parsed excluded IDs (as int[]).
	 *
	 * @return int[]
	 */
	public static function excluded_ids_array() {
		return self::id_csv_option_to_array( self::OPTION_EXCLUDED_IDS );
	}

	/**
	 * Should the floating chat be rendered on the current frontend request?
	 *
	 * Filterable via kinedio_floating_is_visible so themes/plugins can refine the rules.
	 *
	 * @return bool
	 */
	public static function is_visible_on_current_request() {
		$visible = self::compute_visibility();
		/**
		 * Override the floating chat visibility decision.
		 *
		 * @param bool $visible Default decision (true = render).
		 */
		return (bool) apply_filters( 'kinedio_floating_is_visible', $visible );
	}

	/**
	 * Raw visibility computation (no filter).
	 *
	 * @return bool
	 */
	private static function compute_visibility() {
		if ( is_admin() ) {
			return false;
		}
		if ( wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return false;
		}
		if ( function_exists( 'is_embed' ) && is_embed() ) {
			return false;
		}
		if ( function_exists( 'is_robots' ) && is_robots() ) {
			return false;
		}
		if ( function_exists( 'is_favicon' ) && is_favicon() ) {
			return false;
		}

		if ( ! (bool) get_option( self::OPTION_ENABLED, false ) ) {
			return false;
		}

		Kinedio_Frontend_Options::prime_caches();

		$cfg = self::get_all();

		if ( ! self::passes_user_rule( $cfg['users'] ) ) {
			return false;
		}
		if ( ! self::passes_device_rule( $cfg['device'] ) ) {
			return false;
		}
		if ( ! empty( $cfg['hide_on_checkout'] ) && self::is_cart_or_checkout() ) {
			return false;
		}
		if ( ! self::passes_pages_rule( $cfg['visibility_pages'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether the configured "visitors" rule matches the current user.
	 *
	 * @param string $users all|logged_in|guests.
	 * @return bool
	 */
	private static function passes_user_rule( $users ) {
		if ( 'logged_in' === $users ) {
			return is_user_logged_in();
		}
		if ( 'guests' === $users ) {
			return ! is_user_logged_in();
		}
		return true;
	}

	/**
	 * Whether the configured "device" rule matches the current request.
	 *
	 * @param string $device all|desktop|mobile.
	 * @return bool
	 */
	private static function passes_device_rule( $device ) {
		if ( 'mobile' === $device ) {
			return function_exists( 'wp_is_mobile' ) ? wp_is_mobile() : false;
		}
		if ( 'desktop' === $device ) {
			return function_exists( 'wp_is_mobile' ) ? ! wp_is_mobile() : true;
		}
		return true;
	}

	/**
	 * Whether the configured "pages" rule matches the current request.
	 *
	 * @param string $pages everywhere|shop_only|product_only|include_ids|exclude_ids.
	 * @return bool
	 */
	private static function passes_pages_rule( $pages ) {
		if ( 'shop_only' === $pages ) {
			return self::is_shop_context();
		}
		if ( 'product_only' === $pages ) {
			return function_exists( 'is_product' ) && is_product();
		}
		if ( 'include_ids' === $pages ) {
			$allowed = self::included_ids_array();
			if ( empty( $allowed ) ) {
				return false;
			}
			$qid = (int) ( function_exists( 'get_queried_object_id' ) ? get_queried_object_id() : 0 );
			return in_array( $qid, $allowed, true );
		}
		if ( 'exclude_ids' === $pages ) {
			$qid = (int) ( function_exists( 'get_queried_object_id' ) ? get_queried_object_id() : 0 );
			return ! in_array( $qid, self::excluded_ids_array(), true );
		}
		return true;
	}

	/**
	 * Cart or checkout (WooCommerce-aware).
	 *
	 * @return bool
	 */
	private static function is_cart_or_checkout() {
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		return false;
	}

	/**
	 * WooCommerce shop context: shop archive, product category/tag, product single.
	 *
	 * @return bool
	 */
	private static function is_shop_context() {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return true;
		}
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			return true;
		}
		if ( function_exists( 'is_product_tag' ) && is_product_tag() ) {
			return true;
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			return true;
		}
		return false;
	}
}
