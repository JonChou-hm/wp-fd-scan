<?php
/**
 * Plugin Name:       Tillbon - Barcode Till for WooCommerce
 * Plugin URI:        https://counterpos.app
 * Description:       Barcode scanner till for WooCommerce. Scan products at the counter and record the sale as an order, so stock stays correct. Works with scanners that send no Enter key, with AZERTY and QWERTZ keyboards, and with multilingual shops.
 * Version:           0.16.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Pieter Vroman
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tillbon
 * WC requires at least: 7.0
 * WC tested up to:   11.1
 * Requires Plugins:  woocommerce
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

// Tillbon is the new name of Counter POS. If the old plugin is still active,
// loading this one as well would declare everything twice and take the site
// down, so step aside and say what to do.
if ( defined( 'COUNTERPOS_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Tillbon is the new name of Counter POS. Deactivate and delete the old Counter POS plugin, then activate Tillbon again. Your settings, sales and stocktakes are kept.', 'tillbon' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'COUNTERPOS_VERSION', '0.16.0' );
define( 'COUNTERPOS_FILE', __FILE__ );
define( 'COUNTERPOS_DIR', plugin_dir_path( __FILE__ ) );
define( 'COUNTERPOS_URL', plugin_dir_url( __FILE__ ) );

/**
 * Updates outside wordpress.org.
 *
 * Shops that got this plugin as a zip from counterpos.app receive fixes
 * through a small updater that lives in a file of its own. The build for the
 * wordpress.org directory leaves that file out, because a plugin in the
 * directory is updated by WordPress.org and must not contact anyone else.
 */
if ( file_exists( COUNTERPOS_DIR . 'includes/counterpos-self-update.php' ) ) {
	require_once COUNTERPOS_DIR . 'includes/counterpos-self-update.php';
}

/**
 * Tell WooCommerce we are fine with High Performance Order Storage.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', COUNTERPOS_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', 'counterpos_boot' );
add_action( 'init', 'counterpos_textdomain', 0 );

/**
 * Register the bundled translations.
 *
 * This belongs on init, not on plugins_loaded: WordPress refuses a textdomain
 * that is loaded before the locale is settled.
 *
 * WordPress asks for the exact locale and nothing else, so a shop in Belgium
 * (nl_BE) gets no Dutch from a plugin that ships nl_NL, and an Austrian one
 * (de_AT) no German from de_DE. Rather than ship near-identical copies, fall
 * back to any translation for the same language.
 */
function counterpos_textdomain() {
	$pad = dirname( plugin_basename( COUNTERPOS_FILE ) ) . '/languages';

	if ( load_plugin_textdomain( 'tillbon', false, $pad ) ) {
		return;
	}

	if ( ! function_exists( 'glob' ) ) {
		return;
	}

	$locale = determine_locale();
	$taal   = substr( $locale, 0, 2 );
	if ( strlen( $taal ) < 2 ) {
		return;
	}

	foreach ( (array) glob( COUNTERPOS_DIR . 'languages/tillbon-' . $taal . '*.mo' ) as $bestand ) {
		if ( load_textdomain( 'tillbon', $bestand, $locale ) ) {
			return;
		}
	}
}

/**
 * Load the plugin once WooCommerce is known to be there.
 */
function counterpos_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>';
				esc_html_e( 'Tillbon needs WooCommerce to be installed and active.', 'tillbon' );
				echo '</p></div>';
			}
		);
		return;
	}

	require_once COUNTERPOS_DIR . 'includes/class-counterpos-settings.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-lookup.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-order.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-rest.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-receipt.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-catalogue.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-shift.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-shift-page.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-parked.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-report-mail.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-scanner-page.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-reports.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-reports-page.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-help.php';
	require_once COUNTERPOS_DIR . 'includes/class-counterpos-admin.php';


	CounterPOS_Settings::init();
	CounterPOS_REST::init();
	CounterPOS_Receipt::init();
	CounterPOS_Admin::init();
	CounterPOS_Shift_Page::init();
	CounterPOS_Report_Mail::init();
	CounterPOS_Scanner_Page::init();
	CounterPOS_Reports_Page::init();
	CounterPOS_Help::init();

	// Catches the case where the plugin was updated rather than activated.
	counterpos_install();

	/**
	 * Everything of ours is loaded and wired up.
	 *
	 * This is where the Pro add-on hooks in. It is fired late on purpose, so an
	 * add-on can count on every class and setting below being available.
	 */
	do_action( 'counterpos_loaded' );
}

/**
 * Create or update our own tables.
 */
function counterpos_install() {
	if ( '4' === get_option( 'counterpos_db_version' ) ) {
		return;
	}

	require_once COUNTERPOS_DIR . 'includes/class-counterpos-shift.php';
	CounterPOS_Shift::install();

	update_option( 'counterpos_db_version', '4' );
}

register_activation_hook( COUNTERPOS_FILE, 'counterpos_activate' );

/**
 * Create our tables on activation.
 */
function counterpos_activate() {
	counterpos_install();
}

/**
 * Who may operate the till.
 *
 * @return bool
 */
function counterpos_can_use() {
	/**
	 * Filter who is allowed to use the till.
	 *
	 * @param bool $allowed Whether the current user may use the till.
	 */
	return (bool) apply_filters( 'counterpos_can_use', current_user_can( 'manage_woocommerce' ) );
}

/**
 * Whether the paid add-on is installed and licensed.
 *
 * This plugin carries none of that code: the extras live in a separate
 * plugin, which answers this filter for itself. Without it the answer is no,
 * and the till works exactly as it always did.
 *
 * @return bool
 */
function counterpos_is_pro() {
	/**
	 * Filter whether the paid extras are available.
	 *
	 * @param bool $pro Whether Pro is on.
	 */
	return (bool) apply_filters( 'counterpos_is_pro', false );
}
