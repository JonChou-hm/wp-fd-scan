<?php
/**
 * Digest alert dispatcher.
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
 * Class CLSM_Digest
 *
 * Aggregates queued alerts and dispatches them on a schedule.
 */
class CLSM_Digest {

	/**
	 * Run digest dispatch checks.
	 */
	public function dispatch() {
		$now = time();

		$last_hourly = get_option( 'clsm_last_digest_hourly', 0 );
		$last_daily  = get_option( 'clsm_last_digest_daily', 0 );

		$run_hourly = ( $now - $last_hourly ) >= ( HOUR_IN_SECONDS - 60 );
		$run_daily  = ( $now - $last_daily ) >= ( DAY_IN_SECONDS - 120 );

		if ( $run_hourly ) {
			$this->process_digests_for_interval( 'hourly' );
			update_option( 'clsm_last_digest_hourly', $now );
		}

		if ( $run_daily ) {
			$this->process_digests_for_interval( 'daily' );
			update_option( 'clsm_last_digest_daily', $now );
		}
	}

	/**
	 * Process queued digests for a specific interval.
	 *
	 * @param string $interval hourly or daily.
	 */
	private function process_digests_for_interval( $interval ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_alert_log';
		$channels   = array( 'email', 'slack', 'discord', 'webhook' );

		foreach ( $channels as $channel ) {
			// Verify if digest is enabled for this channel and matches this interval
			$enabled  = (bool) CLSM_Settings::get( "digest_enabled_{$channel}" );
			$cfg_int  = CLSM_Settings::get( "digest_interval_{$channel}" );

			if ( ! $enabled || $cfg_int !== $interval ) {
				continue;
			}

			// Get all queued items for this channel
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$queued_items = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare(
					"SELECT * FROM " . esc_sql( $table_name ) . " WHERE channel = %s AND status = 'queued' ORDER BY id ASC",
					$channel
				)
			);

			if ( empty( $queued_items ) ) {
				continue;
			}

			// Build digest message
			$digest_content = $this->build_digest_message( $queued_items, $interval );

			// Send digest
			$channel_instance = CLSM_Alert_Manager::get_channel_instance( $channel );
			if ( $channel_instance ) {
				$sent = $channel_instance->send(
					"digest_{$interval}",
					$digest_content,
					array( 'items_count' => count( $queued_items ) )
				);

				if ( $sent ) {
					// Mark queued logs as 'sent'
					$ids = wp_list_pluck( $queued_items, 'id' );
					$ids_placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					$wpdb->query( $wpdb->prepare( "UPDATE " . esc_sql( $table_name ) . " SET status = 'sent' WHERE id IN ($ids_placeholders)", $ids ) );
				}
			}
		}
	}

	/**
	 * Compile list of alerts into a readable text message.
	 *
	 * @param array  $items
	 * @param string $interval
	 * @return string
	 */
	private function build_digest_message( $items, $interval ) {
		$summary = array();
		$details = '';

		foreach ( $items as $item ) {
			// Group counts by event type
			if ( ! isset( $summary[ $item->event_type ] ) ) {
				$summary[ $item->event_type ] = 0;
			}
			$summary[ $item->event_type ]++;

			$payload = json_decode( $item->payload, true );
			$msg = isset( $payload['message'] ) ? $payload['message'] : '';
			$details .= sprintf( "[%1$s] %2$s\n", esc_html( $item->event_type ), esc_html( $msg ) );
		}

		$header = sprintf(
			/* translators: 1: Interval (Hourly/Daily), 2: Total number of alerts */
			__( "Clicks Site Monitoring and Audit Logs %1\$s Digest Summary (%2\$d alert events total):\n\n", 'clicks-site-monitoring-audit-logs' ),
			ucfirst( $interval ),
			count( $items )
		);

		$summary_text = __( "Event Counts:\n", 'clicks-site-monitoring-audit-logs' );
		foreach ( $summary as $type => $count ) {
			$summary_text .= sprintf( "- %1\$s: %2\$d\n", esc_html( $type ), absint( $count ) );
		}

		$summary_text .= "\n" . __( "Event Logs:\n", 'clicks-site-monitoring-audit-logs' );

		return $header . $summary_text . $details;
	}
}



