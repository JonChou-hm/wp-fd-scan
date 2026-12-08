<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Admin
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Admin
 *
 * Manages admin panels, assets enqueuing, and processing settings / actions.
 */
class CLSM_Admin {

	/**
	 * Unique identifier.
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * Current version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_name
	 * @param string $version
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register menu page and submenus.
	 */
	public function register_menu_pages() {
		$cap = CLSM_Settings::get( 'min_role' );

		// Top level
		add_menu_page(
			esc_html__( 'Clicks Site Monitoring and Audit Logs Overview', 'clicks-site-monitoring-audit-logs' ),
			'Clicks Site Monitoring and Audit Logs',
			$cap,
			'clicks-site-monitoring-audit-logs',
			array( $this, 'render_overview_page' ),
			'dashicons-visibility',
			80
		);

		// Submenus
		add_submenu_page(
			'clicks-site-monitoring-audit-logs',
			esc_html__( 'Overview', 'clicks-site-monitoring-audit-logs' ),
			esc_html__( 'Overview', 'clicks-site-monitoring-audit-logs' ),
			$cap,
			'clicks-site-monitoring-audit-logs',
			array( $this, 'render_overview_page' )
		);

		add_submenu_page(
			'clicks-site-monitoring-audit-logs',
			esc_html__( 'Cron Monitor', 'clicks-site-monitoring-audit-logs' ),
			esc_html__( 'Cron Monitor', 'clicks-site-monitoring-audit-logs' ),
			$cap,
			'clsm-cron-monitor',
			array( $this, 'render_cron_monitor' )
		);

		add_submenu_page(
			'clicks-site-monitoring-audit-logs',
			esc_html__( 'Error Log', 'clicks-site-monitoring-audit-logs' ),
			esc_html__( 'Error Log', 'clicks-site-monitoring-audit-logs' ),
			$cap,
			'clsm-error-log',
			array( $this, 'render_error_log' )
		);

		add_submenu_page(
			'clicks-site-monitoring-audit-logs',
			esc_html__( 'Activity Log', 'clicks-site-monitoring-audit-logs' ),
			esc_html__( 'Activity Log', 'clicks-site-monitoring-audit-logs' ),
			$cap,
			'clsm-activity-log',
			array( $this, 'render_activity_log' )
		);

		add_submenu_page(
			'clicks-site-monitoring-audit-logs',
			esc_html__( 'Alerts & Webhooks', 'clicks-site-monitoring-audit-logs' ),
			esc_html__( 'Alerts & Webhooks', 'clicks-site-monitoring-audit-logs' ),
			$cap,
			'clsm-alerts',
			array( $this, 'render_alerts_settings' )
		);

		add_submenu_page(
			'clicks-site-monitoring-audit-logs',
			esc_html__( 'General Settings', 'clicks-site-monitoring-audit-logs' ),
			esc_html__( 'Settings', 'clicks-site-monitoring-audit-logs' ),
			$cap,
			'clsm-settings',
			array( $this, 'render_general_settings' )
		);
	}

	/**
	 * Register native dashboard widget.
	 */
	public function add_dashboard_widget() {
		$cap = CLSM_Settings::get( 'min_role' );
		if ( current_user_can( $cap ) ) {
			wp_add_dashboard_widget(
				'clsm_dashboard_widget',
				esc_html__( 'Clicks Site Monitoring and Audit Logs Status', 'clicks-site-monitoring-audit-logs' ),
				array( $this, 'render_dashboard_widget' )
			);
		}
	}

	/**
	 * Enqueue stylesheet and JavaScript.
	 */
	public function enqueue_assets( $hook ) {
		// Only enqueue on our plugin pages
		if ( strpos( $hook, 'clicks-site-monitoring-audit-logs' ) === false && strpos( $hook, 'clsm-' ) === false && $hook !== 'index.php' ) {
			return;
		}

		wp_enqueue_style( 'clsm-admin-css', CLSM_PLUGIN_URL . 'admin/css/clsm-admin.css', array(), $this->version );
		
		wp_enqueue_script( 'clsm-admin-js', CLSM_PLUGIN_URL . 'admin/js/clsm-admin.js', array( 'jquery' ), $this->version, true );
		wp_localize_script(
			'clsm-admin-js',
			'clsmAdminOpts',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'clsm_admin_nonce' ),
			)
		);
	}

	// ----------------------------------------------------
	// RENDER VIEWS
	// ----------------------------------------------------

	public function render_overview_page() {
		require_once CLSM_PLUGIN_DIR . 'admin/views/overview.php';
	}

	public function render_cron_monitor() {
		require_once CLSM_PLUGIN_DIR . 'admin/views/cron-monitor.php';
	}

	public function render_error_log() {
		require_once CLSM_PLUGIN_DIR . 'admin/views/error-log.php';
	}

	public function render_activity_log() {
		require_once CLSM_PLUGIN_DIR . 'admin/views/activity-log.php';
	}

	public function render_alerts_settings() {
		require_once CLSM_PLUGIN_DIR . 'admin/views/alerts-settings.php';
	}

	public function render_general_settings() {
		require_once CLSM_PLUGIN_DIR . 'admin/views/general-settings.php';
	}

	public function render_dashboard_widget() {
		// Simple output for dashboard widget
		global $wpdb;
		$now = current_time( 'mysql', 1 );
		$time_24h = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$errors_24h = $wpdb->get_var( $wpdb->prepare( "SELECT SUM(occurrence_count) FROM {$wpdb->prefix}clsm_error_log WHERE last_seen >= %s", $time_24h ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$failed_logins = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$wpdb->prefix}clsm_activity_log WHERE event_type = 'login_failed' AND created_at >= %s", $time_24h ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cron_failures = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$wpdb->prefix}clsm_cron_log WHERE status = 'failed' AND executed_time >= %s", $time_24h ) );

		?>
		<div class="clsm-dashboard-widget-content">
			<ul style="margin: 0; padding: 0; list-style: none;">
				<li style="margin-bottom: 8px;">
					<span class="dashicons dashicons-warning" style="color: #d63638; vertical-align: middle; margin-right: 5px;"></span>
					<?php printf( /* translators: %d: Number of PHP errors */ esc_html__( 'PHP Errors (Last 24h): %d', 'clicks-site-monitoring-audit-logs' ), absint( $errors_24h ) ); ?>
				</li>
				<li style="margin-bottom: 8px;">
					<span class="dashicons dashicons-lock" style="color: #f0b849; vertical-align: middle; margin-right: 5px;"></span>
					<?php printf( /* translators: %d: Number of failed logins */ esc_html__( 'Failed Logins (Last 24h): %d', 'clicks-site-monitoring-audit-logs' ), absint( $failed_logins ) ); ?>
				</li>
				<li style="margin-bottom: 8px;">
					<span class="dashicons dashicons-clock" style="color: #2271b1; vertical-align: middle; margin-right: 5px;"></span>
					<?php printf( /* translators: %d: Number of cron failures */ esc_html__( 'Cron Failures (Last 24h): %d', 'clicks-site-monitoring-audit-logs' ), absint( $cron_failures ) ); ?>
				</li>
			</ul>
			<p style="margin-top: 15px; margin-bottom: 0;">
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=clicks-site-monitoring-audit-logs' ) ); ?>"><?php esc_html_e( 'Go to Clicks Site Monitoring and Audit Logs Dashboard', 'clicks-site-monitoring-audit-logs' ); ?></a>
			</p>
		</div>
		<?php
	}

	// ----------------------------------------------------
	// SAVE SETTINGS & ACTIONS
	// ----------------------------------------------------

	/**
	 * Handle saving General Settings.
	 */
	public function handle_save_settings() {
		$cap = CLSM_Settings::get( 'min_role' );
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to modify settings.', 'clicks-site-monitoring-audit-logs' ) );
		}

		check_admin_referer( 'clsm_save_settings_nonce' );

		if ( isset( $_POST['clsm_settings'] ) && is_array( $_POST['clsm_settings'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			CLSM_Settings::update_all( wp_unslash( $_POST['clsm_settings'] ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=clsm-settings&settings_updated=1' ) );
		exit;
	}

	/**
	 * Handle saving Alert Settings & Rules.
	 */
	public function handle_save_alerts() {
		$cap = CLSM_Settings::get( 'min_role' );
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to modify settings.', 'clicks-site-monitoring-audit-logs' ) );
		}

		check_admin_referer( 'clsm_save_alerts_nonce' );

		// Update Channels URL/Emails
		if ( isset( $_POST['clsm_settings'] ) && is_array( $_POST['clsm_settings'] ) ) {
			$existing_settings = CLSM_Settings::get_all();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$input = wp_unslash( $_POST['clsm_settings'] );
			
			// Extract webhook urls & emails, merge with current settings
			$keys = array( 'email_addresses', 'slack_webhook', 'discord_webhook', 'webhook_url', 'digest_enabled_email', 'digest_interval_email', 'digest_enabled_slack', 'digest_interval_slack', 'digest_enabled_discord', 'digest_interval_discord', 'digest_enabled_webhook', 'digest_interval_webhook' );
			foreach ( $keys as $key ) {
				if ( isset( $input[ $key ] ) ) {
					$existing_settings[ $key ] = $input[ $key ];
				} else {
					// Checkboxes
					if ( strpos( $key, 'digest_enabled_' ) === 0 ) {
						$existing_settings[ $key ] = 0;
					}
				}
			}
			CLSM_Settings::update_all( $existing_settings );
		}

		// Update Rules
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$rules_input = isset( $_POST['clsm_rules'] ) && is_array( $_POST['clsm_rules'] ) ? wp_unslash( $_POST['clsm_rules'] ) : array();
		CLSM_Alert_Rules::save( $rules_input );

		wp_safe_redirect( admin_url( 'admin.php?page=clsm-alerts&settings_updated=1' ) );
		exit;
	}

	/**
	 * Handle trigger manual WP-Cron execution.
	 */
	public function handle_trigger_cron() {
		$cap = CLSM_Settings::get( 'min_role' );
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to trigger crons.', 'clicks-site-monitoring-audit-logs' ) );
		}

		check_admin_referer( 'clsm_trigger_cron_nonce' );

		if ( isset( $_GET['cron_hook'] ) ) {
			$hook = sanitize_key( wp_unslash( $_GET['cron_hook'] ) );

			// Security: Only allow triggering specific internal plugin cron hooks to prevent arbitrary action execution!
			$allowed_plugin_hooks = array( 'clsm_daily_cleanup', 'clsm_cron_watch', 'clsm_digest_dispatch' );

			if ( ! in_array( $hook, $allowed_plugin_hooks, true ) ) {
				wp_die( esc_html__( 'Invalid or unauthorized cron hook.', 'clicks-site-monitoring-audit-logs' ) );
			}

			// Trigger internal plugin cron action immediately
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
			do_action( $hook );

			wp_safe_redirect( admin_url( 'admin.php?page=clsm-cron-monitor&cron_triggered=1' ) );
			exit;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=clsm-cron-monitor' ) );
		exit;
	}

	/**
	 * Ajax endpoint for sending a test notification.
	 */
	public function ajax_send_test_notification() {
		$cap = CLSM_Settings::get( 'min_role' );
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Unauthorized.', 'clicks-site-monitoring-audit-logs' ) ) );
		}

		check_ajax_referer( 'clsm_admin_nonce', 'security' );

		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
		if ( ! in_array( $channel, array( 'email', 'slack', 'discord', 'webhook' ), true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid channel.', 'clicks-site-monitoring-audit-logs' ) ) );
		}

		$channel_instance = CLSM_Alert_Manager::get_channel_instance( $channel );

		if ( ! $channel_instance ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Channel initialization failed.', 'clicks-site-monitoring-audit-logs' ) ) );
		}

		// Send test message
		$message = sprintf(
			/* translators: %s: Channel name */
			__( 'This is a test notification from the Clicks Site Monitoring and Audit Logs plugin for channel: %s.', 'clicks-site-monitoring-audit-logs' ),
			ucfirst( $channel )
		);

		$sent = $channel_instance->send( 'test_alert', $message, array( 'test' => 'true' ) );

		if ( $sent ) {
			wp_send_json_success( array( 'message' => esc_html__( 'Test notification sent successfully!', 'clicks-site-monitoring-audit-logs' ) ) );
		} else {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to send test notification. Check log details for errors.', 'clicks-site-monitoring-audit-logs' ) ) );
		}
	}

	/**
	 * Handle CSV Export downloads.
	 */
	public function handle_export_csv() {
		$cap = CLSM_Settings::get( 'min_role' );
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to export data.', 'clicks-site-monitoring-audit-logs' ) );
		}

		check_admin_referer( 'clsm_export_csv_nonce' );

		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		if ( ! in_array( $type, array( 'cron', 'error', 'activity' ), true ) ) {
			wp_die( esc_html__( 'Invalid export type.', 'clicks-site-monitoring-audit-logs' ) );
		}

		global $wpdb;

		$filename = sprintf( 'site-monitoring-audit-logs-export-%1$s-%2$s.csv', $type, gmdate( 'Y-m-d-His' ) );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$output = fopen( 'php://output', 'w' );

		if ( $type === 'cron' ) {
			fputcsv( $output, array( 'ID', 'Hook Name', 'Args Hash', 'Scheduled Time', 'Executed Time', 'Duration (ms)', 'Status', 'Error Message', 'Created At' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}clsm_cron_log ORDER BY id DESC", ARRAY_A );
			foreach ( $results as $row ) {
				fputcsv( $output, $row );
			}
		} elseif ( $type === 'error' ) {
			fputcsv( $output, array( 'ID', 'Level', 'Message', 'File', 'Line', 'Component', 'Stack Trace', 'Count', 'First Seen', 'Last Seen' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}clsm_error_log ORDER BY id DESC", ARRAY_A );
			foreach ( $results as $row ) {
				fputcsv( $output, $row );
			}
		} elseif ( $type === 'activity' ) {
			fputcsv( $output, array( 'ID', 'Event Type', 'User ID', 'Target User ID', 'IP Address', 'User Agent', 'Description', 'Meta Data', 'Created At' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}clsm_activity_log ORDER BY id DESC", ARRAY_A );
			foreach ( $results as $row ) {
				fputcsv( $output, $row );
			}
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}




