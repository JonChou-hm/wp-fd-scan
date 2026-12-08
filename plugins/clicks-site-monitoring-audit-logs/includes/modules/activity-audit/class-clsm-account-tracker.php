<?php
/**
 * User account audit tracker.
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
 * Class CLSM_Account_Tracker
 *
 * Tracks changes to user accounts, roles, registrations, and password resets.
 */
class CLSM_Account_Tracker {

	/**
	 * Log user role changes.
	 *
	 * @param int    $user_id
	 * @param string $role
	 * @param array  $old_roles
	 */
	public function log_role_change( $user_id, $role, $old_roles ) {
		global $wpdb;

		// Prevent infinite loops if set_user_role fires recursively
		static $in_progress = false;
		if ( $in_progress ) {
			return;
		}
		$in_progress = true;

		$table_name  = $wpdb->prefix . 'clsm_activity_log';
		$actor_id    = get_current_user_id();
		$target_user = get_userdata( $user_id );
		$actor_user  = get_userdata( $actor_id );

		if ( ! $target_user ) {
			$in_progress = false;
			return;
		}

		$old_roles_str = ! empty( $old_roles ) ? implode( ', ', $old_roles ) : 'none';
		$now           = current_time( 'mysql', 1 );

		$desc = sprintf(
			/* translators: 1: Actor username, 2: Target username, 3: Old roles, 4: New role */
			__( 'User "%1$s" changed role of "%2$s" from (%3$s) to "%4$s".', 'clicks-site-monitoring-audit-logs' ),
			$actor_user ? $actor_user->user_login : 'System',
			$target_user->user_login,
			$old_roles_str,
			$role
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'     => 'role_changed',
				'user_id'        => $actor_id ? $actor_id : null,
				'target_user_id' => $user_id,
				'ip_address'     => $this->get_ip_address(),
				'user_agent'     => $this->get_user_agent(),
				'description'    => $desc,
				'meta'           => wp_json_encode( array( 'old_roles' => $old_roles, 'new_role' => $role ) ),
				'created_at'     => $now,
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		// If user becomes an admin, trigger alert
		if ( $role === 'administrator' ) {
			CLSM_Alert_Manager::trigger_alert(
				'admin_created',
				sprintf(
					/* translators: 1: Target username, 2: Actor username */
					__( 'User "%1$s" promoted to Administrator by actor "%2$s".', 'clicks-site-monitoring-audit-logs' ),
					$target_user->user_login,
					$actor_user ? $actor_user->user_login : 'System'
				),
				array(
					'target_user' => $target_user->user_login,
					'actor'       => $actor_user ? $actor_user->user_login : 'System',
				)
			);
		}

		$in_progress = false;
	}

	/**
	 * Log user registrations.
	 *
	 * @param int $user_id
	 */
	public function log_user_registration( $user_id ) {
		global $wpdb;

		$table_name  = $wpdb->prefix . 'clsm_activity_log';
		$actor_id    = get_current_user_id();
		$target_user = get_userdata( $user_id );

		if ( ! $target_user ) {
			return;
		}

		$role = ! empty( $target_user->roles ) ? implode( ', ', $target_user->roles ) : 'subscriber';
		$now  = current_time( 'mysql', 1 );

		$desc = sprintf(
			/* translators: 1: New username, 2: User role */
			__( 'New user "%1$s" registered with role "%2$s".', 'clicks-site-monitoring-audit-logs' ),
			$target_user->user_login,
			$role
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'     => 'user_registered',
				'user_id'        => $actor_id ? $actor_id : null,
				'target_user_id' => $user_id,
				'ip_address'     => $this->get_ip_address(),
				'user_agent'     => $this->get_user_agent(),
				'description'    => $desc,
				'meta'           => wp_json_encode( array( 'role' => $role ) ),
				'created_at'     => $now,
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		// If registering as admin, trigger alert
		if ( in_array( 'administrator', (array) $target_user->roles, true ) ) {
			CLSM_Alert_Manager::trigger_alert(
				'admin_created',
				sprintf(
					/* translators: %s: New admin username */
					__( 'New Administrator account created: "%s".', 'clicks-site-monitoring-audit-logs' ),
					$target_user->user_login
				),
				array(
					'target_user' => $target_user->user_login,
					'actor'       => 'Registration',
				)
			);
		}
	}

	/**
	 * Log password reset event.
	 *
	 * @param WP_User $user
	 * @param string  $new_pass
	 */
	public function log_password_reset( $user, $new_pass ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_activity_log';
		$actor_id   = get_current_user_id();
		$now        = current_time( 'mysql', 1 );

		$desc = sprintf(
			/* translators: 1: Username whose password was reset */
			__( 'Password reset for user "%1$s".', 'clicks-site-monitoring-audit-logs' ),
			$user->user_login
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table_name,
			array(
				'event_type'     => 'password_reset',
				'user_id'        => $actor_id ? $actor_id : null,
				'target_user_id' => $user->ID,
				'ip_address'     => $this->get_ip_address(),
				'user_agent'     => $this->get_user_agent(),
				'description'    => $desc,
				'created_at'     => $now,
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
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



