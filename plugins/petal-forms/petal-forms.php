<?php
/**
 * Plugin Name:       Petal Forms
 * Description:       A fast, no-upsell drag-and-drop form builder. Unlimited forms, unlimited fields (including Phone & Date), unlimited entries — free.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Satbir Gandhi
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       petal-forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

/**
 * If the sibling plugin (free or premium) already initialized Freemius,
 * just point it at this file instead of bootstrapping everything a second
 * time — this is what lets Freemius auto-deactivate whichever version
 * shouldn't be active when both are installed side by side (e.g. right
 * after a purchase, before the old one is removed).
 */
if ( function_exists( 'petalforms_fs' ) ) {
	petalforms_fs()->set_basename( true, __FILE__ );
} else {

	define( 'PETALFORMS_VERSION', '1.1.1' );
	define( 'PETALFORMS_PLUGIN_FILE', __FILE__ );
	define( 'PETALFORMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
	define( 'PETALFORMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
	define( 'PETALFORMS_DB_VERSION', '1.0' );

	// Freemius must load before everything else — see the setup notes at
	// the top of includes/class-petalforms-freemius.php for what's still
	// needed before licensing actually works.
	if ( ! function_exists( 'petalforms_fs' ) ) {
		require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-freemius.php';
	}

	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-db.php';
	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-fields.php';
	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-mailer.php';
	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-render.php';
	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-public.php';
	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-entries-list-table.php';
	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-admin.php';
	require_once PETALFORMS_PLUGIN_DIR . 'includes/class-petalforms-review.php';

	register_activation_hook( __FILE__, array( 'PetalForms_DB', 'activate' ) );
	register_deactivation_hook( __FILE__, array( 'PetalForms_DB', 'deactivate' ) );

	/**
	 * Boot the plugin. Translations load automatically via WordPress.org's
	 * own translation API for hosted plugins — no load_plugin_textdomain()
	 * call needed since WP 4.6.
	 */
	function petalforms_init() {
		PetalForms_Public::instance();
		PetalForms_Review::init();

		if ( is_admin() ) {
			PetalForms_Admin::instance();
		}
	}
	add_action( 'plugins_loaded', 'petalforms_init' );

	/**
	 * Keep the DB schema current on upgrades (mirrors activation, safe to re-run).
	 */
	function petalforms_maybe_upgrade() {
		if ( get_option( 'petalforms_db_version' ) !== PETALFORMS_DB_VERSION ) {
			PetalForms_DB::activate();
		}
	}
	add_action( 'plugins_loaded', 'petalforms_maybe_upgrade', 5 );
}
