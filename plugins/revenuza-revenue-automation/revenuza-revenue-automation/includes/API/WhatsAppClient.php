<?php
/**
 * Meta WhatsApp Cloud API client.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\API;

use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class WhatsAppClient
 */
final class WhatsAppClient implements WhatsAppClientInterface {

	/**
	 * Default Meta Graph API version used by the plugin.
	 *
	 * Meta's current get-started documentation references v23.0.
	 */
	private const DEFAULT_API_VERSION = 'v23.0';

	/**
	 * Request timeout in seconds.
	 */
	private const TIMEOUT = 30;

	/**
	 * Access token.
	 *
	 * @var string
	 */
	private string $access_token;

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
	 * Graph API version.
	 *
	 * @var string
	 */
	private string $api_version;

	/**
	 * Create a client from stored credentials.
	 *
	 * @return self|null
	 */
	public static function from_stored_credentials(): ?self {
		$credentials = WhatsAppAuth::get_credentials();

		if ( null === $credentials ) {
			return null;
		}

		return new self(
			$credentials['access_token'],
			$credentials['waba_id'],
			$credentials['phone_number_id']
		);
	}

	/**
	 * Constructor.
	 *
	 * @param string      $access_token    Access token.
	 * @param string      $waba_id         WABA ID.
	 * @param string      $phone_number_id Phone number ID.
	 * @param string|null $api_version     Graph API version.
	 */
	public function __construct(
		string $access_token,
		string $waba_id,
		string $phone_number_id,
		?string $api_version = null
	) {
		$this->access_token    = $access_token;
		$this->waba_id         = $waba_id;
		$this->phone_number_id = $phone_number_id;
		$this->api_version     = $api_version ? $api_version : self::DEFAULT_API_VERSION;
		$this->api_version     = (string) apply_filters( 'revenuza_meta_api_version', $this->api_version );
	}

	/**
	 * Verify API credentials by reading the configured phone number.
	 *
	 * @return APIResponse
	 */
	public function verify_connection(): APIResponse {
		return $this->get_phone_number( $this->phone_number_id );
	}

	/**
	 * Retrieve WhatsApp Business Account information.
	 *
	 * @return APIResponse
	 */
	public function get_business_account(): APIResponse {
		return $this->request(
			'GET',
			$this->waba_id,
			array(
				'fields' => 'id,name,currency,timezone_id',
			)
		);
	}

	/**
	 * Retrieve phone numbers associated with the configured WABA.
	 *
	 * @return APIResponse
	 */
	public function get_phone_numbers(): APIResponse {
		return $this->request(
			'GET',
			$this->waba_id . '/phone_numbers',
			array(
				'fields' => 'id,display_phone_number,verified_name,quality_rating,code_verification_status,status',
			)
		);
	}

	/**
	 * Retrieve a single phone number.
	 *
	 * @param string|null $phone_number_id Optional phone number ID override.
	 * @return APIResponse
	 */
	public function get_phone_number( ?string $phone_number_id = null ): APIResponse {
		$phone_number_id = $phone_number_id ? $phone_number_id : $this->phone_number_id;

		return $this->request(
			'GET',
			$phone_number_id,
			array(
				'fields' => 'id,display_phone_number,verified_name,quality_rating,code_verification_status,status',
			)
		);
	}

	/**
	 * Retrieve message templates associated with the configured WABA.
	 *
	 * @return APIResponse
	 */
	public function get_templates(): APIResponse {
		$all_templates = array();
		$path          = $this->waba_id . '/message_templates';
		$query         = array(
			'fields' => 'id,name,status,category,language,components',
			'limit'  => 100,
		);

		do {
			$response = $this->request( 'GET', $path, $query );

			if ( ! $response->success ) {
				if ( empty( $all_templates ) ) {
					return $response;
				}
				break;
			}

			$page_data     = $response->data['data'] ?? array();
			$all_templates = array_merge( $all_templates, $page_data );

			$after_cursor = $response->data['paging']['cursors']['after'] ?? null;
			if ( ! empty( $after_cursor ) && ! empty( $response->data['paging']['next'] ) ) {
				$query['after'] = (string) $after_cursor;
			} else {
				unset( $query['after'] );
				break;
			}
		} while ( ! empty( $query['after'] ) );

		return APIResponse::success(
			array(
				'data'  => $all_templates,
				'count' => count( $all_templates ),
			)
		);
	}

	/**
	 * Send a template message.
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
		$payload = array(
			'messaging_product' => 'whatsapp',
			'recipient_type'    => 'individual',
			'to'                => $phone,
			'type'              => 'template',
			'template'          => array(
				'name'     => $template,
				'language' => array(
					'code' => $language,
				),
			),
		);

		if ( ! empty( $components ) ) {
			$payload['template']['components'] = $components;
		}

		return $this->request(
			'POST',
			$this->phone_number_id . '/messages',
			array(),
			$payload
		);
	}

	/**
	 * Execute a Graph API request.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $path    Graph path without version prefix.
	 * @param array<string, mixed> $query   Query arguments.
	 * @param array<string, mixed> $body    Request body.
	 * @return APIResponse
	 */
	private function request( string $method, string $path, array $query = array(), array $body = array() ): APIResponse {
		$url = sprintf(
			'https://graph.facebook.com/%s/%s',
			rawurlencode( $this->api_version ),
			ltrim( $path, '/' )
		);

		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => self::TIMEOUT,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Accept'        => 'application/json',
			),
		);

		if ( ! empty( $body ) ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		Logger::log(
			'debug',
			'WhatsApp API request started.',
			array(
				'method' => $args['method'],
				'path'   => $path,
			)
		);

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			Logger::log(
				'error',
				'WhatsApp API transport error.',
				array(
					'path'  => $path,
					'error' => $response->get_error_message(),
				)
			);

			return APIResponse::failure(
				__( 'Could not reach the WhatsApp API. Please check your server connection and try again.', 'revenuza-revenue-automation' ),
				0,
				'transport_error'
			);
		}

		$http_status = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$data        = json_decode( $raw_body, true );
		$data        = is_array( $data ) ? $data : array();

		if ( $http_status >= 200 && $http_status < 300 ) {
			return APIResponse::success( $data, $http_status );
		}

		$error         = isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();
		$error_message = isset( $error['message'] ) ? (string) $error['message'] : __( 'The WhatsApp API returned an error.', 'revenuza-revenue-automation' );
		$error_details = isset( $error['error_data']['details'] ) ? (string) $error['error_data']['details'] : '';
		$error_code    = isset( $error['code'] ) ? (string) $error['code'] : null;
		$request_id    = isset( $error['fbtrace_id'] ) ? (string) $error['fbtrace_id'] : null;

		if ( '' !== $error_details && false === strpos( $error_message, $error_details ) ) {
			$error_message .= ': ' . $error_details;
		}

		Logger::log(
			'error',
			'WhatsApp API request failed.',
			array(
				'path'        => $path,
				'http_status' => $http_status,
				'error_code'  => $error_code,
				'request_id'  => $request_id,
			)
		);

		return APIResponse::failure(
			$this->normalize_admin_error_message( $error_message, $http_status ),
			$http_status,
			$error_code,
			$request_id,
			$this->sanitize_response_data( $data )
		);
	}

	/**
	 * Convert Meta error messages into admin-friendly text where possible.
	 *
	 * @param string $message     Raw API message.
	 * @param int    $http_status HTTP status code.
	 * @return string
	 */
	private function normalize_admin_error_message( string $message, int $http_status ): string {
		if ( ( 401 === $http_status || 403 === $http_status ) && '' === $message ) {
			return __( 'WhatsApp authentication failed. Please verify your access token and permissions.', 'revenuza-revenue-automation' );
		}

		if ( 404 === $http_status && '' === $message ) {
			return __( 'WhatsApp resource not found. Please verify your Business Account ID and Phone Number ID.', 'revenuza-revenue-automation' );
		}

		return sanitize_text_field( $message );
	}

	/**
	 * Remove sensitive values from decoded API payloads before persistence/logging.
	 *
	 * @param array<string, mixed> $data Response data.
	 * @return array<string, mixed>
	 */
	private function sanitize_response_data( array $data ): array {
		unset( $data['access_token'] );

		return $data;
	}
}
