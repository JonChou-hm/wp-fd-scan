<?php
/**
 * Mock WhatsApp API client for Developer/Test Mode.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\API;

use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class MockWhatsAppClient
 */
final class MockWhatsAppClient implements WhatsAppClientInterface {

	/**
	 * Template name that triggers a simulated send failure.
	 */
	public const FAIL_TEMPLATE = 'mock_fail';

	/**
	 * WABA / phone ID suffix that triggers simulated connection failures.
	 */
	public const FAIL_ID_SUFFIX = '99';

	/**
	 * Recipient suffix that triggers simulated send failures.
	 */
	public const FAIL_PHONE_SUFFIX = '0000';

	/**
	 * WhatsApp Business Account ID.
	 *
	 * @var string
	 */
	private string $waba_id;

	/**
	 * Phone number ID.
	 *
	 * @var string
	 */
	private string $phone_number_id;

	/**
	 * Constructor.
	 *
	 * @param string $waba_id         WABA ID.
	 * @param string $phone_number_id Phone number ID.
	 */
	public function __construct( string $waba_id, string $phone_number_id ) {
		$this->waba_id         = $waba_id;
		$this->phone_number_id = $phone_number_id;
	}

	/**
	 * Verify simulated connection credentials.
	 *
	 * @return APIResponse
	 */
	public function verify_connection(): APIResponse {
		return $this->get_phone_number( $this->phone_number_id );
	}

	/**
	 * Retrieve simulated WABA information.
	 *
	 * @return APIResponse
	 */
	public function get_business_account(): APIResponse {
		if ( $this->should_fail_connection() ) {
			return $this->connection_failure_response();
		}

		$this->log_mock_request( 'get_business_account' );

		return APIResponse::success(
			array(
				'id'          => $this->waba_id,
				'name'        => 'Revenuza Developer Test Business',
				'currency'    => 'INR',
				'timezone_id' => 'Asia/Kolkata',
				'mock'        => true,
			)
		);
	}

	/**
	 * Retrieve simulated phone numbers for the configured WABA.
	 *
	 * @return APIResponse
	 */
	public function get_phone_numbers(): APIResponse {
		if ( $this->should_fail_connection() ) {
			return $this->connection_failure_response();
		}

		$this->log_mock_request( 'get_phone_numbers' );

		return APIResponse::success(
			array(
				'data' => array(
					$this->get_phone_payload(),
				),
				'mock' => true,
			)
		);
	}

	/**
	 * Retrieve simulated phone number details.
	 *
	 * @param string|null $phone_number_id Optional phone number ID override.
	 * @return APIResponse
	 */
	public function get_phone_number( ?string $phone_number_id = null ): APIResponse {
		if ( $this->should_fail_connection() ) {
			return $this->connection_failure_response();
		}

		$this->log_mock_request( 'get_phone_number' );

		$payload = $this->get_phone_payload( $phone_number_id );

		return APIResponse::success( $payload );
	}

	/**
	 * Retrieve simulated message templates.
	 *
	 * @return APIResponse
	 */
	public function get_templates(): APIResponse {
		if ( $this->should_fail_connection() ) {
			return $this->connection_failure_response();
		}

		$this->log_mock_request( 'get_templates' );

		return APIResponse::success(
			array(
				'data' => array(
					array(
						'name'       => 'order_confirmation',
						'language'   => 'en_US',
						'category'   => 'UTILITY',
						'status'     => 'APPROVED',
						'components' => array(
							array(
								'type' => 'BODY',
								'text' => 'Hi {{customer_name}}, order {{order_number}} of {{order_total}} is confirmed for {{store_name}}.',
							),
						),
					),
					array(
						'name'       => 'order_processing',
						'language'   => 'en_US',
						'category'   => 'UTILITY',
						'status'     => 'APPROVED',
						'components' => array(
							array(
								'type' => 'BODY',
								'text' => 'Hi {{customer_name}}, order {{order_number}} status is {{order_status}} on {{store_name}}.',
							),
						),
					),
					array(
						'name'       => 'order_completed',
						'language'   => 'en_US',
						'category'   => 'UTILITY',
						'status'     => 'APPROVED',
						'components' => array(
							array(
								'type' => 'BODY',
								'text' => 'Hi {{customer_name}}, order {{order_number}} of {{order_total}} is completed: {{order_url}}',
							),
						),
					),
					array(
						'name'       => 'hello_world',
						'language'   => 'en_US',
						'category'   => 'UTILITY',
						'status'     => 'APPROVED',
						'components' => array(
							array(
								'type' => 'BODY',
								'text' => 'Welcome and hello world!',
							),
						),
					),
					array(
						'name'       => 'jaspers_market_order_confirmation_v1',
						'language'   => 'en_US',
						'category'   => 'UTILITY',
						'status'     => 'APPROVED',
						'components' => array(
							array(
								'type' => 'BODY',
								'text' => 'Hi {{1}}, thank you for your purchase! Your order number is {{2}}. Estimated delivery: {{3}}.',
							),
						),
					),
				),
				'mock' => true,
			)
		);
	}

	/**
	 * Simulate sending a template message without contacting Meta.
	 *
	 * @param string               $phone      Recipient phone in international format.
	 * @param string               $template   Approved template name.
	 * @param string               $language   Template language code.
	 * @param array<string, mixed> $components Optional template components.
	 * @return APIResponse
	 */
	public function send_template(
		string $phone,
		string $template,
		string $language,
		array $components = array()
	): APIResponse {
		if ( $this->should_fail_send( $phone, $template ) ) {
			$this->log_mock_request(
				'send_template_failed',
				array(
					'template' => $template,
					'language' => $language,
				)
			);

			return APIResponse::failure(
				__( 'Simulated template send failure (Developer/Test Mode).', 'revenuza-revenue-automation' ),
				400,
				'mock_send_failed',
				'mock-trace-' . bin2hex( random_bytes( 6 ) )
			);
		}

		$this->log_mock_request(
			'send_template',
			array(
				'template'   => $template,
				'language'   => $language,
				'components' => count( $components ),
			)
		);

		return APIResponse::success(
			array(
				'messaging_product' => 'whatsapp',
				'contacts'          => array(
					array(
						'input' => $phone,
						'wa_id' => $phone,
					),
				),
				'messages'          => array(
					array(
						'id'   => 'wamid.mock.' . bin2hex( random_bytes( 8 ) ),
						'mock' => true,
					),
				),
				'mock'              => true,
			)
		);
	}

	/**
	 * Determine whether connection operations should fail.
	 *
	 * @return bool
	 */
	public function should_fail_connection(): bool {
		return self::id_indicates_failure( $this->waba_id )
			|| self::id_indicates_failure( $this->phone_number_id );
	}

	/**
	 * Determine whether a send operation should fail.
	 *
	 * @param string $phone    Recipient phone number.
	 * @param string $template Template name.
	 * @return bool
	 */
	public function should_fail_send( string $phone, string $template ): bool {
		if ( self::FAIL_TEMPLATE === $template ) {
			return true;
		}

		return self::phone_indicates_failure( $phone );
	}

	/**
	 * Check whether an ID suffix indicates a simulated failure.
	 *
	 * @param string $id Resource ID.
	 * @return bool
	 */
	public static function id_indicates_failure( string $id ): bool {
		if ( '' === $id || '0' === $id ) {
			return true;
		}

		return str_ends_with( $id, self::FAIL_ID_SUFFIX );
	}

	/**
	 * Check whether a phone number suffix indicates a simulated failure.
	 *
	 * @param string $phone Recipient phone number.
	 * @return bool
	 */
	public static function phone_indicates_failure( string $phone ): bool {
		$digits = preg_replace( '/\D+/', '', $phone );

		if ( ! is_string( $digits ) || '' === $digits ) {
			return false;
		}

		return str_ends_with( $digits, self::FAIL_PHONE_SUFFIX );
	}

	/**
	 * Build a simulated phone number payload.
	 *
	 * @param string|null $phone_number_id Optional phone number ID override.
	 * @return array<string, mixed>
	 */
	private function get_phone_payload( ?string $phone_number_id = null ): array {
		$phone_number_id = $phone_number_id ? $phone_number_id : $this->phone_number_id;

		return array(
			'id'                       => $phone_number_id,
			'display_phone_number'     => '+91 90000 00000',
			'verified_name'            => 'Revenuza Developer Test Store',
			'quality_rating'           => 'GREEN',
			'code_verification_status' => 'VERIFIED',
			'status'                   => 'CONNECTED',
			'mock'                     => true,
		);
	}

	/**
	 * Build a simulated connection failure response.
	 *
	 * @return APIResponse
	 */
	private function connection_failure_response(): APIResponse {
		$this->log_mock_request( 'connection_failed' );

		return APIResponse::failure(
			__( 'Simulated connection failure (Developer/Test Mode).', 'revenuza-revenue-automation' ),
			401,
			'mock_connection_failed',
			'mock-trace-' . bin2hex( random_bytes( 6 ) )
		);
	}

	/**
	 * Log a mock API operation.
	 *
	 * @param string               $operation Operation name.
	 * @param array<string, mixed> $context   Optional context.
	 * @return void
	 */
	private function log_mock_request( string $operation, array $context = array() ): void {
		Logger::log(
			'info',
			'WhatsApp mock API request handled.',
			array_merge(
				array(
					'operation' => $operation,
					'mode'      => 'test',
				),
				$context
			)
		);
	}
}
