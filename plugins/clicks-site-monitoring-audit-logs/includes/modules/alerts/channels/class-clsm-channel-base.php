<?php
/**
 * Abstract base class for notification channels.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Alerts\Channels
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Channel_Base
 *
 * Provides logging helper and defines abstract interface for channels.
 */
abstract class CLSM_Channel_Base {

	/**
	 * Send alert.
	 *
	 * @param string $event_type
	 * @param string $message
	 * @param array  $meta
	 * @return bool
	 */
	abstract public function send( $event_type, $message, $meta = array() );

	/**
	 * Log the outcome of an alert delivery.
	 *
	 * @param string $channel          email, slack, discord, webhook
	 * @param string $event_type
	 * @param mixed  $payload
	 * @param string $status           sent, failed
	 * @param string $response_summary Optional details or raw response.
	 * @return bool
	 */
	protected function log_delivery( $channel, $event_type, $payload, $status, $response_summary = '' ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_alert_log';
		$now        = current_time( 'mysql', 1 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			$table_name,
			array(
				'channel'          => $channel,
				'event_type'       => $event_type,
				'payload'          => wp_json_encode( $payload ),
				'status'           => $status,
				'response_summary' => $response_summary ? substr( $response_summary, 0, 5000 ) : null,
				'created_at'       => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $inserted !== false;
	}
}



