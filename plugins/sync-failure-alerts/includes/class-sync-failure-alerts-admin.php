<?php
/**
 * Settings > Sync Failure Alerts: status overview, recent problems and settings.
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sync_Failure_Alerts_Admin {

	const SLUG = 'sync-failure-alerts';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_sync_failure_alerts_run', array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_post_sync_failure_alerts_test_email', array( __CLASS__, 'handle_test_email' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SYNC_FAILURE_ALERTS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_options_page( __( 'Sync Failure Alerts', 'sync-failure-alerts' ), __( 'Sync Failure Alerts', 'sync-failure-alerts' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Status & settings', 'sync-failure-alerts' ) . '</a>' );
		return $links;
	}

	public static function register_settings() {
		register_setting(
			'sync-failure-alerts',
			Sync_Failure_Alerts_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Sync_Failure_Alerts_Settings', 'sanitize' ),
				'default'           => Sync_Failure_Alerts_Settings::defaults(),
			)
		);
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sync-failure-alerts' ), 403 );
		}
		check_admin_referer( $action, $action . '_nonce' );
	}

	private static function back( $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                       => self::SLUG,
					'sync_failure_alerts_notice' => $notice,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	public static function handle_run() {
		self::guard( 'sync_failure_alerts_run' );
		$health = Sync_Failure_Alerts_Scanner::run();
		self::back( isset( $health['status'] ) && 'ok' === $health['status'] ? 'run_ok' : 'run_failed' );
	}

	public static function handle_test_email() {
		self::guard( 'sync_failure_alerts_test_email' );
		$recipients = Sync_Failure_Alerts_Settings::recipients();
		self::back( $recipients && Sync_Failure_Alerts_Notifier::send_test( $recipients ) ? 'mail_ok' : 'mail_failed' );
	}

	private static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only message selector.
		$key      = isset( $_GET['sync_failure_alerts_notice'] ) ? sanitize_key( wp_unslash( $_GET['sync_failure_alerts_notice'] ) ) : '';
		$messages = array(
			'run_ok'      => array( 'success', __( 'Check completed.', 'sync-failure-alerts' ) ),
			'run_failed'  => array( 'error', __( 'The check could not complete. See "Last check" below.', 'sync-failure-alerts' ) ),
			'mail_ok'     => array( 'success', __( 'WordPress accepted the test email. Confirm it arrived, including in spam.', 'sync-failure-alerts' ) ),
			'mail_failed' => array( 'error', __( 'WordPress could not send the test email. Alerts will not arrive until email sending works on this site.', 'sync-failure-alerts' ) ),
		);
		if ( isset( $messages[ $key ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
		}
	}

	private static function action_button( $action, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action, $action . '_nonce' );
		submit_button( $label, 'secondary', $action . '_submit', false );
		echo '</form>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Sync_Failure_Alerts_Settings::get();
		$health   = Sync_Failure_Alerts_Scanner::health();
		$counts   = Sync_Failure_Alerts_Store::counts_since( time() - 7 * DAY_IN_SECONDS );
		$problems = Sync_Failure_Alerts_Store::recent_problems( 50 );
		$stale    = empty( $health['last_run'] ) || time() - (int) $health['last_run'] > 2 * HOUR_IN_SECONDS;

		echo '<div class="wrap"><h1>' . esc_html__( 'Sync Failure Alerts for Forminator & HubSpot', 'sync-failure-alerts' ) . '</h1>';
		self::notice();

		if ( ! Sync_Failure_Alerts_Scanner::forminator_tables_exist() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Forminator entry tables were not found. Install and activate Forminator, and make sure form entries are saved.', 'sync-failure-alerts' ) . '</p></div>';
		}
		$activated = (int) get_option( 'sync_failure_alerts_activated_at', 0 );
		if ( empty( $health['last_run'] ) && $activated && time() - $activated < HOUR_IN_SECONDS ) {
			$stale = false;
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Monitoring is set up. The first automatic check runs within about 15 minutes, or click "Run check now".', 'sync-failure-alerts' ) . '</p></div>';
		}
		if ( $stale ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'No check has run in the last 2 hours. WordPress scheduled tasks only run when the site gets visits. On quiet sites, ask your host to set up a real cron job for wp-cron.php.', 'sync-failure-alerts' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Last 7 days', 'sync-failure-alerts' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:640px"><tbody>';
		$rows = array(
			'sent'          => __( 'Sent to HubSpot (reported by Forminator)', 'sync-failure-alerts' ),
			'failed'        => __( 'Failed', 'sync-failure-alerts' ),
			'no_record'     => __( 'No HubSpot result recorded', 'sync-failure-alerts' ),
			'unreadable'    => __( 'Result could not be read', 'sync-failure-alerts' ),
			'pending'       => __( 'Still waiting', 'sync-failure-alerts' ),
			'not_monitored' => __( 'Forms not using HubSpot', 'sync-failure-alerts' ),
			'skipped'       => __( 'Marked as spam by Forminator (not checked)', 'sync-failure-alerts' ),
		);
		foreach ( $rows as $state => $label ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td><strong>' . esc_html( number_format_i18n( $counts[ $state ] ) ) . '</strong></td></tr>';
		}
		echo '</tbody></table>';

		echo '<p>' . esc_html__( 'Last check:', 'sync-failure-alerts' ) . ' ';
		if ( empty( $health['last_run'] ) ) {
			esc_html_e( 'never', 'sync-failure-alerts' );
		} else {
			echo esc_html( wp_date( 'Y-m-d H:i', (int) $health['last_run'] ) . ' - ' . ( 'ok' === $health['status'] ? __( 'OK', 'sync-failure-alerts' ) : $health['message'] ) );
		}
		echo '</p><p>';
		self::action_button( 'sync_failure_alerts_run', __( 'Run check now', 'sync-failure-alerts' ) );
		self::action_button( 'sync_failure_alerts_test_email', __( 'Send test email', 'sync-failure-alerts' ) );
		echo '</p>';

		echo '<h2>' . esc_html__( 'Enquiries that need checking', 'sync-failure-alerts' ) . '</h2>';
		if ( ! $problems ) {
			echo '<p>' . esc_html__( 'None found.', 'sync-failure-alerts' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Entry', 'sync-failure-alerts' ) . '</th><th>' . esc_html__( 'Form', 'sync-failure-alerts' ) . '</th><th>' . esc_html__( 'Problem', 'sync-failure-alerts' ) . '</th><th>' . esc_html__( 'First seen', 'sync-failure-alerts' ) . '</th></tr></thead><tbody>';
			foreach ( $problems as $row ) {
				echo '<tr><td>#' . esc_html( $row['entry_id'] ) . '</td>';
				echo '<td><a href="' . esc_url( Sync_Failure_Alerts_Notifier::entries_url( $row['form_id'] ) ) . '">' . esc_html( Sync_Failure_Alerts_Notifier::form_name( $row['form_id'] ) ) . '</a></td>';
				echo '<td>' . esc_html( Sync_Failure_Alerts_Notifier::problem_label( $row['state'] ) ) . ( '' !== $row['detail'] ? '<br><small>' . esc_html( $row['detail'] ) . '</small>' : '' ) . '</td>';
				echo '<td>' . esc_html( wp_date( 'Y-m-d H:i', strtotime( $row['first_seen'] . ' UTC' ) ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html__( 'Settings', 'sync-failure-alerts' ) . '</h2>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'sync-failure-alerts' );
		$name = Sync_Failure_Alerts_Settings::OPTION;
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="el-emails">' . esc_html__( 'Alert emails', 'sync-failure-alerts' ) . '</label></th><td><input id="el-emails" class="regular-text" name="' . esc_attr( $name ) . '[alert_emails]" value="' . esc_attr( $settings['alert_emails'] ) . '"><p class="description">' . esc_html__( 'Up to 5 addresses, separated by commas.', 'sync-failure-alerts' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="el-grace">' . esc_html__( 'Wait time (minutes)', 'sync-failure-alerts' ) . '</label></th><td><input id="el-grace" type="number" min="5" max="1440" name="' . esc_attr( $name ) . '[grace_minutes]" value="' . esc_attr( $settings['grace_minutes'] ) . '"><p class="description">' . esc_html__( 'How long to wait for a HubSpot result before reporting that none was recorded.', 'sync-failure-alerts' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Daily summary', 'sync-failure-alerts' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name ) . '[daily_summary]" value="1"' . checked( 1, $settings['daily_summary'], false ) . '> ' . esc_html__( 'Email a daily report, even when nothing is wrong', 'sync-failure-alerts' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="el-forms">' . esc_html__( 'Always monitor form IDs', 'sync-failure-alerts' ) . '</label></th><td><input id="el-forms" class="regular-text" name="' . esc_attr( $name ) . '[extra_form_ids]" value="' . esc_attr( implode( ', ', $settings['extra_form_ids'] ) ) . '"><p class="description">' . esc_html__( 'Forms that have ever recorded a HubSpot result are monitored automatically. List form IDs here so a form that never records any HubSpot result is reported too.', 'sync-failure-alerts' ) . '</p></td></tr>';
		echo '</tbody></table>';
		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'What this plugin can and cannot tell you', 'sync-failure-alerts' ) . '</h2><ul style="list-style:disc;padding-left:20px;max-width:760px">';
		echo '<li>' . esc_html__( 'It reads the result Forminator recorded when it sent each saved entry to HubSpot. It does not contact HubSpot itself.', 'sync-failure-alerts' ) . '</li>';
		echo '<li>' . esc_html__( 'It cannot see enquiries that failed before Forminator saved them, HubSpot notification emails, or whether anyone followed up.', 'sync-failure-alerts' ) . '</li>';
		echo '<li>' . esc_html__( 'It stores only entry IDs, form IDs, states and short error text. No form field values are copied or sent anywhere.', 'sync-failure-alerts' ) . '</li>';
		echo '</ul></div>';
	}
}
