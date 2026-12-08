<?php

namespace Heureka\Api;

use HeurekaDeps\Hcapi\Services\AbstractService;
use HeurekaDeps\Wpify\Log\RotatingFileLog;
use Throwable;
use WP_REST_Request;

/**
 * Shared dispatcher for Marketplace API REST endpoints.
 *
 * Wraps the hcapi `AbstractService::processData()` call in a try/catch so that:
 *   - Validator/Service errors (`\ErrorException` / `ServiceException`) return HTTP 400
 *     with `{ id, msg }` body (matching the error envelope documented in the Marketplace spec).
 *   - Any other Throwable returns HTTP 500 and is logged to the Heureka RotatingFileLog.
 *
 * Also sets the correct Content-Type header — previously the echoed JSON had no header.
 */
trait ApiDispatcherTrait {

	/**
	 * Dispatch a REST request to its hcapi service + inbound handler.
	 *
	 * @param AbstractService $service Hcapi service instance wrapping the validator.
	 * @param object          $handler `\Heureka\HeurekaApi\In\*` instance with `handle_request()`.
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	protected function dispatch( AbstractService $service, $handler, WP_REST_Request $request ): void {
		try {
			$response = $service->processData(
				array( $handler, 'handle_request' ),
				$request->get_params()
			);

			header( 'Content-Type: application/json; charset=utf-8' );
			echo $response;
		} catch ( Throwable $e ) {
			$is_client_error = $e instanceof \ErrorException;
			$status          = $is_client_error ? 400 : 500;
			$message         = $is_client_error ? $e->getMessage() : 'Internal server error';

			try {
				heureka_container()->get( RotatingFileLog::class )->error(
					'Marketplace API request failed',
					array(
						'endpoint'   => $request->get_route(),
						'method'     => $request->get_method(),
						'status'     => $status,
						'error'      => $e->getMessage(),
						'exception'  => get_class( $e ),
						'trace'      => $e->getTraceAsString(),
					)
				);
			} catch ( Throwable $log_e ) { // never let logging break the response
				// no-op
			}

			status_header( $status );
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( array( 'id' => $status, 'msg' => $message ) );
		}

		exit;
	}
}
