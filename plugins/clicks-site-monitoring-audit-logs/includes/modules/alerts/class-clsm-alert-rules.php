<?php
/**
 * Alert rules setting repository.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Alerts
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Alert_Rules
 *
 * Checks which categories of events should trigger notifications.
 */
class CLSM_Alert_Rules {

	/**
	 * Default alert rules (1 = enabled, 0 = disabled).
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'cron_failed'       => 1,
			'cron_missed'       => 1,
			'php_fatal'         => 1,
			'suspicious_login'  => 1,
			'admin_created'     => 1,
			'plugin_theme'      => 0,
			'user_switching'    => 0,
		);
	}

	/**
	 * Check if alert rule is enabled.
	 *
	 * @param string $rule Rule key.
	 * @return bool
	 */
	public static function is_enabled( $rule ) {
		$rules = get_option( 'clsm_alert_rules', array() );
		$defaults = self::get_defaults();

		if ( isset( $rules[ $rule ] ) ) {
			return (bool) $rules[ $rule ];
		}

		return isset( $defaults[ $rule ] ) ? (bool) $defaults[ $rule ] : false;
	}

	/**
	 * Get all active alert rules.
	 *
	 * @return array
	 */
	public static function get_all() {
		$rules = get_option( 'clsm_alert_rules', array() );
		return wp_parse_args( $rules, self::get_defaults() );
	}

	/**
	 * Save alert rules.
	 *
	 * @param array $input Raw rules.
	 */
	public static function save( $input ) {
		$defaults = self::get_defaults();
		$sanitized = array();

		foreach ( $defaults as $key => $default_val ) {
			$sanitized[ $key ] = isset( $input[ $key ] ) ? 1 : 0;
		}

		update_option( 'clsm_alert_rules', $sanitized );
	}
}



