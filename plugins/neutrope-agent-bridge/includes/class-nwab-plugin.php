<?php
/**
 * Lifecycle and dependency wiring.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coordinate site-local lifecycle and service registration.
 */
final class NWAB_Plugin {

	/**
	 * Wire services and ensure the schema and prune schedule exist.
	 *
	 * @return void No return value.
	 */
	public static function boot(): void {
		if ( NWAB_VERSION !== get_option( 'nwab_db_version' ) ) {
			self::install();
		}
		if ( ! wp_next_scheduled( 'nwab_prune_logs' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'nwab_prune_logs' );
		}
		$store  = new NWAB_Token_Store();
		$logger = new NWAB_Logger();
		$auth = new NWAB_Auth( $store );
		$rest = new NWAB_REST_Controller( $auth, new NWAB_Site_Info(), $logger );
		$pages = new NWAB_Pages( $auth );
		add_action( 'rest_api_init', array( $pages, 'register_routes' ) );
		$admin  = new NWAB_Admin( $store, $logger );
		$admin->register();
		add_action( 'load-settings_page_neutrope-wp-agent-bridge', array( $admin, 'no_cache' ) );
		add_action( 'rest_api_init', array( $rest, 'register_routes' ) );
		add_filter( 'rest_pre_dispatch', array( $rest, 'pre_dispatch' ), -100, 3 );
		add_filter( 'rest_post_dispatch', array( $rest, 'post_dispatch' ), PHP_INT_MAX, 3 );
		add_filter( 'rest_pre_serve_request', array( $rest, 'pre_serve' ), PHP_INT_MAX, 4 );
		add_action( 'nwab_prune_logs', array( $logger, 'prune' ) );
	}

	/**
	 * Install site-local storage and schedule one prune event.
	 *
	 * @param bool $network_wide Whether network activation was requested.
	 *
	 * @return void No return value.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide ) {
			wp_die( esc_html__( 'Network activation is not supported in Phase 1. Activate Agent Bridge separately on each site.', 'neutrope-agent-bridge' ) );
		}
		self::install();
		if ( ! wp_next_scheduled( 'nwab_prune_logs' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'nwab_prune_logs' );
		}
	}

	/**
	 * Create or upgrade the plugin-owned schema and token option.
	 *
	 * @return void No return value.
	 */
	private static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		// Charset/collation comes exclusively from wpdb, not request input. dbDelta performs schema queries.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core-generated charset clause; table identifier uses %i (WP 6.4+).
		$sql = $wpdb->prepare(
			"CREATE TABLE %i (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				token_id varchar(16) DEFAULT NULL,
				method varchar(10) NOT NULL,
				route varchar(191) NOT NULL,
				status smallint(5) unsigned NOT NULL,
				result varchar(32) NOT NULL,
				page_id bigint(20) unsigned NOT NULL DEFAULT 0,
				ip_hash char(32) NOT NULL,
				user_agent varchar(191) NOT NULL,
				duration_ms int(10) unsigned NOT NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY token_id (token_id)
			) $charset;",
			$wpdb->prefix . 'nwab_access_log'
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		dbDelta( $sql );
		dbDelta( $wpdb->prepare( "CREATE TABLE %i (
			request_key char(64) NOT NULL,
			body_hash char(64) NOT NULL,
			page_id bigint(20) unsigned NOT NULL,
			planned_url text NOT NULL,
			PRIMARY KEY  (request_key)
		) ENGINE=InnoDB $charset;", $wpdb->prefix . 'nwab_page_requests' ) );
		if ( '' === $wpdb->last_error ) {
			update_option( 'nwab_db_version', NWAB_VERSION, false );
		}
		add_option( 'nwab_tokens', array(), '', false );
	}

	/**
	 * Remove the prune schedule while preserving stored data.
	 *
	 * @return void No return value.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'nwab_prune_logs' );
	}
}
