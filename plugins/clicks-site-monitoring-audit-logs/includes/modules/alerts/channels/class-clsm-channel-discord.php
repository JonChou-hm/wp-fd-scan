<?php
/**
 * Discord notification channel.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Alerts\Channels
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/channels/class-clsm-channel-base.php';

/**
 * Class CLSM_Channel_Discord
 *
 * Formats and dispatches alerts to Discord via webhooks.
 */
class CLSM_Channel_Discord extends CLSM_Channel_Base {

	/**
	 * Send alert.
	 *
	 * @param string $event_type
	 * @param string $message
	 * @param array  $meta
	 * @return bool
	 */
	public function send( $event_type, $message, $meta = array() ) {
		$webhook = CLSM_Settings::get( 'discord_webhook' );
		if ( empty( $webhook ) ) {
			return false;
		}

		$site_name = get_bloginfo( 'name' );
		$site_url  = home_url();

		// Colors: Red for fatals, Orange/Yellow for security, Blue for others
		$color = 3447003; // Blue
		if ( strpos( $event_type, 'fatal' ) !== false || strpos( $event_type, 'failed' ) !== false ) {
			$color = 15158332; // Red
		} elseif ( strpos( $event_type, 'suspicious' ) !== false || strpos( $event_type, 'role' ) !== false ) {
			$color = 15105570; // Orange
		}

		$fields = array(
			array(
				'name'   => esc_html__( 'Site Name', 'clicks-site-monitoring-audit-logs' ),
				'value'  => esc_html( $site_name ),
				'inline' => true,
			),
			array(
				'name'   => esc_html__( 'Site URL', 'clicks-site-monitoring-audit-logs' ),
				'value'  => esc_url( $site_url ),
				'inline' => true,
			),
			array(
				'name'   => esc_html__( 'Event Type', 'clicks-site-monitoring-audit-logs' ),
				'value'  => sprintf( '`%s`', esc_html( $event_type ) ),
				'inline' => true,
			),
		);

		// Add meta fields
		if ( ! empty( $meta ) ) {
			foreach ( $meta as $key => $value ) {
				if ( is_scalar( $value ) && count( $fields ) < 25 ) {
					$fields[] = array(
						'name'   => esc_html( ucwords( str_replace( array( '_', '-' ), ' ', $key ) ) ),
						'value'  => esc_html( $value ),
						'inline' => true,
					);
				}
			}
		}

		$payload = array(
			'embeds' => array(
				array(
					'title'       => '🚨 Clicks Site Monitoring and Audit Logs Alert',
					'description' => esc_html( $message ),
					'color'       => $color,
					'fields'      => $fields,
					'timestamp'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
			),
		);

		$response = wp_remote_post(
			$webhook,
			array(
				'method'      => 'POST',
				'timeout'     => 15,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => true,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $payload ),
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->log_delivery( 'discord', $event_type, $payload, 'failed', $response->get_error_message() );
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			$this->log_delivery( 'discord', $event_type, $payload, 'sent', sprintf( 'Response code: %d', $code ) );
			return true;
		} else {
			$this->log_delivery( 'discord', $event_type, $payload, 'failed', sprintf( 'Response code: %1$d. Body: %2$s', $code, $body ) );
			return false;
		}
	}
}




