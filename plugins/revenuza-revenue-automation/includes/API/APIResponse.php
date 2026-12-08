<?php
/**
 * Normalized WhatsApp API response object.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\API;

defined( 'ABSPATH' ) || exit;

/**
 * Class APIResponse
 */
final class APIResponse {

	/**
	 * Whether the request succeeded.
	 *
	 * @var bool
	 */
	public bool $success = false;

	/**
	 * HTTP status code.
	 *
	 * @var int
	 */
	public int $http_status = 0;

	/**
	 * Meta/API error code when available.
	 *
	 * @var string|null
	 */
	public ?string $error_code = null;

	/**
	 * Human-readable error message.
	 *
	 * @var string|null
	 */
	public ?string $error_message = null;

	/**
	 * Meta fbtrace_id or similar request reference.
	 *
	 * @var string|null
	 */
	public ?string $request_id = null;

	/**
	 * Parsed response data safe for internal use.
	 *
	 * @var array<string, mixed>
	 */
	public array $data = array();

	/**
	 * Create a successful response.
	 *
	 * @param array<string, mixed> $data        Response data.
	 * @param int                  $http_status HTTP status code.
	 * @return self
	 */
	public static function success( array $data = array(), int $http_status = 200 ): self {
		$response                = new self();
		$response->success       = true;
		$response->http_status   = $http_status;
		$response->data          = $data;
		$response->error_code    = null;
		$response->error_message = null;

		return $response;
	}

	/**
	 * Create a failed response.
	 *
	 * @param string               $message     Error message.
	 * @param int                  $http_status HTTP status code.
	 * @param string|null          $error_code  API error code.
	 * @param string|null          $request_id  Request reference ID.
	 * @param array<string, mixed> $data        Optional partial data.
	 * @return self
	 */
	public static function failure(
		string $message,
		int $http_status = 0,
		?string $error_code = null,
		?string $request_id = null,
		array $data = array()
	): self {
		$response                = new self();
		$response->success       = false;
		$response->http_status   = $http_status;
		$response->error_message = $message;
		$response->error_code    = $error_code;
		$response->request_id    = $request_id;
		$response->data          = $data;

		return $response;
	}

	/**
	 * Get an admin-friendly error summary.
	 *
	 * @return string
	 */
	public function get_admin_message(): string {
		if ( $this->success ) {
			return '';
		}

		if ( ! empty( $this->error_message ) ) {
			return $this->error_message;
		}

		return __( 'The WhatsApp API request failed. Please verify your credentials and try again.', 'revenuza-revenue-automation' );
	}
}
