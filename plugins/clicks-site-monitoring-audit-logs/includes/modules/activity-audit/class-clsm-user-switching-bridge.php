<?php
/**
 * User Switching plugin integration bridge.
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
 * Class CLSM_User_Switching_Bridge
 *
 * Catches user switching events and logs them in the audit trail.
 */
class CLSM_User_Switching_Bridge {

	/**
	 * Log when an administrator switches to another user account.
	 *
	 * @param int $user_id     The ID of the user being switched to.
	 * @param int $old_user_id The ID of the user switching.
	 */
	public function log_switch_to( $user_id, $old_user_id ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$target     = get_userdata( $user_id );
		$actor      = get_userdata( $old_user_id );

		if ( ! $target || ! $actor ) {
			return;
		}

		$now  = current_time( 'mysql', 1 );
		$desc = sprintf(
			/* translators: 1: Actor username, 2: Target username */
			__( 'User "%1$s" switched to impersonate user "%2$s".', 'clicks-site-monitoring-audit-logs' ),
			$actor->user_login,
			$target->user_login
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'     => 'user_switch',
				'user_id'        => $old_user_id,
				'target_user_id' => $user_id,
				'ip_address'     => $this->get_ip_address(),
				'user_agent'     => $this->get_user_agent(),
				'description'    => $desc,
				'meta'           => wp_json_encode( array( 'action' => 'switch_to' ) ),
				'created_at'     => $now,
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		CLSM_Alert_Manager::trigger_alert(
			'user_switching',
			$desc,
			array(
				'actor'  => $actor->user_login,
				'target' => $target->user_login,
				'action' => 'switch_to',
			)
		);
	}

	/**
	 * Log when an administrator switches back to their own account.
	 *
	 * @param int $user_id     The ID of the user switching back to (the admin).
	 * @param int $old_user_id The ID of the user being switched away from.
	 */
	public function log_switch_back( $user_id, $old_user_id ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$target     = get_userdata( $old_user_id ); // The impersonated user
		$actor      = get_userdata( $user_id );     // The admin switching back

		if ( ! $target || ! $actor ) {
			return;
		}

		$now  = current_time( 'mysql', 1 );
		$desc = sprintf(
			/* translators: 1: Actor username, 2: Target username */
			__( 'User "%1$s" switched back from impersonating "%2$s".', 'clicks-site-monitoring-audit-logs' ),
			$actor->user_login,
			$target->user_login
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'     => 'user_switch_back',
				'user_id'        => $user_id,
				'target_user_id' => $old_user_id,
				'ip_address'     => $this->get_ip_address(),
				'user_agent'     => $this->get_user_agent(),
				'description'    => $desc,
				'meta'           => wp_json_encode( array( 'action' => 'switch_back' ) ),
				'created_at'     => $now,
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		CLSM_Alert_Manager::trigger_alert(
			'user_switching',
			$desc,
			array(
				'actor'  => $actor->user_login,
				'target' => $target->user_login,
				'action' => 'switch_back',
			)
		);
	}

	/**
	 * Retrieve IP.
	 */
	private function get_ip_address() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	}

	/**
	 * Retrieve User Agent.
	 */
	private function get_user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : 'unknown';
	}
}



