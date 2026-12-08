<?php
/**
 * The only place this plugin talks to the backend.
 *
 * Two deliberate differences from the voice plugin, which puts license_key and
 * internal_token into the JSON body of every request:
 *
 *  1. Credentials go in HEADERS. A body value appears in any middleware that
 *     logs request bodies, cannot be stripped by a proxy, and ends up in
 *     support screenshots. Headers can be redacted; bodies get pasted.
 *
 *  2. There is exactly one request method. In the voice plugin each of ~40
 *     AJAX handlers builds its own wp_remote_post call, so the retry, timeout
 *     and error-mapping behaviour differs subtly between them and nobody can
 *     say what any given call does on a 502.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Api_Client {

	/** Enough for a normal call; long operations are jobs the plugin polls. */
	const DEFAULT_TIMEOUT = 15;

	/**
	 * @param string $method GET|POST|PUT|DELETE
	 * @param string $path   Path under /v1, e.g. '/plugin/audit/start'.
	 * @param array  $args   body|query|timeout|auth
	 * @return array{ok:bool,status:int,data:array,code:string,message:string}
	 */
	public function request( $method, $path, array $args = array() ) {
		$anonymous = isset( $args['auth'] ) && false === $args['auth'];

		// Nothing leaves the site before its owner connects it. The only calls
		// allowed without a credential are the ones that create or enter one,
		// each made by a click; every other screen gets this answer instead.
		if ( ! $anonymous && ! SMSEO_License::is_connected() ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'data'    => array(),
				'code'    => 'not_connected',
				'message' => __( 'Connect this site first, on the License screen.', 'studiometa-seo-audit-fix' ),
			);
		}

		$url = SMSEO_API_V1 . $path;

		if ( ! empty( $args['query'] ) ) {
			$url = add_query_arg( array_map( 'rawurlencode', $args['query'] ), $url );
		}

		$headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);

		if ( ! $anonymous ) {
			$headers['X-SMSEO-License'] = get_option( 'smseo_license_key', '' );
			$headers['X-SMSEO-Token']   = get_option( 'smseo_internal_token', '' );
			$headers['X-SMSEO-Site']    = home_url();
		}

		$request = array(
			'method'  => strtoupper( $method ),
			'headers' => $headers,
			'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : self::DEFAULT_TIMEOUT,
			// Names the plugin only. WordPress's own default would add the
			// site's address to every request.
			'user-agent' => 'StudioMetaSEOAuditFix/' . SMSEO_VERSION,
		);

		if ( isset( $args['body'] ) ) {
			$request['body'] = wp_json_encode( $args['body'] );
		}

		$response = wp_remote_request( $url, $request );

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
			// A timeout and a DNS failure need different advice, and "there was
			// an error" for both is what makes a plugin feel broken.
			$code = ( false !== strpos( $message, 'timed out' ) ) ? 'timeout' : 'connection_failed';
			return array(
				'ok'      => false,
				'status'  => 0,
				'data'    => array(),
				'code'    => $code,
				'message' => 'timeout' === $code
					? __( 'The request took too long. This usually means the audit is still running — try again in a moment.', 'studiometa-seo-audit-fix' )
					: __( 'Could not reach StudioMeta. Check that your server can make outbound HTTPS requests.', 'studiometa-seo-audit-fix' ),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $body ) ? $body : array();

		if ( $status >= 200 && $status < 300 ) {
			return array( 'ok' => true, 'status' => $status, 'data' => $data, 'code' => '', 'message' => '' );
		}

		$code    = isset( $data['code'] ) ? (string) $data['code'] : 'http_' . $status;
		$message = isset( $data['error'] ) ? (string) $data['error'] : ( isset( $data['message'] ) ? (string) $data['message'] : '' );

		$this->handle_auth_status( $status, $code );

		return array(
			'ok'      => false,
			'status'  => $status,
			'data'    => $data,
			'code'    => $code,
			'message' => $message ? $message : __( 'The request could not be completed.', 'studiometa-seo-audit-fix' ),
		);
	}

	public function get( $path, array $query = array(), array $args = array() ) {
		return $this->request( 'GET', $path, array_merge( $args, array( 'query' => $query ) ) );
	}

	public function post( $path, array $body = array(), array $args = array() ) {
		return $this->request( 'POST', $path, array_merge( $args, array( 'body' => $body ) ) );
	}

	public function put( $path, array $body = array(), array $args = array() ) {
		return $this->request( 'PUT', $path, array_merge( $args, array( 'body' => $body ) ) );
	}

	public function delete( $path, array $args = array() ) {
		return $this->request( 'DELETE', $path, $args );
	}

	/**
	 * Act on the status codes that mean the stored credential is no longer
	 * usable.
	 *
	 * This contract is shared with the backend's siteContext and must not
	 * drift: 410 means this site was replaced by another one on the same
	 * license, and 401 with invalid_token means the license is gone. Without
	 * the distinction the customer sees a generic connection error forever and
	 * never learns to press Reactivate.
	 */
	private function handle_auth_status( $status, $code ) {
		if ( 410 === $status || 'site_replaced' === $code ) {
			// The token is cleared but the key is kept, so the License screen
			// can offer a one-click reactivate.
			delete_option( 'smseo_internal_token' );
			update_option( 'smseo_site_replaced', 1 );
			SMSEO_License::clear_caches();
			return;
		}

		if ( 401 === $status && in_array( $code, array( 'invalid_token', 'not_found' ), true ) ) {
			delete_option( 'smseo_internal_token' );
			delete_option( 'smseo_license_key' );
			delete_option( 'smseo_plan' );
			SMSEO_License::clear_caches();
		}
	}
}
