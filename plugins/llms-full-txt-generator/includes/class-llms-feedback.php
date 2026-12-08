<?php
/**
 * Acowebs Feedback API integration: bootstrap and plugin identity.
 *
 * Loads the two components (deactivation feedback and newsletter opt-in) and
 * holds the values both of them send to the API.
 *
 * @package LLMS_Full_TXT_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feedback integration bootstrap.
 */
class LLMS_Feedback {

	/** Plugin name sent to the API and shown in the modal and notice. */
	const PLUGIN_NAME = 'LLMS Full TXT Generator';

	/** Prefix used in element ids, AJAX actions and script handles. */
	const PREFIX = 'llms';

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

		require_once LLMS_PLUGIN_DIR . 'includes/class-acowebs-feedback-client.php';
		require_once LLMS_PLUGIN_DIR . 'includes/class-llms-deactivation-feedback.php';
		require_once LLMS_PLUGIN_DIR . 'includes/class-llms-newsletter-optin.php';

		new LLMS_Deactivation_Feedback();
		new LLMS_Newsletter_Optin();
	}

	/**
	 * Deactivation: forget the newsletter answer for every user, so the notice shows again after reactivation.
	 */
	public static function deactivate() {
		delete_metadata( 'user', 0, 'llms_newsletter_optin_done', '', true );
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
	 * Edition. This is a free plugin.
	 *
	 * @return string
	 */
	public static function edition() {
		return 'free';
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
			'plugin_slug'    => dirname( plugin_basename( LLMS_PLUGIN_FILE ) ),
			'plugin_version' => LLMS_PLUGIN_VERSION,
		);
	}

	/**
	 * Register the shared UI kit stylesheet (another Acowebs plugin may already have).
	 */
	public static function register_ui_style() {
		if ( ! wp_style_is( self::UI_HANDLE, 'registered' ) ) {
			wp_register_style(
				self::UI_HANDLE,
				LLMS_PLUGIN_URL . 'assets/css/acowebs-feedback-ui.css',
				array(),
				self::UI_VERSION
			);
		}
	}

	/**
	 * Render a view from includes/views/.
	 *
	 * @param string $view Template name without extension.
	 * @param array  $vars Variables made available to the template.
	 */
	public static function view( $view, array $vars = array() ) {
		$file = LLMS_PLUGIN_DIR . 'includes/views/' . $view . '.php';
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
