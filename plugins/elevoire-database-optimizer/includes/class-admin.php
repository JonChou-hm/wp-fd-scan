<?php
/**
 * Admin menu, pages, asset loading, and AJAX handlers.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Admin {

	const MENU_SLUG = 'elevoire-database-optimizer';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_activation_notice' ) );

		add_action( 'wp_ajax_edbo_scan_module', array( __CLASS__, 'ajax_scan_module' ) );
		add_action( 'wp_ajax_edbo_scan_all_summary', array( __CLASS__, 'ajax_scan_all_summary' ) );
		add_action( 'wp_ajax_edbo_clean_batch', array( __CLASS__, 'ajax_clean_batch' ) );
		add_action( 'wp_ajax_edbo_optimize_table', array( __CLASS__, 'ajax_optimize_table' ) );
		add_action( 'wp_ajax_edbo_get_overview', array( __CLASS__, 'ajax_get_overview' ) );
		add_action( 'wp_ajax_edbo_save_settings', array( __CLASS__, 'ajax_save_settings' ) );
	}

	public static function register_menu() {
		add_menu_page(
			__( 'Database Optimizer', 'elevoire-database-optimizer' ),
			__( 'Database Optimizer', 'elevoire-database-optimizer' ),
			EDBO_Security::required_capability(),
			self::MENU_SLUG,
			array( __CLASS__, 'render_overview_page' ),
			'dashicons-database',
			80
		);

		add_submenu_page( self::MENU_SLUG, __( 'Overview', 'elevoire-database-optimizer' ), __( 'Overview', 'elevoire-database-optimizer' ), EDBO_Security::required_capability(), self::MENU_SLUG, array( __CLASS__, 'render_overview_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Cleanup', 'elevoire-database-optimizer' ), __( 'Cleanup', 'elevoire-database-optimizer' ), EDBO_Security::required_capability(), self::MENU_SLUG . '-cleanup', array( __CLASS__, 'render_cleanup_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Tables', 'elevoire-database-optimizer' ), __( 'Tables', 'elevoire-database-optimizer' ), EDBO_Security::required_capability(), self::MENU_SLUG . '-tables', array( __CLASS__, 'render_tables_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Scheduled Cleanup', 'elevoire-database-optimizer' ), __( 'Scheduled Cleanup', 'elevoire-database-optimizer' ), EDBO_Security::required_capability(), self::MENU_SLUG . '-scheduler', array( __CLASS__, 'render_scheduler_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'About', 'elevoire-database-optimizer' ), __( 'About', 'elevoire-database-optimizer' ), EDBO_Security::required_capability(), self::MENU_SLUG . '-about', array( __CLASS__, 'render_about_page' ) );
	}

	/**
	 * Whether the current admin screen belongs to this plugin.
	 *
	 * @param string $hook Current admin page hook.
	 * @return bool
	 */
	private static function is_plugin_screen( $hook ) {
		return false !== strpos( (string) $hook, self::MENU_SLUG );
	}

	public static function enqueue_assets( $hook ) {
		if ( ! self::is_plugin_screen( $hook ) ) {
			return;
		}

		wp_enqueue_style(
			'edbo-admin',
			EDBO_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			EDBO_VERSION
		);

		wp_enqueue_script(
			'edbo-admin',
			EDBO_PLUGIN_URL . 'admin/js/admin.js',
			array( 'jquery' ),
			EDBO_VERSION,
			true
		);

		wp_localize_script(
			'edbo-admin',
			'edboAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'edbo_admin_action' ),
				'i18n'    => array(
					'confirmCleanup'       => __( 'This will permanently remove the selected data. A current database backup is recommended before continuing. Continue?', 'elevoire-database-optimizer' ),
					'confirmOptimize'      => __( 'Optimize this table now?', 'elevoire-database-optimizer' ),
					'confirmOptimizeLarge' => __( 'This is a large table (>1 GB). Optimizing it may take several minutes and temporarily lock table writes. Do you wish to continue?', 'elevoire-database-optimizer' ),
					'scanning'             => __( 'Scanning…', 'elevoire-database-optimizer' ),
					'scan'                 => __( 'Scan', 'elevoire-database-optimizer' ),
					'cleaning'             => __( 'Cleaning…', 'elevoire-database-optimizer' ),
					'clean'                => __( 'Clean', 'elevoire-database-optimizer' ),
					'clearExpired'         => __( 'Clear Expired', 'elevoire-database-optimizer' ),
					'optimizing'           => __( 'Optimizing…', 'elevoire-database-optimizer' ),
					'optimize'             => __( 'Optimize', 'elevoire-database-optimizer' ),
					'optimized'            => __( 'Optimized', 'elevoire-database-optimizer' ),
					'done'                 => __( 'Done', 'elevoire-database-optimizer' ),
					'error'                => __( 'Something went wrong. Please try again.', 'elevoire-database-optimizer' ),
					'noRecords'            => __( 'Nothing to clean right now.', 'elevoire-database-optimizer' ),
					'recordsFound'         => __( 'records found', 'elevoire-database-optimizer' ),
					'recordFound'          => __( 'record found', 'elevoire-database-optimizer' ),
					'records'              => __( 'records', 'elevoire-database-optimizer' ),
					'record'               => __( 'record', 'elevoire-database-optimizer' ),
					'cleanedSoFar'         => __( 'cleaned so far', 'elevoire-database-optimizer' ),
					'removed'              => __( 'removed', 'elevoire-database-optimizer' ),
					'saved'                => __( 'Settings saved successfully.', 'elevoire-database-optimizer' ),
					'noTablesFound'        => __( 'No matching tables found.', 'elevoire-database-optimizer' ),
				),
			)
		);
	}

	/**
	 * One-time notice shown right after activation, pointing the admin
	 * to the Overview page. Dismissed automatically after being shown.
	 */
	public static function maybe_show_activation_notice() {
		if ( ! get_transient( 'edbo_activation_notice' ) ) {
			return;
		}

		if ( ! EDBO_Security::current_user_can_manage() ) {
			return;
		}

		delete_transient( 'edbo_activation_notice' );

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Elevoire Database Optimizer is active.', 'elevoire-database-optimizer' ),
			esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
			esc_html__( 'View the database overview', 'elevoire-database-optimizer' )
		);
	}

	/* ------------------------------------------------------------------ *
	 * Page renderers
	 * ------------------------------------------------------------------ */

	public static function render_overview_page() {
		if ( ! EDBO_Security::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'elevoire-database-optimizer' ) );
		}
		$overview = EDBO_Database::get_overview();
		$modules  = EDBO_Cleanup_Registry::all();
		include EDBO_PLUGIN_DIR . 'admin/views/overview.php';
	}

	public static function render_cleanup_page() {
		if ( ! EDBO_Security::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'elevoire-database-optimizer' ) );
		}
		$modules = EDBO_Cleanup_Registry::all();
		include EDBO_PLUGIN_DIR . 'admin/views/cleanup.php';
	}

	public static function render_tables_page() {
		if ( ! EDBO_Security::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'elevoire-database-optimizer' ) );
		}
		$tables = EDBO_Database::get_tables();
		include EDBO_PLUGIN_DIR . 'admin/views/tables.php';
	}

	public static function render_scheduler_page() {
		if ( ! EDBO_Security::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'elevoire-database-optimizer' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['edbo_scheduler_nonce'] ) ) {
			self::handle_scheduler_form_submit();
		}

		$modules    = EDBO_Cleanup_Registry::all();
		$enabled    = (bool) get_option( 'edbo_schedule_enabled', false );
		$frequency  = get_option( 'edbo_schedule_frequency', 'weekly' );
		$active     = (array) get_option( 'edbo_schedule_modules', array() );
		$last_run   = EDBO_Scheduler::get_last_run();
		$frequencies = EDBO_Scheduler::get_frequencies();

		include EDBO_PLUGIN_DIR . 'admin/views/scheduler.php';
	}

	private static function handle_scheduler_form_submit() {
		check_admin_referer( 'edbo_save_scheduler', 'edbo_scheduler_nonce' );

		if ( ! EDBO_Security::current_user_can_manage() ) {
			return;
		}

		$enabled = isset( $_POST['edbo_schedule_enabled'] ) ? 1 : 0;
		update_option( 'edbo_schedule_enabled', (bool) $enabled );

		$frequency = isset( $_POST['edbo_schedule_frequency'] ) ? sanitize_text_field( wp_unslash( $_POST['edbo_schedule_frequency'] ) ) : 'weekly';
		if ( ! array_key_exists( $frequency, EDBO_Scheduler::get_frequencies() ) ) {
			$frequency = 'weekly';
		}
		update_option( 'edbo_schedule_frequency', $frequency );

		$raw_modules       = isset( $_POST['edbo_schedule_modules'] ) && is_array( $_POST['edbo_schedule_modules'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['edbo_schedule_modules'] ) ) : array();
		$valid_modules     = array_keys( EDBO_Cleanup_Registry::all() );
		$sanitized_modules = array_values( array_intersect( $raw_modules, $valid_modules ) );
		update_option( 'edbo_schedule_modules', $sanitized_modules );

		EDBO_Scheduler::sync_schedule();

		add_settings_error( 'edbo_scheduler', 'edbo_scheduler_saved', __( 'Scheduled cleanup settings saved.', 'elevoire-database-optimizer' ), 'success' );
	}

	public static function render_about_page() {
		if ( ! EDBO_Security::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'elevoire-database-optimizer' ) );
		}
		include EDBO_PLUGIN_DIR . 'admin/views/about.php';
	}

	/* ------------------------------------------------------------------ *
	 * AJAX handlers
	 * ------------------------------------------------------------------ */

	public static function ajax_get_overview() {
		check_ajax_referer( 'edbo_admin_action', 'nonce' );
		EDBO_Security::require_capability_or_die();

		$overview = EDBO_Database::get_overview( true );

		wp_send_json_success( $overview );
	}

	public static function ajax_scan_module() {
		check_ajax_referer( 'edbo_admin_action', 'nonce' );
		EDBO_Security::require_capability_or_die();

		$raw_module = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$slug       = EDBO_Security::validate_module_slug( $raw_module );

		if ( ! $slug ) {
			wp_send_json_error( array( 'message' => __( 'Unknown cleanup module.', 'elevoire-database-optimizer' ) ), 400 );
		}

		$module = EDBO_Cleanup_Registry::get( $slug );
		$result = $module->scan();

		wp_send_json_success(
			array(
				'count'            => $result['count'],
				'estimated_bytes'  => $result['estimated_bytes'],
				'estimated_size'   => EDBO_Database::format_bytes( $result['estimated_bytes'] ),
				'is_destructive'   => $module->is_destructive(),
			)
		);
	}

	public static function ajax_scan_all_summary() {
		check_ajax_referer( 'edbo_admin_action', 'nonce' );
		EDBO_Security::require_capability_or_die();

		$force_refresh = ! empty( $_POST['force_refresh'] );

		if ( ! $force_refresh ) {
			$cached = get_transient( 'edbo_scan_summary_cache' );
			if ( false !== $cached && is_array( $cached ) ) {
				wp_send_json_success( $cached );
			}
		}

		$modules  = EDBO_Cleanup_Registry::all();
		$summary  = array();
		$total_ct = 0;
		$total_sz = 0;

		foreach ( $modules as $slug => $module ) {
			$res = $module->scan();
			$summary[ $slug ] = array(
				'count'            => $res['count'],
				'estimated_bytes'  => $res['estimated_bytes'],
				'estimated_size'   => EDBO_Database::format_bytes( $res['estimated_bytes'] ),
				'is_destructive'   => $module->is_destructive(),
			);
			$total_ct += $res['count'];
			$total_sz += $res['estimated_bytes'];
		}

		$payload = array(
			'modules'         => $summary,
			'total_count'     => $total_ct,
			'total_bytes'     => $total_sz,
			'total_formatted' => EDBO_Database::format_bytes( $total_sz ),
			'generated_at'    => time(),
		);

		set_transient( 'edbo_scan_summary_cache', $payload, MINUTE_IN_SECONDS * 5 );

		wp_send_json_success( $payload );
	}

	public static function ajax_clean_batch() {
		check_ajax_referer( 'edbo_admin_action', 'nonce' );
		EDBO_Security::require_capability_or_die();

		$raw_module = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$slug       = EDBO_Security::validate_module_slug( $raw_module );

		if ( ! $slug ) {
			wp_send_json_error( array( 'message' => __( 'Unknown cleanup module.', 'elevoire-database-optimizer' ) ), 400 );
		}

		$module = EDBO_Cleanup_Registry::get( $slug );

		try {
			$step = $module->run_batch_step();
		} catch ( Exception $e ) {
			wp_send_json_error(
				array(
					'message' => __( 'Unable to complete the cleanup operation.', 'elevoire-database-optimizer' ),
				),
				500
			);
		}

		EDBO_Database::clear_cache();
		update_option( 'edbo_last_cleanup', time() );

		wp_send_json_success(
			array(
				'processed' => $step['processed'],
				'done'      => $step['done'],
			)
		);
	}

	public static function ajax_optimize_table() {
		check_ajax_referer( 'edbo_admin_action', 'nonce' );
		EDBO_Security::require_capability_or_die();

		$requested = isset( $_POST['table'] ) ? sanitize_text_field( wp_unslash( $_POST['table'] ) ) : '';
		$allowed   = wp_list_pluck( EDBO_Database::get_tables(), 'name' );
		$table     = EDBO_Security::validate_table_name( $requested, $allowed );

		if ( ! $table ) {
			wp_send_json_error( array( 'message' => __( 'That table could not be found on this site.', 'elevoire-database-optimizer' ) ), 400 );
		}

		$result = EDBO_Database::optimize_table( $table );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
		}

		wp_send_json_success( array( 'message' => __( 'Table optimized.', 'elevoire-database-optimizer' ) ) );
	}

	public static function ajax_save_settings() {
		check_ajax_referer( 'edbo_admin_action', 'nonce' );
		EDBO_Security::require_capability_or_die();

		if ( isset( $_POST['revisions_keep'] ) ) {
			$revisions_keep = (int) sanitize_text_field( wp_unslash( $_POST['revisions_keep'] ) );
			update_option( 'edbo_revisions_keep', EDBO_Security::sanitize_int( $revisions_keep, 5, 0, 50 ) );
		}

		if ( isset( $_POST['auto_drafts_age_days'] ) ) {
			$auto_drafts_age_days = (int) sanitize_text_field( wp_unslash( $_POST['auto_drafts_age_days'] ) );
			update_option( 'edbo_auto_drafts_age_days', EDBO_Security::sanitize_int( $auto_drafts_age_days, 7, 0, 365 ) );
		}

		if ( isset( $_POST['trash_age_days'] ) ) {
			$trash_age_days = (int) sanitize_text_field( wp_unslash( $_POST['trash_age_days'] ) );
			update_option( 'edbo_trash_age_days', EDBO_Security::sanitize_int( $trash_age_days, 30, 0, 365 ) );
		}

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'elevoire-database-optimizer' ) ) );
	}
}
