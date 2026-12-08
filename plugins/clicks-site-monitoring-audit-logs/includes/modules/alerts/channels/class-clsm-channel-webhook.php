<?php
/**
 * Generic Webhook notification channel.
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
 * Class CLSM_Channel_Webhook
 *
 * Dispatches generic webhook notifications containing raw JSON payloads.
 */
class CLSM_Channel_Webhook extends CLSM_Channel_Base {

	/**
	 * Send alert.
	 *
	 * @param string $event_type
	 * @param string $message
	 * @param array  $meta
	 * @return bool
	 */
	public function send( $event_type, $message, $meta = array() ) {
		$webhook = CLSM_Settings::get( 'webhook_url' );
		if ( empty( $webhook ) ) {
			return false;
		}

		$payload = array(
			'event_type' => $event_type,
			'message'    => $message,
			'site_name'  => get_bloginfo( 'name' ),
			'site_url'   => home_url(),
			'timestamp'  => gmdate( 'Y-m-d H:i:s' ),
			'meta'       => $meta,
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
			$this->log_delivery( 'webhook', $event_type, $payload, 'failed', $response->get_error_message() );
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			$this->log_delivery( 'webhook', $event_type, $payload, 'sent', sprintf( 'Response code: %d', $code ) );
			return true;
		} else {
			$this->log_delivery( 'webhook', $event_type, $payload, 'failed', sprintf( 'Response code: %1$d. Body: %2$s', $code, $body ) );
			return false;
		}
	}
}




