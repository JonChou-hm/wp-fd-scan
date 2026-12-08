<?php
/**
 * ShopAltAI API client.
 *
 * @package ShopAltAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around wp_remote_post — every method here maps to exactly
 * one ShopAltAI API endpoint. The API key never leaves the server (it's
 * read from a WordPress option and attached as a Bearer header here); the
 * browser-side JS only ever talks to this site's own admin-ajax.php.
 */
class ShopAltAI_Api_Client {

	/**
	 * Makes one authenticated POST request to a ShopAltAI API endpoint.
	 *
	 * @param string $endpoint Path relative to SHOPALTAI_API_BASE, e.g. 'verify'.
	 * @param array  $body     Request body, JSON-encoded.
	 * @return array|WP_Error  Decoded JSON response on success.
	 */
	protected static function request( $endpoint, $body = array() ) {
		$api_key = ShopAltAI_Settings::get_api_key();

		if ( empty( $api_key ) ) {
			return new WP_Error( 'shopaltai_no_key', __( 'No ShopAltAI API key configured. Add one in ShopAltAI → Settings.', 'shopaltai' ) );
		}

		$response = wp_remote_post(
			trailingslashit( SHOPALTAI_API_BASE ) . ltrim( $endpoint, '/' ),
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
				// Every call this client makes is fast now — generate_*()
				// calls only start a job on ShopAltAI's side and get a job
				// id back immediately, and the actual (slow, up to the low
				// tens of seconds) generation work happens entirely on
				// ShopAltAI's own servers, polled via check_job_status().
				// 20s is generous headroom for a normal request, not a
				// bound on generation time itself.
				'timeout' => 20,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status < 200 || $status >= 300 ) {
			$message = __( 'Request to ShopAltAI failed.', 'shopaltai' );
			if ( is_array( $data ) ) {
				if ( ! empty( $data['message'] ) ) {
					$message = $data['message'];
				} elseif ( ! empty( $data['error'] ) ) {
					$message = $data['error'];
				}
			}
			return new WP_Error(
				'shopaltai_api_error',
				$message,
				array(
					'status' => $status,
					'body'   => $data,
				)
			);
		}

		return is_array( $data ) ? $data : array();
	}

	/** Backs both "Test connection" and the credit-balance display. */
	public static function verify() {
		return self::request( 'verify', array() );
	}

	/**
	 * Starts a Product Generator job.
	 *
	 * $image, when provided (array('base64' => ..., 'mimeType' => ...)),
	 * is sent alongside $image_url so ShopAltAI generates from the actual
	 * bytes instead of fetching $image_url itself — see
	 * ShopAltAI_Admin_UI::read_attachment_base64() for why that fetch can't
	 * be relied on for every WordPress host. $image_url is always sent
	 * regardless, since it's still what gets recorded against this
	 * generation in the ShopAltAI dashboard.
	 *
	 * @param string     $image_url     Public URL of the product's image.
	 * @param array      $existing_data array('name' => ..., 'category' => ...) context for generation.
	 * @param array|null $image         array('base64' => ..., 'mimeType' => ...) or null.
	 * @param array      $options       Additional body fields merged in as-is (e.g. tone/language).
	 * @return array|WP_Error
	 */
	public static function generate_product( $image_url, $existing_data = array(), $image = null, $options = array() ) {
		$body = array_merge(
			array(
				'imageUrl'     => $image_url,
				'existingData' => $existing_data,
			),
			$options
		);
		if ( $image ) {
			$body['imageBase64']   = $image['base64'];
			$body['imageMimeType'] = $image['mimeType'];
		}
		return self::request( 'generate-product', $body );
	}

	/**
	 * Starts an Alt Text Generator job. See generate_product() above for
	 * what $image is used for.
	 *
	 * @param string     $image_url Public URL of the image.
	 * @param array|null $image     array('base64' => ..., 'mimeType' => ...) or null.
	 * @param array      $options   Additional body fields merged in as-is.
	 * @return array|WP_Error
	 */
	public static function generate_alt_text( $image_url, $image = null, $options = array() ) {
		$body = array_merge( array( 'imageUrl' => $image_url ), $options );
		if ( $image ) {
			$body['imageBase64']   = $image['base64'];
			$body['imageMimeType'] = $image['mimeType'];
		}
		return self::request( 'generate-alt-text', $body );
	}

	/**
	 * Polls the status of a job started by any of the generate_*() calls
	 * above. Returns array('status' => 'pending') while still running, or
	 * array('status' => 'done', 'success' => bool, ...) once finished —
	 * see app/api/integrations/wordpress/jobs/status/route.ts for the
	 * exact shape.
	 *
	 * @param string $job_id Job id returned by a prior generate_*() call.
	 * @return array|WP_Error
	 */
	public static function check_job_status( $job_id ) {
		return self::request( 'jobs/status', array( 'jobId' => $job_id ) );
	}
}
