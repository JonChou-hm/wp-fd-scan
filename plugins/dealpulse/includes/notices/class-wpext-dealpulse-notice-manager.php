<?php
/**
 * Collects, evaluates, and exports admin notices.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice manager.
 */
class WPEXT_Dealpulse_Notice_Manager {

	/**
	 * Notice collection.
	 *
	 * @var array<string, WPEXT_Dealpulse_Notice>
	 */
	private static $notices = array();

	/**
	 * Summary.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wpext_dealpulse_loaded', array( __CLASS__, 'register_defaults' ), 8 );
		add_filter( 'wpext_dealpulse_admin_notices', array( __CLASS__, 'merge_notices' ), 15 );
	}

	/**
	 * Summary.
	 *
	 * @param WPEXT_Dealpulse_Notice $notice Notice instance.
	 * @return void
	 */
	public static function register( WPEXT_Dealpulse_Notice $notice ) {
		self::$notices[ $notice->get_id() ] = $notice;
	}

	/**
	 * Summary.
	 *
	 * @return void
	 */
	public static function register_defaults() {
		require_once WPEXT_DEALPULSE_PATH . 'includes/notices/class-notice-wc-not-installed.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/notices/class-notice-wc-tables-missing.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/notices/class-notice-update-available.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/notices/class-notice-plugin-review.php';

		self::register( new WPEXT_Dealpulse_Notice_WC_Not_Installed() );
		self::register( new WPEXT_Dealpulse_Notice_WC_Tables_Missing() );
		self::register( new WPEXT_Dealpulse_Notice_Update_Available() );
		self::register( new WPEXT_Dealpulse_Notice_Plugin_Review() );

		/**
		 * Register custom admin notices.
		 *
		 * @param WPEXT_Dealpulse_Notice_Manager $manager Manager (use ::register()).
		 */
		do_action( 'wpext_dealpulse_register_notices', self::class );
	}

	/**
	 * Summary.
	 *
	 * @param array<int, array<string, mixed>> $notices Existing notices.
	 * @return array<int, array<string, mixed>>
	 */
	public static function merge_notices( $notices ) {
		if ( ! is_array( $notices ) ) {
			$notices = array();
		}

		foreach ( self::get_active_notices() as $notice ) {
			$notices[] = $notice;
		}

		return $notices;
	}

	/**
	 * Summary.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_active_notices() {
		$active = array();

		foreach ( self::$notices as $notice ) {
			if ( ! $notice->condition() ) {
				continue;
			}
			$active[] = WPEXT_Dealpulse_Admin_Notices_Registry::sanitize_notice_export( $notice->to_array() );
		}

		usort(
			$active,
			static function ( $a, $b ) {
				return (int) ( $a['priority'] ?? 50 ) - (int) ( $b['priority'] ?? 50 );
			}
		);

		return $active;
	}

	/**
	 * Run an AJAX notice action by slug.
	 *
	 * @param string $notice_id   Notice id.
	 * @param string $ajax_action Action slug.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function run_action( $notice_id, $ajax_action ) {
		$notice_id   = sanitize_key( $notice_id );
		$ajax_action = sanitize_key( $ajax_action );

		if ( ! isset( self::$notices[ $notice_id ] ) ) {
			return new WP_Error( 'invalid_notice', __( 'Unknown notice.', 'dealpulse' ), array( 'status' => 404 ) );
		}

		$allowed = wp_list_pluck( self::$notices[ $notice_id ]->get_actions(), 'ajax_action' );
		$allowed = array_filter( array_map( 'sanitize_key', $allowed ) );

		if ( ! in_array( $ajax_action, $allowed, true ) ) {
			return new WP_Error( 'invalid_action', __( 'Invalid notice action.', 'dealpulse' ), array( 'status' => 400 ) );
		}

		if ( class_exists( 'WPEXT_Dealpulse_Tools_Service' ) ) {
			$result = WPEXT_Dealpulse_Tools_Service::run_action( $ajax_action );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return array(
			'success' => true,
			'notices' => WPEXT_Dealpulse_Admin_Notices_Registry::get_notices(),
			'tools'   => class_exists( 'WPEXT_Dealpulse_Tools_Service' )
				? WPEXT_Dealpulse_Tools_Service::get_checks()
				: array(),
		);
	}
}
