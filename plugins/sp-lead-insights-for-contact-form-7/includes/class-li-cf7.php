<?php
/**
 * Bootstrap class — registered at plugins_loaded.
 * Orchestrates DB version check and CF7 hook registration.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Li_CF7
 *
 * Singleton. Instantiated via add_action('plugins_loaded', array('Li_CF7', 'get_instance')).
 * All future hook registrations (Phase 2+) belong in __construct().
 */
class Li_CF7 {

	/**
	 * Singleton instance.
	 *
	 * @var Li_CF7|null
	 */
	private static $instance = null;

	/**
	 * Get or create the singleton instance.
	 * Also runs the DB version upgrade check on every load.
	 *
	 * @return Li_CF7
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		// DB upgrade gate: runs on every plugins_loaded until stored version matches.
		// This catches auto-updates and manual file replacements that bypass the
		// activation hook.
		if ( (int) get_option( 'li_cf7_db_version', 0 ) !== LI_CF7_DB_VERSION ) {
			Li_CF7_DB::install();
		}

		return self::$instance;
	}

	/**
	 * Constructor. Private — use get_instance().
	 * Registers CF7-dependent hooks only when CF7 is active.
	 */
	private function __construct() {
		// Soft dependency check: if CF7 is not active, show an admin notice
		// and return early. Do NOT hard-fail — plugin must not cause a fatal
		// error when CF7 is deactivated.
		if ( ! class_exists( 'WPCF7' ) ) {
			if ( is_admin() ) {
				add_action( 'admin_notices', array( $this, 'cf7_missing_notice' ) );
			}
			return;
		}

		require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7-privacy.php';
		new Li_CF7_Privacy();

		new Li_CF7_Tracker();
		new Li_CF7_Spam();
		if ( is_admin() ) {
			new Li_CF7_Admin();
		}
	}

	/**
	 * Admin notice shown when CF7 is not active.
	 *
	 * @return void
	 */
	public function cf7_missing_notice() {
		echo '<div class="notice notice-warning is-dismissible"><p>'
			. esc_html__( 'SP Lead Insights for Contact Form 7 requires Contact Form 7 to be active.', 'sp-lead-insights-for-contact-form-7' )
			. '</p></div>';
	}

	/**
	 * Deactivation callback. Data is preserved on deactivation (per D-10).
	 * No tables dropped. No options deleted.
	 * Stub kept so the deactivation hook architecture is in place for Phase 2+.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Flush rewrite rules so the REST endpoint route is removed cleanly.
		// Data is intentionally preserved on deactivation (no tables dropped,
		// no options deleted — uninstall.php handles hard cleanup).
		flush_rewrite_rules();
	}
}
