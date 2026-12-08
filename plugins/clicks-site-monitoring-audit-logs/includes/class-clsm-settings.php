<?php
/**
 * Settings and options wrapper.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Settings
 *
 * Manages plugin settings and configuration defaults.
 */
class CLSM_Settings {

	/**
	 * Get all default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'retention_cron'             => 30,
			'retention_error'            => 30,
			'retention_activity'         => 30,
			'retention_alert'            => 30,
			'min_role'                   => 'manage_options',
			'delete_data_on_uninstall'   => 0,
			'velocity_limit'             => 5,
			'velocity_window'            => 10,
			'email_addresses'            => get_option( 'admin_email' ),
			'slack_webhook'              => '',
			'discord_webhook'            => '',
			'webhook_url'                => '',
			'digest_enabled_email'       => 0,
			'digest_interval_email'      => 'daily', // hourly, daily
			'digest_enabled_slack'       => 0,
			'digest_interval_slack'      => 'daily',
			'digest_enabled_discord'     => 0,
			'digest_interval_discord'    => 'daily',
			'digest_enabled_webhook'     => 0,
			'digest_interval_webhook'    => 'daily',
		);
	}

	/**
	 * Retrieve a setting value, falling back to default if not set.
	 *
	 * @param string $key Settings key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$settings = get_option( 'clsm_settings', array() );
		$defaults = self::get_defaults();

		if ( isset( $settings[ $key ] ) ) {
			return $settings[ $key ];
		}

		return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
	}

	/**
	 * Retrieve all settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$settings = get_option( 'clsm_settings', array() );
		return wp_parse_args( $settings, self::get_defaults() );
	}

	/**
	 * Update settings.
	 *
	 * @param array $new_settings Settings to update.
	 * @return bool
	 */
	public static function update_all( $new_settings ) {
		$sanitized = self::sanitize_settings( $new_settings );
		return update_option( 'clsm_settings', $sanitized );
	}

	/**
	 * Sanitize and validate settings array.
	 *
	 * @param array $input Raw input.
	 * @return array Sanitized output.
	 */
	public static function sanitize_settings( $input ) {
		$output   = array();
		$defaults = self::get_defaults();

		// Retention settings (integers >= 1)
		$retention_keys = array( 'retention_cron', 'retention_error', 'retention_activity', 'retention_alert' );
		foreach ( $retention_keys as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$val = absint( $input[ $key ] );
				$output[ $key ] = ( $val > 0 ) ? $val : $defaults[ $key ];
			} else {
				$output[ $key ] = $defaults[ $key ];
			}
		}

		// Capability role settings
		$allowed_roles = array( 'manage_options', 'edit_others_posts', 'edit_posts' );
		if ( isset( $input['min_role'] ) && in_array( $input['min_role'], $allowed_roles, true ) ) {
			$output['min_role'] = $input['min_role'];
		} else {
			$output['min_role'] = $defaults['min_role'];
		}

		// Uninstall clean up setting (checkbox)
		$output['delete_data_on_uninstall'] = isset( $input['delete_data_on_uninstall'] ) ? 1 : 0;

		// Velocity limit & window (integers >= 1)
		$output['velocity_limit']  = isset( $input['velocity_limit'] ) ? max( 1, absint( $input['velocity_limit'] ) ) : $defaults['velocity_limit'];
		$output['velocity_window'] = isset( $input['velocity_window'] ) ? max( 1, absint( $input['velocity_window'] ) ) : $defaults['velocity_window'];

		// Webhook URLs
		$output['slack_webhook']   = isset( $input['slack_webhook'] ) ? esc_url_raw( trim( $input['slack_webhook'] ) ) : '';
		$output['discord_webhook'] = isset( $input['discord_webhook'] ) ? esc_url_raw( trim( $input['discord_webhook'] ) ) : '';
		$output['webhook_url']     = isset( $input['webhook_url'] ) ? esc_url_raw( trim( $input['webhook_url'] ) ) : '';

		// Email address list sanitization
		if ( isset( $input['email_addresses'] ) ) {
			$emails = explode( ',', $input['email_addresses'] );
			$sanitized_emails = array();
			foreach ( $emails as $email ) {
				$email = sanitize_email( trim( $email ) );
				if ( is_email( $email ) ) {
					$sanitized_emails[] = $email;
				}
			}
			$output['email_addresses'] = implode( ', ', $sanitized_emails );
		} else {
			$output['email_addresses'] = $defaults['email_addresses'];
		}

		// Digests settings
		$channels = array( 'email', 'slack', 'discord', 'webhook' );
		foreach ( $channels as $channel ) {
			$enabled_key  = "digest_enabled_{$channel}";
			$interval_key = "digest_interval_{$channel}";

			$output[ $enabled_key ]  = isset( $input[ $enabled_key ] ) ? 1 : 0;
			$output[ $interval_key ] = ( isset( $input[ $interval_key ] ) && in_array( $input[ $interval_key ], array( 'hourly', 'daily' ), true ) ) ? $input[ $interval_key ] : $defaults[ $interval_key ];
		}

		return $output;
	}
}



