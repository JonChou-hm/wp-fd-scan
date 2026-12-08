<?php
/**
 * Webhook Action
 *
 * Sends form data to external webhook URL.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Actions;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class WebhookAction
 *
 * Handles webhook POST action.
 */
class WebhookAction extends AbstractAction {

	/**
	 * Get action identifier.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'webhook';
	}

	/**
	 * Get action display label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Webhook', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Run the webhook action.
	 *
	 * @param FormRecord  $record  Form submission record.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	public function run( FormRecord $record, AjaxHandler $handler ): void {
		$settings = $record->get_form_settings();

		$webhook_url  = $settings['webhook_url'] ?? array();
		$advanced     = ! empty( $settings['webhook_advanced_data'] ) && 'yes' === $settings['webhook_advanced_data'];

		if ( empty( $webhook_url['url'] ) ) {
			return;
		}

		$url = esc_url_raw( $webhook_url['url'] );

		if ( empty( $url ) ) {
			return;
		}

		// Build request body.
		if ( $advanced ) {
			$body = $this->get_advanced_body( $record );
		} else {
			$body = $this->get_basic_body( $record );
		}

		/**
		 * Filter webhook request body.
		 *
		 * @param array      $body   Request body.
		 * @param FormRecord $record Form record.
		 */
		$body = apply_filters( 'sweipe_forms/webhook/body', $body, $record );

		// Build headers.
		$headers = array(
			'Content-Type' => 'application/json',
		);

		/**
		 * Filter webhook request headers.
		 *
		 * @param array      $headers Request headers.
		 * @param FormRecord $record  Form record.
		 */
		$headers = apply_filters( 'sweipe_forms/webhook/headers', $headers, $record );

		// Send request.
		$response = wp_safe_remote_post(
			$url,
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			$handler->add_admin_error(
				sprintf(
					/* translators: %s: error message */
					__( 'Webhook failed: %s', 'sweipe-widgets-for-elementor' ),
					$response->get_error_message()
				)
			);
			return;
		}

		$response_code = wp_remote_retrieve_response_code( $response );

		if ( $response_code < 200 || $response_code >= 300 ) {
			$handler->add_admin_error(
				sprintf(
					/* translators: %d: HTTP response code */
					__( 'Webhook returned error code: %d', 'sweipe-widgets-for-elementor' ),
					$response_code
				)
			);
		}
	}

	/**
	 * Get basic request body (flat key-value pairs).
	 *
	 * @param FormRecord $record Form record.
	 * @return array
	 */
	private function get_basic_body( FormRecord $record ): array {
		$body = array(
			'form_id'   => $record->get_form_id(),
			'form_name' => $record->get_form_name(),
		);

		foreach ( $record->get_fields() as $field_id => $field ) {
			$value = $field['value'];

			// Flatten arrays to comma-separated string.
			if ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}

			$body[ $field_id ] = $value;
		}

		return $body;
	}

	/**
	 * Get advanced request body (structured data).
	 *
	 * @param FormRecord $record Form record.
	 * @return array
	 */
	private function get_advanced_body( FormRecord $record ): array {
		$fields = array();

		foreach ( $record->get_fields() as $field_id => $field ) {
			$fields[] = array(
				'id'    => $field_id,
				'type'  => $field['type'],
				'label' => $field['label'],
				'value' => $field['value'],
			);
		}

		$meta = $record->get_meta();

		return array(
			'form'   => array(
				'id'   => $record->get_form_id(),
				'name' => $record->get_form_name(),
			),
			'fields' => $fields,
			'meta'   => array(
				'date'       => $meta['date'] ?? '',
				'user_ip'    => $meta['user_ip'] ?? '',
				'user_agent' => $meta['user_agent'] ?? '',
				'referrer'   => $meta['referrer'] ?? '',
				'page_url'   => $meta['page_url'] ?? '',
				'user_id'    => $meta['user_id'] ?? 0,
			),
			'files'  => array_keys( $record->get_files() ),
		);
	}
}
