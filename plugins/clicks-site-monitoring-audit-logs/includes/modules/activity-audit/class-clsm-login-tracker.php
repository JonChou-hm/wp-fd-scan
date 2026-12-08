<?php
/**
 * Login activity tracker.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Activity_Audit
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Login_Tracker
 *
 * Tracks successful and failed logins, and checks velocity limits.
 */
class CLSM_Login_Tracker {

	/**
	 * Log a successful login.
	 *
	 * @param string  $user_login
	 * @param WP_User $user
	 */
	public function log_login_success( $user_login, $user ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$ip         = $this->get_ip_address();
		$ua         = $this->get_user_agent();
		$now        = current_time( 'mysql', 1 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type' => 'login_success',
				'user_id'    => $user->ID,
				'ip_address' => $ip,
				'user_agent' => $ua,
				/* translators: %s: User login name */
				'description'=> sprintf( __( 'User "%s" logged in successfully.', 'clicks-site-monitoring-audit-logs' ), $user_login ),
				'created_at' => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Log a failed login and check velocity.
	 *
	 * @param string $username
	 */
	public function log_login_failed( $username ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$ip         = $this->get_ip_address();
		$ua         = $this->get_user_agent();
		$now        = current_time( 'mysql', 1 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type' => 'login_failed',
				'ip_address' => $ip,
				'user_agent' => $ua,
				/* translators: %s: Username attempted */
				'description'=> sprintf( __( 'Failed login attempt with username "%s".', 'clicks-site-monitoring-audit-logs' ), $username ),
				'meta'       => wp_json_encode( array( 'attempted_username' => $username ) ),
				'created_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		$this->check_velocity( $ip, $username );
	}

	/**
	 * Check failed login velocity for security flags.
	 *
	 * @param string $ip
	 * @param string $username
	 */
	private function check_velocity( $ip, $username ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$limit      = CLSM_Settings::get( 'velocity_limit' );
		$window     = CLSM_Settings::get( 'velocity_window' );

		$time_ago = gmdate( 'Y-m-d H:i:s', time() - ( $window * MINUTE_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$failed_count = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT COUNT(id) FROM " . esc_sql( $table_name ) . " WHERE event_type = 'login_failed' AND ip_address = %s AND created_at >= %s",
				$ip,
				$time_ago
			)
		);

		if ( $failed_count >= $limit ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$already_flagged = $wpdb->get_var(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare(
					"SELECT id FROM " . esc_sql( $table_name ) . " WHERE event_type = 'suspicious_login' AND ip_address = %s AND created_at >= %s LIMIT 1",
					$ip,
					$time_ago
				)
			);

			if ( ! $already_flagged ) {
				$now = current_time( 'mysql', 1 );
				$desc = sprintf(
					/* translators: 1: Number of failed attempts, 2: Window minutes, 3: IP Address */
					__( 'Suspicious activity detected: %1$d failed logins within %2$d minutes from IP %3$s.', 'clicks-site-monitoring-audit-logs' ),
					$failed_count,
					$window,
					$ip
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$table_name,
					array(
						'event_type' => 'suspicious_login',
						'ip_address' => $ip,
						'user_agent' => $this->get_user_agent(),
						'description'=> $desc,
						'meta'       => wp_json_encode( array( 'failed_count' => $failed_count, 'window' => $window ) ),
						'created_at' => $now,
					),
					array( '%s', '%s', '%s', '%s', '%s', '%s' )
				);

				// Trigger alert
				CLSM_Alert_Manager::trigger_alert(
					'suspicious_login',
					$desc,
					array(
						'ip_address'   => $ip,
						'failed_count' => $failed_count,
						'window'       => $window,
					)
				);
			}
		}
	}

	/**
	 * Helper to safely retrieve IP address.
	 *
	 * @return string
	 */
	private function get_ip_address() {
		$ip_keys = array( 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR' );
		foreach ( $ip_keys as $key ) {
			if ( array_key_exists( $key, $_SERVER ) === true ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$server_val = wp_unslash( $_SERVER[ $key ] );
				foreach ( explode( ',', $server_val ) as $ip ) {
					$ip = sanitize_text_field( trim( $ip ) );
					if ( filter_var( $ip, FILTER_VALIDATE_IP ) !== false ) {
						return $ip;
					}
				}
			}
		}
		return '0.0.0.0';
	}

	/**
	 * Helper to get User Agent.
	 *
	 * @return string
	 */
	private function get_user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : 'unknown';
	}
}



