<?php
/**
 * Plugin Name:       AjaxPress
 * Plugin URI:        https://arraystory.com/ajaxpress
 * Description:       Instant page loads with zero reload. AJAX navigation, persistent audio/video players, and prefetch. Only 14KB frontend footprint. Perfect for radio, podcast, and media sites.
 * Version:           2.4.3
 * Requires at least: 5.3
 * Requires PHP:      7.1
 * Author:            ArrayStory
 * Author URI:        https://arraystory.com/
 * License:           GPLv3
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       ajaxpress
 *
 * @package           AjaxPress
 **/

// Exit if access directly.
defined(  'ABSPATH' ) || die( 'Uhu, we don\'t do this here' );

if ( defined('AJAXPRESS') ) {
	return;
}

// Define file constants.
define( 'AJAXPRESS', __FILE__ );
define( 'AJAXPRESS_VERSION', '2.4.3' );

// The extension API AjaxPress Pro builds on (window.AjaxPress, the
// ajaxpress_* settings hooks). Pro switches itself on when this exists, so
// it never depends on comparing version numbers.
define( 'AJAXPRESS_API_VERSION', '1' );

// PackEdge config. Public keys are product identifiers, not secrets, so they
// are safe to ship in client-side JS. Overridable via wp-config.
//
// The free plugin reports installs, deactivations and feedback under its own
// product, AjaxPress.
if ( ! defined( 'AJAXPRESS_PACKEDGE_PUBLIC_KEY' ) ) {
	define( 'AJAXPRESS_PACKEDGE_PUBLIC_KEY', 'pk_cU4VBu3jiriCuf2h3kr2521Q' );
}
// Licenses, plans and checkout belong to AjaxPress Pro. Used by the bundled
// License screen for sites without AjaxPress Pro; removed in 3.0.
if ( ! defined( 'AJAXPRESS_PACKEDGE_LICENSE_KEY' ) ) {
	define( 'AJAXPRESS_PACKEDGE_LICENSE_KEY', 'pk_JYL59aQIO3rlS4gEp4dh0Yiv' );
}
if ( ! defined( 'AJAXPRESS_PACKEDGE_API' ) ) {
	define( 'AJAXPRESS_PACKEDGE_API', 'https://api.packedge.dev' );
}
if ( ! defined( 'AJAXPRESS_PACKEDGE_SLUG' ) ) {
	define( 'AJAXPRESS_PACKEDGE_SLUG', 'ajaxpress' );
}

// Require the boot loader.
require_once __DIR__ . '/includes/class-boot.php';

// PackEdge SDK - shows the standard deactivation-feedback modal on plugins.php
// (assets/js/packedge.js). Replaces the plugin's old custom modal.
require_once __DIR__ . '/includes/packedge/Client.php';
packedge( AJAXPRESS_PACKEDGE_PUBLIC_KEY, AJAXPRESS )->useDeactivationFeedback();

/**
 * Fire-and-forget lifecycle event to PackEdge (install/uninstall counts).
 * Carries the site host and the plugin/WP/PHP versions. Sent only when the
 * admin has allowed diagnostics; otherwise nothing leaves the site.
 * Non-blocking; never affects activation.
 *
 * @param string $event      Event name (e.g. product.installed).
 * @param array  $properties Optional extra properties.
 * @return void
 */
if ( ! function_exists( 'ajaxpress_packedge_event' ) ) {
	function ajaxpress_packedge_event( $event, $properties = array() ) {
		if ( 'allowed' !== get_option( 'ajaxpress_diagnostic_permission', '' ) ) {
			return;
		}

		wp_remote_post(
			AJAXPRESS_PACKEDGE_API . '/public/v1/event',
			array(
				'timeout'  => 4,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'public_key' => AJAXPRESS_PACKEDGE_PUBLIC_KEY,
						'event'      => $event,
						'slug'       => AJAXPRESS_PACKEDGE_SLUG,
						'site'       => wp_parse_url( home_url(), PHP_URL_HOST ),
						'properties' => array_merge(
							array(
								'version'     => AJAXPRESS_VERSION,
								'wp_version'  => get_bloginfo( 'version' ),
								'php_version' => phpversion(),
							),
							(array) $properties
						),
					)
				),
			)
		);
	}
}

/**
 * Plugin activation hook.
 * Reset diagnostic permission on activation.
 *
 * @return void
 */
if ( ! function_exists( 'ajaxpress_plugin_activation' ) ) {
	function ajaxpress_plugin_activation() {
		// Ask for diagnostics consent again on every activation. The install is
		// counted once the admin allows it (see the diagnostic-permission route).
		delete_option( 'ajaxpress_diagnostic_permission' );

		// Reset tour state for all users on activation.
		delete_metadata( 'user', 0, 'ajaxpress_tour_completed', '', true );
		delete_metadata( 'user', 0, 'ajaxpress_tour_mode', '', true );
		delete_metadata( 'user', 0, 'ajaxpress_tour_dismissed_at', '', true );
	}
}
register_activation_hook( AJAXPRESS, 'ajaxpress_plugin_activation' );

/**
 * Plugin deactivation hook - lifecycle uninstall count, sent only when
 * diagnostics are allowed. The PackEdge deactivation modal handles the
 * optional reason, which the admin chooses to submit.
 *
 * @return void
 */
if ( ! function_exists( 'ajaxpress_plugin_deactivation' ) ) {
	function ajaxpress_plugin_deactivation() {
		// The SDK deactivation modal appends ?packedge_dm=1 and sends its own
		// (richer) uninstalled event; skip here to avoid double-counting.
		if ( isset( $_REQUEST['packedge_dm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only marker, not a state change.
			return;
		}
		ajaxpress_packedge_event( 'product.uninstalled' );
	}
}
register_deactivation_hook( AJAXPRESS, 'ajaxpress_plugin_deactivation' );
