<?php
/**
 * Lightweight mobile / tablet / desktop detection.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User-agent device detection + body classes for storefront styling.
 */
class WPEXT_Dealpulse_Device_Detect {

	/**
	 * Cache: is mobile.
	 *
	 * @var bool|null
	 */
	private static $is_mobile = null;

	/**
	 * Cache: is tablet.
	 *
	 * @var bool|null
	 */
	private static $is_tablet = null;

	/**
	 * Cache: is desktop.
	 *
	 * @var bool|null
	 */
	private static $is_desktop = null;

	/**
	 * Summary.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'body_class', array( __CLASS__, 'filter_body_class' ) );
	}

	/**
	 * Summary.
	 *
	 * @return bool
	 */
	public static function is_mobile() {
		self::detect();
		return (bool) self::$is_mobile;
	}

	/**
	 * Summary.
	 *
	 * @return bool
	 */
	public static function is_tablet() {
		self::detect();
		return (bool) self::$is_tablet;
	}

	/**
	 * Summary.
	 *
	 * @return bool
	 */
	public static function is_desktop() {
		self::detect();
		return (bool) self::$is_desktop;
	}

	/**
	 * Whether a storefront element should render on the current device.
	 *
	 * @param array<string, mixed> $config Element config with hide_mobile/tablet/desktop flags.
	 * @return bool
	 */
	public static function should_show_on_device( $config ) {
		if ( ! is_array( $config ) ) {
			return true;
		}

		if ( ! empty( $config['hide_mobile'] ) && self::is_mobile() ) {
			return false;
		}
		if ( ! empty( $config['hide_tablet'] ) && self::is_tablet() ) {
			return false;
		}
		if ( ! empty( $config['hide_desktop'] ) && self::is_desktop() ) {
			return false;
		}

		return true;
	}

	/**
	 * Summary.
	 *
	 * @param array<int, string> $classes Body classes.
	 * @return array<int, string>
	 */
	public static function filter_body_class( $classes ) {
		if ( is_admin() ) {
			return $classes;
		}

		if ( self::is_mobile() ) {
			$classes[] = 'wpext-dealpulse-is-mobile';
		}
		if ( self::is_tablet() ) {
			$classes[] = 'wpext-dealpulse-is-tablet';
		}
		if ( self::is_desktop() ) {
			$classes[] = 'wpext-dealpulse-is-desktop';
		}

		return $classes;
	}

	/**
	 * Summary.
	 *
	 * @return void
	 */
	private static function detect() {
		if ( null !== self::$is_mobile ) {
			return;
		}

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		self::$is_mobile  = false;
		self::$is_tablet  = false;
		self::$is_desktop = false;

		if ( self::match_agents( $user_agent, self::tablet_agents() ) ) {
			self::$is_tablet = true;
			return;
		}

		if ( self::match_agents( $user_agent, self::mobile_agents() ) ) {
			self::$is_mobile = true;
			return;
		}

		self::$is_desktop = true;
	}

	/**
	 * Summary.
	 *
	 * @param string             $user_agent UA string.
	 * @param array<int, string> $agents     Needle substrings.
	 * @return bool
	 */
	private static function match_agents( $user_agent, $agents ) {
		if ( '' === $user_agent ) {
			return false;
		}

		foreach ( $agents as $agent ) {
			if ( false !== stripos( $user_agent, $agent ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Summary.
	 *
	 * @return array<int, string>
	 */
	private static function tablet_agents() {
		return array(
			'iPad',
			'Kindle',
			'Silk',
			'PlayBook',
			'Tablet',
			'Xoom',
			'Galaxy Tab',
			'Nexus 7',
			'Nexus 10',
			'SM-T',
			'Shield Tablet',
			'HP Slate',
		);
	}

	/**
	 * Summary.
	 *
	 * @return array<int, string>
	 */
	private static function mobile_agents() {
		return array(
			'Mobile',
			'Android',
			'iPhone',
			'iPod',
			'Windows Phone',
			'IEMobile',
			'BlackBerry',
			'Opera Mini',
			'Opera Mobi',
			'webOS',
			'Symbian',
			'UCWEB',
			'Mobi',
			'Phone',
		);
	}
}
