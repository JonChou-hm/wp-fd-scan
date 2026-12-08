<?php
/**
 * Acowebs Feedback API integration: bootstrap and plugin identity.
 *
 * Self-contained component: loads the deactivation feedback modal and the
 * newsletter opt-in notice, and holds the values both send to the API.
 *
 * @package ACOQVW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feedback integration bootstrap.
 */
class ACOQVW_Feedback {

	/** Canonical plugin name sent to the API. Free and Pro must send the same string. */
	const PLUGIN_NAME = 'Quick View for WooCommerce';

	/** Prefix used in element ids, AJAX actions and script handles. */
	const PREFIX = 'acoqvw';

	/** Shared UI kit style handle and version. */
	const UI_HANDLE  = 'acowebs-feedback-ui';
	const UI_VERSION = '1.0.0';

	/**
	 * Load the components (admin only; AJAX requests count as admin).
	 */
	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}

		require_once self::dir() . 'class-acowebs-feedback-client.php';
		require_once self::dir() . 'class-acoqvw-deactivation-feedback.php';
		require_once self::dir() . 'class-acoqvw-newsletter-optin.php';

		new ACOQVW_Deactivation_Feedback();
		new ACOQVW_Newsletter_Optin();
	}

	/**
	 * Component directory path, with a trailing slash.
	 *
	 * @return string
	 */
	public static function dir() {
		return plugin_dir_path( __FILE__ );
	}

	/**
	 * Component directory URL, with a trailing slash.
	 *
	 * @return string
	 */
	public static function url() {
		return plugin_dir_url( __FILE__ );
	}

	/**
	 * Name shown to the user in the modal and notice.
	 *
	 * @return string
	 */
	public static function display_name() {
		return self::PLUGIN_NAME;
	}

	/**
	 * Edition, detected at runtime so a Pro build sharing this code reports "pro".
	 *
	 * @return string
	 */
	public static function edition() {
		return ( defined( 'ACOQVW_PLUGIN_TYPE' ) && 'pro' === ACOQVW_PLUGIN_TYPE ) ? 'pro' : 'free';
	}

	/**
	 * Plugin fields sent with every request.
	 *
	 * @return array
	 */
	public static function plugin_fields() {
		return array(
			'plugin'         => self::PLUGIN_NAME,
			'edition'        => self::edition(),
			'plugin_slug'    => dirname( plugin_basename( ACOQVW_FILE ) ),
			'plugin_version' => ACOQVW_VERSION,
		);
	}

	/**
	 * Register the shared UI kit stylesheet (another Acowebs plugin may already have).
	 */
	public static function register_ui_style() {
		if ( ! wp_style_is( self::UI_HANDLE, 'registered' ) ) {
			wp_register_style(
				self::UI_HANDLE,
				self::url() . 'assets/css/acowebs-feedback-ui.css',
				array(),
				self::UI_VERSION
			);
		}
	}

	/**
	 * Render a view from views/.
	 *
	 * @param string $view Template name without extension.
	 * @param array  $vars Variables made available to the template.
	 */
	public static function view( $view, array $vars = array() ) {
		$file = self::dir() . 'views/' . $view . '.php';
		if ( file_exists( $file ) ) {
			extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include $file;
		}
	}

	/**
	 * Trim a string to a maximum length (multibyte safe).
	 *
	 * @param string $value String.
	 * @param int    $max   Maximum characters.
	 * @return string
	 */
	public static function clip( $value, $max ) {
		$value = (string) $value;
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}
}
