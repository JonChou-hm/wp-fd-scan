<?php
/**
 * Plugin Name: Darwin Form Handler for Pardot
 * Plugin URI: https://darwindigital.com/
 * Description: Send Contact Form 7 submissions straight to your Pardot Form Handler — files included.
 * Version: 1.1.1
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * Requires Plugins: contact-form-7
 * Author: Darwin Digital
 * Author URI: https://darwindigital.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: darwin-form-handler-for-pardot
 * Domain Path: /languages
 * Tested up to: 7.1
 *
 * @package DarwinCF7PardotIntegration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'CF7_PARDOT_VERSION', '1.1.1' );
define( 'CF7_PARDOT_PLUGIN_FILE', __FILE__ );

/**
 * Returns the current page locale, with WPML awareness.
 *
 * The determine_locale() function can return the admin's profile locale instead of the
 * page locale when a multilingual plugin like WPML is active. When WPML is
 * present we read ICL_LANGUAGE_CODE and resolve it to a full locale via the
 * wpml_active_languages filter so CF7's switch_to_locale() call always targets
 * the correct language.
 */
function cf7_pardot_get_current_locale() {
	if ( defined( 'ICL_LANGUAGE_CODE' ) && ICL_LANGUAGE_CODE && 'all' !== ICL_LANGUAGE_CODE ) {
		$languages = apply_filters( 'wpml_active_languages', array(), '' );
		if ( ! empty( $languages[ ICL_LANGUAGE_CODE ]['default_locale'] ) ) {
			return $languages[ ICL_LANGUAGE_CODE ]['default_locale'];
		}
	}
	// get_locale() honours the 'locale' filter (WPML, Polylang, etc.) without
	// applying the logged-in user's profile locale override that determine_locale() adds.
	return get_locale();
}

/**
 * Load the text domain for translation.
 */
function cf7_pardot_load_textdomain() {
	load_plugin_textdomain(
		'darwin-form-handler-for-pardot',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);

	$locale = cf7_pardot_get_current_locale();
	$mofile = plugin_dir_path( __FILE__ ) . 'languages/darwin-form-handler-for-pardot-' . $locale . '.mo';

	if ( ! file_exists( $mofile ) ) {
		if ( 'fr' === $locale || 0 === strpos( $locale, 'fr_' ) ) {
			$mofile = plugin_dir_path( __FILE__ ) . 'languages/darwin-form-handler-for-pardot-fr_FR.mo';
		} elseif ( 'de' === $locale || 0 === strpos( $locale, 'de_' ) ) {
			$mofile = plugin_dir_path( __FILE__ ) . 'languages/darwin-form-handler-for-pardot-de_DE.mo';
		} elseif ( 'zh' === $locale || 0 === strpos( $locale, 'zh_' ) ) {
			$mofile = plugin_dir_path( __FILE__ ) . 'languages/darwin-form-handler-for-pardot-zh_CN.mo';
		}
	}

	if ( file_exists( $mofile ) ) {
		unload_textdomain( 'darwin-form-handler-for-pardot' );
		load_textdomain( 'darwin-form-handler-for-pardot', $mofile, $locale );
	}
}
add_action( 'plugins_loaded', 'cf7_pardot_load_textdomain' );
add_action( 'init', 'cf7_pardot_load_textdomain' );
add_action( 'change_locale', 'cf7_pardot_load_textdomain' );

/**
 * Ensure plugin textdomain uses current locale when loaded by WordPress.
 *
 * @param string $locale Current locale.
 * @param string $domain Text domain.
 * @return string Filtered locale.
 */
function cf7_pardot_filter_plugin_locale( $locale, $domain = '' ) {
	if ( 'darwin-form-handler-for-pardot' === $domain ) {
		return cf7_pardot_get_current_locale();
	}
	return $locale;
}
add_filter( 'plugin_locale', 'cf7_pardot_filter_plugin_locale', 10, 2 );

/**
 * Override the locale filter for Contact Form 7.
 *
 * @return string Current locale.
 */
function cf7_pardot_fix_wpcf7_locale() {
	return cf7_pardot_get_current_locale();
}
add_filter( 'wpcf7_locale', 'cf7_pardot_fix_wpcf7_locale', 9999 );

/**
 * Check if Contact Form 7 plugin is active.
 *
 * @return bool True if active, false otherwise.
 */
function cf7_pardot_is_cf7_active() {
	if ( defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' ) ) {
		return true;
	}

	if ( ! function_exists( 'is_plugin_active' ) ) {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	return function_exists( 'is_plugin_active' ) && is_plugin_active( 'contact-form-7/wp-contact-form-7.php' );
}

/**
 * Display admin notice if Contact Form 7 is not active.
 */
function cf7_pardot_missing_cf7_notice() {
	if ( ! current_user_can( 'activate_plugins' ) || cf7_pardot_is_cf7_active() ) {
		return;
	}

	$install_url = admin_url( 'plugin-install.php?s=Contact+Form+7&tab=search&type=term' );
	?>
	<div class="notice notice-error">
		<p>
			<?php
			printf(
				wp_kses(
					/* translators: %s: URL to the Contact Form 7 plugin install/activate page */
					__( 'Darwin Form Handler for Pardot requires Contact Form 7 to be installed and active. Please <a href="%1$s">install or activate Contact Form 7</a>.', 'darwin-form-handler-for-pardot' ),
					array( 'a' => array( 'href' => array() ) )
				),
				esc_url( $install_url )
			);
			?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'cf7_pardot_missing_cf7_notice' );

require_once plugin_dir_path( __FILE__ ) . 'includes/setup.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/custom-field-cf7.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/submission.php';

register_activation_hook( __FILE__, 'cf7_pardot_activate' );
register_deactivation_hook( __FILE__, 'cf7_pardot_deactivate' );
