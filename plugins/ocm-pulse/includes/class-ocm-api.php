<?php

namespace OCMPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OcmApi {

	/** @var string */
	private $app_id;

	/** @var string */
	private $token;

	/** @var string */
	private $base_url;

	public function __construct() {
		$this->app_id   = (string) get_option( 'ocm_pulse_app_id', '' );
		$this->token    = (string) get_option( 'ocm_pulse_api_token', '' );
		$this->base_url = trailingslashit( (string) get_option( 'ocm_pulse_api_url', '' ) );
	}

	// -------------------------------------------------------------------------
	// Public API methods
	// -------------------------------------------------------------------------

	/**
	 * Fetch the app resource and remember its direct SDK URL.
	 * GET /api/v1/client/apps/{app_id}
	 *
	 * @return array|\WP_Error
	 */
	public function get_app() {
		$result = $this->get( 'api/v1/client/apps/' . rawurlencode( $this->app_id ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$app = $this->unwrap( $result );

		if ( ! empty( $app['sdk_url'] ) ) {
			$sdk_url = esc_url_raw( $app['sdk_url'] );

			if ( $sdk_url ) {
				update_option( Sdk::URL_OPTION, $sdk_url );
				delete_transient( Sdk::URL_REFRESH_BACKOFF_TRANSIENT );
			}
		}

		return $app;
	}

	/**
	 * Fetch delivery categories for the category dropdown.
	 * GET /api/v1/client/apps/{app_id}/delivery-categories
	 *
	 * Returns empty array if the endpoint is not yet available (404).
	 *
	 * @return array|\WP_Error  List of { id, name } entries, or WP_Error on other failures.
	 */
	public function get_categories() {
		$result = $this->get( 'api/v1/client/apps/' . rawurlencode( $this->app_id ) . '/delivery-categories' );

		if ( is_wp_error( $result ) ) {
			if ( 'ocm_http_404' === $result->get_error_code() ) {
				_doing_it_wrong(
					__METHOD__,
					'The delivery-categories endpoint is not yet available on the OCM Pulse server.',
					esc_html( OCM_PULSE_VERSION )
				);
				return array();
			}
			return $result;
		}

		return isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
	}

	/**
	 * Fetch segments for the segment dropdown.
	 * GET /api/v1/client/apps/{app_id}/segments
	 *
	 * Returns empty array if the endpoint is not yet available (404).
	 *
	 * @return array|\WP_Error  List of { id, name } entries, or WP_Error on other failures.
	 */
	public function get_segments() {
		$result = $this->get( 'api/v1/client/apps/' . rawurlencode( $this->app_id ) . '/segments' );

		if ( is_wp_error( $result ) ) {
			if ( 'ocm_http_404' === $result->get_error_code() ) {
				_doing_it_wrong(
					__METHOD__,
					'The segments endpoint is not yet available on the OCM Pulse server.',
					esc_html( OCM_PULSE_VERSION )
				);
				return array();
			}
			return $result;
		}

		return isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
	}

	/**
	 * Categories with a 10-minute transient cache.
	 * Shared by the Gutenberg config endpoint and the Classic Editor metabox.
	 *
	 * @return array
	 */
	public function get_categories_cached() {
		return $this->get_cached( 'ocm_pulse_categories', 'get_categories' );
	}

	/**
	 * Segments with a 10-minute transient cache.
	 *
	 * @return array
	 */
	public function get_segments_cached() {
		return $this->get_cached( 'ocm_pulse_segments', 'get_segments' );
	}

	/**
	 * Send a push notification delivery.
	 * POST /api/v1/client/apps/{app_id}/deliveries
	 *
	 * @param array $data {
	 *     @type string $title                 Required. Max 255.
	 *     @type string $body                  Required. Max 255.
	 *     @type string $url                   Required. Valid URL.
	 *     @type string $image_url             Optional.
	 *     @type int    $delivery_category_id  Optional.
	 *     @type int    $segment_id            Optional.
	 *     @type string $scheduled_at          Optional. ISO 8601.
	 * }
	 * @return array|\WP_Error  Created delivery resource on success.
	 */
	public function send_notification( array $data ) {
		// 'name' is required by the server (internal label in the dashboard).
		// Default to the notification title if the caller didn't supply one.
		if ( empty( $data['name'] ) && ! empty( $data['title'] ) ) {
			$data['name'] = $data['title'];
		}

		$result = $this->post(
			'api/v1/client/apps/' . rawurlencode( $this->app_id ) . '/deliveries',
			$data
		);

		// The server returns the created delivery as a single Laravel resource,
		// wrapped under a "data" key. Unwrap so callers read identifier/status directly.
		return is_wp_error( $result ) ? $result : $this->unwrap( $result );
	}

	/**
	 * Start an asynchronous AI copy generation from article content.
	 * POST /api/v1/client/ai/generate-from-article
	 *
	 * Returns the queued generation descriptor immediately; the browser then polls
	 * get_ai_generation() for the result (no PHP worker is held while the job runs).
	 * Returns WP_Error 'ocm_ai_unavailable' if the endpoint does not exist yet (404).
	 *
	 * @param string $article_title
	 * @param string $article_body  Plain text (HTML stripped by caller).
	 * @return array|\WP_Error  { id: string|int, status: string } on success.
	 */
	public function start_ai_generation( $article_title, $article_body ) {
		$result = $this->post(
			'api/v1/client/ai/generate-from-article',
			array(
				'article_title' => $article_title,
				'article_body'  => $article_body,
			)
		);

		if ( is_wp_error( $result ) ) {
			if ( 'ocm_http_404' === $result->get_error_code() ) {
				return new \WP_Error( 'ocm_ai_unavailable', __( 'AI generation is not yet available.', 'ocm-pulse' ) );
			}
			return $result;
		}

		if ( empty( $result['id'] ) ) {
			return new \WP_Error( 'ocm_ai_error', __( 'Unexpected response from AI generation endpoint.', 'ocm-pulse' ) );
		}

		return array(
			'id'     => $result['id'],
			'status' => isset( $result['status'] ) ? $result['status'] : 'pending',
		);
	}

	/**
	 * Fetch the status (and result, when ready) of an AI generation.
	 * GET /api/v1/client/ai/generations/{id}
	 *
	 * @param string|int $generation_id
	 * @return array|\WP_Error {
	 *     status: string,         // 'pending' | 'processing' | 'completed' | 'failed'
	 *     title?:  string,        // present when completed
	 *     body?:   string,        // present when completed
	 *     error?:  string,        // present when failed
	 * }
	 */
	public function get_ai_generation( $generation_id ) {
		$result = $this->get( 'api/v1/client/ai/generations/' . rawurlencode( (string) $generation_id ), 10 );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$status = isset( $result['status'] ) ? $result['status'] : '';
		$out    = array( 'status' => $status );

		if ( 'completed' === $status ) {
			$out['title'] = isset( $result['result']['title'] ) ? $result['result']['title'] : '';
			$out['body']  = isset( $result['result']['body'] )  ? $result['result']['body']  : '';
		} elseif ( 'failed' === $status ) {
			$out['error'] = ( isset( $result['error'] ) && $result['error'] )
				? $result['error']
				: __( 'AI generation failed.', 'ocm-pulse' );
		}

		return $out;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Make a GET request to the OCM Pulse server.
	 *
	 * @param string $path  Relative path, no leading slash.
	 * @return array|\WP_Error
	 */
	private function get( $path, $timeout = 15 ) {
		$response = wp_remote_get(
			$this->base_url . $path,
			array(
				'headers'   => $this->headers(),
				'timeout'   => $timeout,
				'sslverify' => $this->sslverify(),
			)
		);

		return $this->parse_response( $response );
	}

	/**
	 * Make a POST request to the OCM Pulse server with a JSON body.
	 *
	 * @param string $path
	 * @param array  $body
	 * @return array|\WP_Error
	 */
	private function post( $path, array $body = array() ) {
		$response = wp_remote_post(
			$this->base_url . $path,
			array(
				'headers'   => $this->headers(),
				'body'      => wp_json_encode( $body ),
				'timeout'   => 15,
				'sslverify' => $this->sslverify(),
			)
		);

		return $this->parse_response( $response );
	}

	/**
	 * Unwrap a single Laravel API resource from its "data" envelope.
	 * Single-resource endpoints (app, delivery) wrap their payload under "data";
	 * top-level responses (e.g. AI generation status) are returned unchanged.
	 *
	 * @param array $body
	 * @return array
	 */
	private function unwrap( $body ) {
		if ( is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ) {
			return $body['data'];
		}
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Fetch a list endpoint through a 10-minute transient cache.
	 *
	 * @param string $transient_key  Cache key.
	 * @param string $method         OcmApi method returning the array (e.g. 'get_categories').
	 * @return array
	 */
	private function get_cached( $transient_key, $method ) {
		$cached = get_transient( $transient_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$result = $this->$method();

		if ( is_wp_error( $result ) ) {
			// Short negative cache so a transient outage doesn't fire a live HTTP call on
			// every editor page load. 1 minute is short enough to recover quickly when the
			// API comes back, but long enough to absorb per-request retry storms.
			set_transient( $transient_key, array(), MINUTE_IN_SECONDS );
			return array();
		}

		set_transient( $transient_key, $result, 10 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Parse a wp_remote_* response into an array or WP_Error.
	 *
	 * 404 responses get the distinct error code 'ocm_http_404' so callers
	 * can handle missing-endpoint cases without matching on message strings.
	 *
	 * @param array|\WP_Error $response
	 * @return array|\WP_Error
	 */
	private function parse_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 404 === $code ) {
			return new \WP_Error( 'ocm_http_404', __( 'Endpoint not found (404).', 'ocm-pulse' ) );
		}

		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $body['message'] ) ? $body['message'] : wp_remote_retrieve_response_message( $response );
			return new \WP_Error( 'ocm_http_error', $message, array( 'status' => $code ) );
		}

		return is_array( $body ) ? $body : array();
	}

	/**
	 * Disable SSL verification in local/debug environments only.
	 * In production WP_DEBUG is false, so sslverify is always true there.
	 *
	 * @return bool
	 */
	private function sslverify() {
		return (bool) OCM_PULSE_SSLVERIFY;
	}

	/**
	 * Standard headers for every OCM Pulse API request.
	 *
	 * @return array
	 */
	private function headers() {
		return array(
			'Authorization' => 'Bearer ' . $this->token,
			'Accept'        => 'application/json',
			'Content-Type'  => 'application/json',
		);
	}

}
