<?php
/**
 * Alert dispatch manager.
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
 * Class CLSM_Alert_Manager
 *
 * Manages sending alerts to channels or queueing them for digests.
 */
class CLSM_Alert_Manager {

	/**
	 * Send alert to all active channels.
	 *
	 * @param string $rule_key Category rule key (e.g. 'php_fatal').
	 * @param string $message  Description text of the alert.
	 * @param array  $meta     Optional payload metadata.
	 */
	public static function trigger_alert( $rule_key, $message, $meta = array() ) {
		// 1. Check if the alert rule is enabled
		if ( ! CLSM_Alert_Rules::is_enabled( $rule_key ) ) {
			return;
		}

		$channels = array( 'email', 'slack', 'discord', 'webhook' );

		foreach ( $channels as $channel ) {
			// Check if channel is configured
			if ( ! self::is_channel_configured( $channel ) ) {
				continue;
			}

			// Check if digest is enabled for this channel
			$digest_enabled = (bool) CLSM_Settings::get( "digest_enabled_{$channel}" );

			if ( $digest_enabled ) {
				// Queue it for digest
				self::queue_for_digest( $channel, $rule_key, $message, $meta );
			} else {
				// Send immediately
				self::send_immediate( $channel, $rule_key, $message, $meta );
			}
		}
	}

	/**
	 * Check if a channel has settings configured.
	 *
	 * @param string $channel
	 * @return bool
	 */
	private static function is_channel_configured( $channel ) {
		switch ( $channel ) {
			case 'email':
				return ! empty( CLSM_Settings::get( 'email_addresses' ) );
			case 'slack':
				return ! empty( CLSM_Settings::get( 'slack_webhook' ) );
			case 'discord':
				return ! empty( CLSM_Settings::get( 'discord_webhook' ) );
			case 'webhook':
				return ! empty( CLSM_Settings::get( 'webhook_url' ) );
		}
		return false;
	}

	/**
	 * Save alert as 'queued' to be dispatched by digest cron.
	 */
	private static function queue_for_digest( $channel, $event_type, $message, $meta ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_alert_log';
		$now        = current_time( 'mysql', 1 );

		$payload = array(
			'message' => $message,
			'meta'    => $meta,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table_name,
			array(
				'channel'    => $channel,
				'event_type' => $event_type,
				'payload'    => wp_json_encode( $payload ),
				'status'     => 'queued',
				'created_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Send alert immediately.
	 */
	private static function send_immediate( $channel, $event_type, $message, $meta ) {
		$inst = self::get_channel_instance( $channel );
		if ( $inst ) {
			$inst->send( $event_type, $message, $meta );
		}
	}

	/**
	 * Retrieve a channel instance by key.
	 *
	 * @param string $channel
	 * @return CLSM_Channel_Base|bool
	 */
	public static function get_channel_instance( $channel ) {
		switch ( $channel ) {
			case 'email':
				require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/channels/class-clsm-channel-email.php';
				return new CLSM_Channel_Email();
			case 'slack':
				require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/channels/class-clsm-channel-slack.php';
				return new CLSM_Channel_Slack();
			case 'discord':
				require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/channels/class-clsm-channel-discord.php';
				return new CLSM_Channel_Discord();
			case 'webhook':
				require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/channels/class-clsm-channel-webhook.php';
				return new CLSM_Channel_Webhook();
		}
		return false;
	}
}




