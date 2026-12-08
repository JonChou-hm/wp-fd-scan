<?php
/**
 * Plugin singleton bootstrap.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Plugin
 */
class Kinedio_Plugin {

	/**
	 * Instance.
	 *
	 * @var Kinedio_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Kinedio_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	public function init() {
		Kinedio_Secrets::maybe_upgrade_stored_api_key();

		add_action( 'init', array( $this, 'load_textdomain' ), 0 );

		Kinedio_Diagnostics_Store::maybe_install();
		Kinedio_Diagnostics_Store::maybe_schedule_cron();
		add_action( Kinedio_Diagnostics_Store::CRON_HOOK, array( 'Kinedio_Diagnostics_Store', 'run_scheduled_purge' ) );

		Kinedio_Availability::init();
		Kinedio_Privacy::init();

		if ( is_admin() ) {
			Kinedio_Admin::instance()->init();
		}

		Kinedio_Frontend::instance()->init();

		Kinedio_Block::instance()->init();
	}

	/**
	 * Load plugin translations from the bundled languages directory.
	 *
	 * This plugin ships its own translation files (e.g. it_IT) inside /languages, not only the
	 * translate.wordpress.org packs. Loading them explicitly on `init` priority 0 makes the bundled
	 * locale files load reliably and avoids the WP 6.7+ "translation loading triggered too early"
	 * notice. Plugin Check flags load_plugin_textdomain() because for wordpress.org-hosted packs
	 * just-in-time loading is enough, but bundled locale files still benefit from an explicit,
	 * correctly-timed load path.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Plugin ships bundled translations in /languages; explicit load on init priority 0 loads them reliably and avoids the WP 6.7+ early-loading notice. Plugin Check flags this for wordpress.org-hosted packs, but bundled locale files still need an explicit, correctly-timed load path.
		load_plugin_textdomain(
			'kinedio-personal-shopper',
			false,
			dirname( plugin_basename( KINEDIO_PLUGIN_FILE ) ) . '/languages'
		);
	}
}
