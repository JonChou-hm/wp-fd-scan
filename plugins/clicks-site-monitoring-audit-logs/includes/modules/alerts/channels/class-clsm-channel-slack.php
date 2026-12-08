<?php
/**
 * Slack notification channel.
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
 * Class CLSM_Channel_Slack
 *
 * Formats and dispatches alerts to Slack via webhook.
 */
class CLSM_Channel_Slack extends CLSM_Channel_Base {

	/**
	 * Send alert.
	 *
	 * @param string $event_type
	 * @param string $message
	 * @param array  $meta
	 * @return bool
	 */
	public function send( $event_type, $message, $meta = array() ) {
		$webhook = CLSM_Settings::get( 'slack_webhook' );
		if ( empty( $webhook ) ) {
			return false;
		}

		$site_name = get_bloginfo( 'name' );
		$site_url  = home_url();

		// Construct message blocks
		$fields = array(
			array(
				'type' => 'mrkdwn',
				'text' => sprintf( "*Site:*\n<%1$s|%2$s>", esc_url( $site_url ), esc_html( $site_name ) ),
			),
			array(
				'type' => 'mrkdwn',
				'text' => sprintf( "*Event Type:*\n`%s`", esc_html( $event_type ) ),
			),
		);

		// Format meta as fields if present
		$meta_text = '';
		if ( ! empty( $meta ) ) {
			foreach ( $meta as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$meta_text .= sprintf( "*%1$s:* %2$s\n", esc_html( ucwords( str_replace( array( '_', '-' ), ' ', $key ) ) ), esc_html( $value ) );
				}
			}
		}

		$blocks = array(
			array(
				'type' => 'header',
				'text' => array(
					'type' => 'plain_text',
					'text' => '🚨 Clicks Site Monitoring and Audit Logs Alert',
					'emoji'=> true,
				),
			),
			array(
				'type' => 'section',
				'text' => array(
					'type' => 'mrkdwn',
					'text' => sprintf( "*Details:*\n%s", esc_html( $message ) ),
				),
			),
			array(
				'type' => 'section',
				'fields' => $fields,
			),
		);

		if ( ! empty( $meta_text ) ) {
			$blocks[] = array(
				'type' => 'section',
				'text' => array(
					'type' => 'mrkdwn',
					'text' => sprintf( "*Meta Metadata:*\n%s", $meta_text ),
				),
			);
		}

		$payload = array(
			'text'   => sprintf( 'Clicks Site Monitoring and Audit Logs Alert: %s', $message ),
			'blocks' => $blocks,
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
			$this->log_delivery( 'slack', $event_type, $payload, 'failed', $response->get_error_message() );
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			$this->log_delivery( 'slack', $event_type, $payload, 'sent', sprintf( 'Response code: %d', $code ) );
			return true;
		} else {
			$this->log_delivery( 'slack', $event_type, $payload, 'failed', sprintf( 'Response code: %1$d. Body: %2$s', $code, $body ) );
			return false;
		}
	}
}




