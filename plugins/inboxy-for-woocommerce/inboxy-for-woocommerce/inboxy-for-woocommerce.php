<?php
/**
 * Plugin Name: Inboxy for WooCommerce
 * Plugin URI: https://inboxy.chat/platform/ecommerce/woocommerce
 * Description: WhatsApp order confirmation, abandoned-cart recovery, OTP phone login and store sync for WooCommerce, powered by Inboxy.
 * Version: 2.1.5
 * Author: Code Link
 * Author URI: https://codelinkegy.com
 * Text Domain: inboxy-for-woocommerce
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 5.0
 * WC tested up to: 11.2
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * This plugin is the merge of two that shipped separately until 2026-09:
 * inboxy-woocommerce-connector (store sync, order confirmation, abandoned
 * carts) and inboxy-otp-login (WhatsApp phone login). Both needed the same
 * Inboxy account and the same API token, so asking a merchant to install two
 * plugins and paste the token twice was our history leaking onto them.
 *
 * `Requires Plugins:` needs WordPress 6.5, which is why the floor is 6.5 and
 * not the connector's old 5.8. Below 6.5 the header is ignored entirely and
 * the plugin would activate with WooCommerce absent.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * The two plugins this one replaces, by their `folder/file.php` basename.
 *
 * Both declare `Inboxy_API`, `Inboxy_Security`, `Inboxy_Admin`,
 * `Inboxy_Webhooks`, `Inboxy_Abandoned_Carts`, `Inboxy_Consent`,
 * `Inboxy_WooCommerce` and `Inboxy_OTP_Login` — the same names this plugin
 * declares, because this plugin IS them, merged.
 */
const INBOXY_WC_SUPERSEDED_PLUGINS = array(
	'inboxy-woocommerce-connector/inboxy-woocommerce-connector.php',
	'inboxy-otp-login/inboxy-otp-login.php',
);

/**
 * Which superseded plugins are active right now.
 *
 * Read from the active-plugins list rather than with `class_exists()`, because
 * the classes in question have the same names on both sides — `class_exists()`
 * would be true because of THIS plugin and tell us nothing.
 *
 * @return array Basenames of the superseded plugins that are active.
 */
function inboxy_wc_active_superseded_plugins() {
	/**
	 * WordPress' own filter over the active-plugins list. Applied rather than
	 * read raw so that a must-use plugin or a multisite override that hides or
	 * adds a plugin is respected here too.
	 *
	 * @since 2.0.0
	 *
	 * @param array $active_plugins Plugin basenames currently active.
	 */
	$active = (array) apply_filters( 'active_plugins', get_option( 'active_plugins', array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- "active_plugins" is a WordPress core hook, not one this plugin defines.

	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	return array_values( array_intersect( INBOXY_WC_SUPERSEDED_PLUGINS, $active ) );
}

/**
 * Explain a legacy-plugin conflict on the plugin management screens.
 */
function inboxy_wc_legacy_plugin_notice() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true )
		|| ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$active = inboxy_wc_active_superseded_plugins();
	if ( ! $active ) {
		return;
	}
	?>
	<div class="notice notice-error"><p><strong>Inboxy for WooCommerce</strong>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: comma-separated list of conflicting plugin folders. */
				_n(
					'is not running, because the plugin it replaces is still active: %s. Deactivate it and this one takes over — your settings and your connection carry across.',
					'is not running, because the plugins it replaces are still active: %s. Deactivate them and this one takes over — your settings and your connection carry across.',
					count( $active ),
					'inboxy-for-woocommerce'
				),
				implode( ', ', array_map( 'dirname', $active ) )
			)
		);
		?>
	</p></div>
	<?php
}

// Both generations declare the same PHP classes. Leave the existing plugin
// running until an administrator explicitly deactivates it at the proper scope.
if ( inboxy_wc_active_superseded_plugins() ) {
	add_action( 'admin_notices', 'inboxy_wc_legacy_plugin_notice' );
	add_action( 'network_admin_notices', 'inboxy_wc_legacy_plugin_notice' );
	return;
}

// Plugin constants.
define( 'INBOXY_WC_VERSION', '2.1.5' );
define( 'INBOXY_WC_DB_VERSION', '1.4.0' );
define( 'INBOXY_WC_PLUGIN_FILE', __FILE__ );
define( 'INBOXY_WC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'INBOXY_WC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
// Overridable from wp-config.php so a local test site (apps/wordpress-plugin/e2e)
// can point every call at a stub instead of production. Only someone who can
// edit wp-config.php can change it, and that person already owns the site.
if ( ! defined( 'INBOXY_API_URL' ) ) {
	define( 'INBOXY_API_URL', 'https://api.inboxy.chat' );
}

// The OTP module was a standalone plugin and reads these three. They point at
// this plugin now; the names are kept so the module code stays untouched.
define( 'INBOXY_OTP_VERSION', INBOXY_WC_VERSION );
define( 'INBOXY_OTP_PATH', INBOXY_WC_PLUGIN_DIR );
define( 'INBOXY_OTP_URL', INBOXY_WC_PLUGIN_URL );

// WooCommerce High Performance Order Storage. The code never reads an order
// from post meta, so this is a declaration of a fact, not a change of one —
// without it WooCommerce shows merchants an incompatibility warning.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
			// 2.1.4: abandoned carts and their consent box work on the block
			// Cart and Checkout too (Store API capture, Additional Checkout Fields).
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'cart_checkout_blocks',
				__FILE__,
				true
			);
		}
	}
);

require_once INBOXY_WC_PLUGIN_DIR . 'includes/class-inboxy-for-woocommerce.php';

/*
 * Lifecycle hooks are registered at file scope, not from the plugin class.
 *
 * WordPress activates a plugin by including this file and firing
 * `activate_<basename>` in the same request — a request in which
 * `plugins_loaded` has ALREADY fired, because the plugin was inactive when it
 * ran. Registering the activation hook from a `plugins_loaded` callback
 * therefore registered it after the only moment it could have fired, and the
 * activation callback never ran. Deactivation happened to work, because there
 * the plugin is loaded normally first. Both belong here, where they run on
 * include.
 */
register_activation_hook(
	__FILE__,
	static function () {
		inboxy_for_woocommerce()->activate();
	}
);
register_deactivation_hook(
	__FILE__,
	static function () {
		inboxy_for_woocommerce()->deactivate();
	}
);

/**
 * The plugin instance.
 *
 * @return Inboxy_For_WooCommerce
 */
function inboxy_for_woocommerce() {
	return Inboxy_For_WooCommerce::instance();
}

// Start the plugin.
add_action( 'plugins_loaded', 'inboxy_for_woocommerce' );
