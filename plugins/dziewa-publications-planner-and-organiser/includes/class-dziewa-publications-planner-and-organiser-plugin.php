<?php
/**
 * Bootstrap wtyczki.
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Główna klasa wtyczki.
 */
class DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Plugin {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-category-colors.php';
		add_action( 'init', array( $this, 'init_core' ), 1 );
		add_action( 'rest_api_init', array( $this, 'init_rest' ) );
		register_activation_hook( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_FILE, array( __CLASS__, 'on_activate' ) );
	}

	/**
	 * @return void
	 */
	public static function on_activate(): void {
		self::migrate_rkc_color();
	}

	/**
	 * One-time migration: rename legacy term meta key rkc_color → dpc_color.
	 *
	 * @return void
	 */
	private static function migrate_rkc_color(): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"UPDATE {$wpdb->termmeta} SET meta_key = 'dpc_color' WHERE meta_key = 'rkc_color'"
		);
	}

	/**
	 * @return void
	 */
	public function init_core() {
		DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Category_Colors::instance();
	}

	/**
	 * @return void
	 */
	public function init_rest() {
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-rest.php';
		DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Rest::register();
	}
}

add_action( 'plugins_loaded', 'DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_plugins_loaded_admin' );

/**
 * Admin: calendar screen and week queries.
 */
function DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_plugins_loaded_admin() {
	if ( is_admin() ) {
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-week-query.php';
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-admin.php';
		DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Admin::instance();
	}
}
