<?php
/**
 * TagDuck API client.
 *
 * @package TagDuck
 */

namespace TagDuck\Api;

use TagDuck\Site;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around wp_remote_request().
 *
 * - Base URL: https://tagduck.io/api/v1, overridable only by the
 *   TAGDUCK_API_BASE constant (http:// accepted only then; dev use).
 * - Never follows redirects (the Authorization header must not leave the API host).
 * - The key is never logged, echoed or put into error messages.
 */
class Client {

	public const DEFAULT_BASE = 'https://tagduck.io/api/v1';

	public const TIMEOUT_JSON = 10;

	public const TIMEOUT_UPLOAD = 60;

	/** PATCH re-embeds the metadata into the file: allow it a little longer than a plain JSON call. */
	public const TIMEOUT_REEMBED = 30;

	public const TIMEOUT_THUMBNAIL = 15;

	public const TIMEOUT_DOWNLOAD = 60;

	/** A ~400 px preview is small; anything bigger is not what we asked for. */
	public const MAX_THUMBNAIL_BYTES = 2 * 1024 * 1024;

	/** Largest processed file accepted (TagDuck takes up to 25 MB originals; the result is a re-encoded JPEG). */
	public const MAX_DOWNLOAD_BYTES = 40 * 1024 * 1024;

	/** Default upload size limit (the API allows 25 MB in full mode). */
	public const MAX_UPLOAD_BYTES = 25 * 1024 * 1024;

	/** Upload size limit in `metadata_only` mode: callers pass this to upload_image(). */
	public const MAX_UPLOAD_BYTES_METADATA_ONLY = 5 * 1024 * 1024;

	/** Extensions accepted for the neutral upload filename => MIME type. */
	private const UPLOAD_TYPES = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'heic' => 'image/heic',
		'avif' => 'image/avif',
	);

	/** Longest clientRef the API accepts. */
	private const MAX_CLIENT_REF = 100;

	/**
	 * Constructor.
	 *
	 * @param string|null $api_key Plain API key; null for unauthenticated calls.
	 */
	public function __construct( private readonly ?string $api_key = null ) {}

	/**
	 * Resolved API base URL (no trailing slash).
	 *
	 * @return string
	 */
	public static function base_url(): string {
		if ( defined( 'TAGDUCK_API_BASE' ) && is_string( TAGDUCK_API_BASE ) ) {
			$base = rtrim( TAGDUCK_API_BASE, '/' );
			if ( 1 === preg_match( '#^https?://[^\s]+$#i', $base ) ) {
				return $base;
			}
		}

		return self::DEFAULT_BASE;
	}

	/**
	 * Performs a JSON request.
	 *
	 * @param string                   $method        HTTP method.
	 * @param string                   $path          Path below the base URL, starting with "/".
	 * @param array<string,mixed>      $query         Query arguments.
	 * @param array<string,mixed>|null $body          JSON body (null = none).
	 * @param int                      $timeout       Timeout in seconds.
	 * @param array<string,string>     $extra_headers Additional request headers (e.g. Idempotency-Key).
	 * @return Response|ApiError
	 */
	public function request( string $method, string $path, array $query = array(), ?array $body = null, int $timeout = self::TIMEOUT_JSON, array $extra_headers = array() ): Response|ApiError {
		if ( null !== $body ) {
			$extra_headers['Content-Type'] = 'application/json';
		}

		return $this->send( $method, $path, $query, null === $body ? null : (string) wp_json_encode( $body ), $timeout, $extra_headers );
	}

	/**
	 * Sends a prepared request (shared by JSON and multipart calls).
	 *
	 * @param string               $method        HTTP method.
	 * @param string               $path          Path below the base URL, starting with "/".
	 * @param array<string,mixed>  $query         Query arguments.
	 * @param string|null          $raw_body      Encoded body (null = none).
	 * @param int                  $timeout       Timeout in seconds.
	 * @param array<string,string> $extra_headers Additional request headers.
	 * @return Response|ApiError
	 */
	private function send( string $method, string $path, array $query, ?string $raw_body, int $timeout, array $extra_headers ): Response|ApiError {
		$url = self::base_url() . '/' . ltrim( $path, '/' );
		if ( array() !== $query ) {
			$url = add_query_arg( rawurlencode_deep( $query ), $url );
		}

		$headers = $this->headers( 'application/json', $extra_headers );

		$args = array(
			'method'      => strtoupper( $method ),
			'timeout'     => $timeout,
			'redirection' => 0,
			'sslverify'   => true,
			'headers'     => $headers,
		);
		if ( null !== $raw_body ) {
			$args['body'] = $raw_body;
		}

		$raw = wp_remote_request( $url, $args );

		if ( is_wp_error( $raw ) ) {
			return new ApiError(
				ApiError::NETWORK_ERROR,
				0,
				__( 'Could not reach TagDuck.', 'tagduck' )
			);
		}

		$status     = (int) wp_remote_retrieve_response_code( $raw );
		$rate_limit = $this->parse_rate_limit( $raw );

		if ( $status >= 300 && $status < 400 ) {
			return new ApiError(
				ApiError::UNEXPECTED_REDIRECT,
				$status,
				__( 'TagDuck answered with an unexpected redirect.', 'tagduck' ),
				array(),
				$rate_limit
			);
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $raw ), true );
		$decoded = is_array( $decoded ) ? $decoded : null;

		if ( $status >= 200 && $status < 300 ) {
			if ( null === $decoded ) {
				return new ApiError( ApiError::INVALID_RESPONSE, $status, __( 'TagDuck sent an unreadable response.', 'tagduck' ), array(), $rate_limit );
			}

			return new Response( $status, $decoded, $rate_limit );
		}

		return $this->build_error( $status, $decoded, $rate_limit );
	}

	/**
	 * Request headers (client, site, key).
	 *
	 * @param string               $accept        Accept header.
	 * @param array<string,string> $extra_headers Additional headers.
	 * @return array<string,string>
	 */
	private function headers( string $accept, array $extra_headers = array() ): array {
		$headers = array(
			'Accept'           => $accept,
			'X-TagDuck-Client' => 'wordpress/' . TAGDUCK_VERSION,
			'X-TagDuck-Site'   => Site::url(),
		);
		if ( null !== $this->api_key && '' !== $this->api_key ) {
			$headers['Authorization'] = 'Bearer ' . $this->api_key;
		}
		foreach ( $extra_headers as $name => $value ) {
			$headers[ $name ] = $value;
		}

		return $headers;
	}

	/**
	 * GET helper.
	 *
	 * @param string              $path    Path.
	 * @param array<string,mixed> $query   Query.
	 * @param int                 $timeout Timeout in seconds.
	 * @return Response|ApiError
	 */
	public function get( string $path, array $query = array(), int $timeout = self::TIMEOUT_JSON ): Response|ApiError {
		return $this->request( 'GET', $path, $query, null, $timeout );
	}

	/**
	 * POST /jobs. The same Idempotency-Key with the same body returns the existing job.
	 *
	 * @param array<string,mixed> $body            `{ mode, language, context?, mustHaveKeywords? }`.
	 * @param string              $idempotency_key 1-128 chars of A-Za-z0-9_-.
	 * @return Response|ApiError
	 */
	public function create_job( array $body, string $idempotency_key ): Response|ApiError {
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $idempotency_key ) ) {
			return new ApiError( ApiError::INVALID_ARGUMENT, 0, __( 'The idempotency key is not valid.', 'tagduck' ) );
		}

		return $this->request( 'POST', '/jobs', array(), $body, self::TIMEOUT_JSON, array( 'Idempotency-Key' => $idempotency_key ) );
	}

	/**
	 * POST /jobs/{id}/images (multipart: clientRef, perImageContext?, perImageContextAppend?, file).
	 *
	 * The original filename is never sent: the file part is always named
	 * `image.<ext>` (extension of the real file, whitelisted, else `.jpg`).
	 * The file must live inside the uploads directory.
	 *
	 * @param string      $job_id            Remote job id.
	 * @param string      $file_path         Local path of the file to send (read into memory after the size check).
	 * @param string      $client_ref        Opaque reference, e.g. the attachment ID (retry-safe), at most 100 chars.
	 * @param string|null $per_image_context Optional per-image context (Pro/Agency).
	 * @param int         $max_bytes         Size limit; pass MAX_UPLOAD_BYTES_METADATA_ONLY for metadata_only jobs.
	 * @param int         $timeout           Request timeout in seconds (background callers pass a shorter one to stay inside PHP time limits).
	 * @param bool        $append_context    Append the per-image context to the job context instead of replacing it (only sent together with a context).
	 * @return Response|ApiError
	 */
	public function upload_image( string $job_id, string $file_path, string $client_ref, ?string $per_image_context = null, int $max_bytes = self::MAX_UPLOAD_BYTES, int $timeout = self::TIMEOUT_UPLOAD, bool $append_context = false ): Response|ApiError {
		if ( '' === $client_ref || mb_strlen( $client_ref ) > self::MAX_CLIENT_REF ) {
			return new ApiError( ApiError::INVALID_ARGUMENT, 0, __( 'The image reference is not valid.', 'tagduck' ) );
		}
		$real = self::resolve_upload_path( $file_path );
		if ( null === $real || ! is_readable( $real ) ) {
			return new ApiError( ApiError::FILE_UNREADABLE, 0, __( 'The image file could not be read.', 'tagduck' ) );
		}
		$size = filesize( $real );
		if ( false === $size ) {
			return new ApiError( ApiError::FILE_UNREADABLE, 0, __( 'The image file could not be read.', 'tagduck' ) );
		}
		if ( $size > $max_bytes ) {
			return new ApiError( ApiError::FILE_TOO_LARGE, 0, __( 'The image file is too large.', 'tagduck' ) );
		}
		$contents = file_get_contents( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file inside the uploads directory, not a remote URL.
		if ( false === $contents || strlen( $contents ) > $max_bytes ) {
			return new ApiError( ApiError::FILE_UNREADABLE, 0, __( 'The image file could not be read.', 'tagduck' ) );
		}

		$boundary = 'tagduck' . wp_generate_password( 24, false );
		$fields   = array( 'clientRef' => $client_ref );
		if ( null !== $per_image_context && '' !== $per_image_context ) {
			$fields['perImageContext'] = $per_image_context;
			if ( $append_context ) {
				$fields['perImageContextAppend'] = 'true';
			}
		}
		$ext = strtolower( pathinfo( $real, PATHINFO_EXTENSION ) );
		if ( ! isset( self::UPLOAD_TYPES[ $ext ] ) ) {
			$ext = 'jpg';
		}
		$name = 'image.' . $ext;
		$mime = self::UPLOAD_TYPES[ $ext ];

		$body = '';
		foreach ( $fields as $field => $value ) {
			$body .= '--' . $boundary . "\r\n"
				. 'Content-Disposition: form-data; name="' . $field . '"' . "\r\n\r\n"
				. $value . "\r\n";
		}
		$body .= '--' . $boundary . "\r\n"
			. 'Content-Disposition: form-data; name="file"; filename="' . $name . '"' . "\r\n"
			. 'Content-Type: ' . $mime . "\r\n\r\n"
			. $contents . "\r\n"
			. '--' . $boundary . "--\r\n";

		return $this->send(
			'POST',
			'/jobs/' . rawurlencode( $job_id ) . '/images',
			array(),
			$body,
			max( 1, $timeout ),
			array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary )
		);
	}

	/**
	 * Resolves a file path and returns it only when it lies inside the uploads directory.
	 *
	 * @param string $file_path Path given by the caller.
	 * @return string|null Real path, null when missing or outside the uploads directory.
	 */
	public static function resolve_upload_path( string $file_path ): ?string {
		$uploads = wp_get_upload_dir();
		$base    = isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) ? realpath( $uploads['basedir'] ) : false;
		$real    = realpath( $file_path );
		if ( false === $base || false === $real ) {
			return null;
		}
		$base = rtrim( wp_normalize_path( $base ), '/' ) . '/';
		$real = wp_normalize_path( $real );

		return str_starts_with( $real, $base ) ? $real : null;
	}

	/**
	 * POST /jobs/{id}/submit (idempotent).
	 *
	 * @param string $job_id Remote job id.
	 * @return Response|ApiError
	 */
	public function submit_job( string $job_id ): Response|ApiError {
		return $this->request( 'POST', '/jobs/' . rawurlencode( $job_id ) . '/submit' );
	}

	/**
	 * GET /jobs/{id}.
	 *
	 * @param string $job_id Remote job id.
	 * @return Response|ApiError
	 */
	public function get_job( string $job_id ): Response|ApiError {
		return $this->get( '/jobs/' . rawurlencode( $job_id ) );
	}

	/**
	 * POST /jobs/{id}/upload-token: a 30 minute token (+ upload URL) so the browser can upload to this draft job
	 * directly. The API key stays on the server.
	 *
	 * @param string $job_id Remote job id.
	 * @return Response|ApiError
	 */
	public function issue_upload_token( string $job_id ): Response|ApiError {
		return $this->request( 'POST', '/jobs/' . rawurlencode( $job_id ) . '/upload-token' );
	}

	/**
	 * POST /jobs/{id}/cancel (idempotent).
	 *
	 * @param string $job_id Remote job id.
	 * @return Response|ApiError
	 */
	public function cancel_job( string $job_id ): Response|ApiError {
		return $this->request( 'POST', '/jobs/' . rawurlencode( $job_id ) . '/cancel' );
	}

	/**
	 * PATCH /jobs/{id}/images/{imageId}: the user's edits of a finished photo (`description`, `keywords`; TagDuck
	 * re-embeds them into the file). `500 reembed_failed` means "send the same request again".
	 *
	 * @param string              $job_id   Remote job id.
	 * @param string              $image_id Remote image id.
	 * @param array<string,mixed> $body     At least one of `description`, `keywords`.
	 * @return Response|ApiError
	 */
	public function update_image( string $job_id, string $image_id, array $body ): Response|ApiError {
		return $this->request( 'PATCH', '/jobs/' . rawurlencode( $job_id ) . '/images/' . rawurlencode( $image_id ), array(), $body, self::TIMEOUT_REEMBED );
	}

	/**
	 * GET /jobs/{id}/images/{imageId}/thumbnail: a small JPEG preview, kept in memory.
	 *
	 * @param string $job_id   Remote job id.
	 * @param string $image_id Remote image id.
	 * @return BinaryResponse|ApiError
	 */
	public function get_thumbnail( string $job_id, string $image_id ): BinaryResponse|ApiError {
		return $this->send_binary( '/jobs/' . rawurlencode( $job_id ) . '/images/' . rawurlencode( $image_id ) . '/thumbnail', null, self::TIMEOUT_THUMBNAIL, self::MAX_THUMBNAIL_BYTES );
	}

	/**
	 * GET /jobs/{id}/images/{imageId}/file: the processed JPEG, streamed to a file (never held in memory). The
	 * caller owns `$destination` and must delete it, whatever the outcome.
	 *
	 * @param string $job_id      Remote job id.
	 * @param string $image_id    Remote image id.
	 * @param string $destination Path of the (temporary) file the body is written to.
	 * @return BinaryResponse|ApiError
	 */
	public function download_file( string $job_id, string $image_id, string $destination ): BinaryResponse|ApiError {
		return $this->send_binary( '/jobs/' . rawurlencode( $job_id ) . '/images/' . rawurlencode( $image_id ) . '/file', $destination, self::TIMEOUT_DOWNLOAD, self::MAX_DOWNLOAD_BYTES );
	}

	/**
	 * GET of a JPEG body (in memory, or streamed to a file). Errors come back as the usual typed ApiError.
	 *
	 * @param string      $path        Path below the base URL.
	 * @param string|null $destination File to stream into (null = keep in memory).
	 * @param int         $timeout     Timeout in seconds.
	 * @param int         $max_bytes   Largest body accepted.
	 * @return BinaryResponse|ApiError
	 */
	private function send_binary( string $path, ?string $destination, int $timeout, int $max_bytes ): BinaryResponse|ApiError {
		$args = array(
			'method'              => 'GET',
			'timeout'             => $timeout,
			'redirection'         => 0,
			'sslverify'           => true,
			'headers'             => $this->headers( 'image/jpeg, application/json' ),
			'limit_response_size' => $max_bytes,
		);
		if ( null !== $destination ) {
			$args['stream']   = true;
			$args['filename'] = $destination;
		}

		$raw = wp_remote_request( self::base_url() . '/' . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $raw ) ) {
			return new ApiError( ApiError::NETWORK_ERROR, 0, __( 'Could not reach TagDuck.', 'tagduck' ) );
		}

		$status     = (int) wp_remote_retrieve_response_code( $raw );
		$rate_limit = $this->parse_rate_limit( $raw );
		if ( $status >= 300 && $status < 400 ) {
			return new ApiError( ApiError::UNEXPECTED_REDIRECT, $status, __( 'TagDuck answered with an unexpected redirect.', 'tagduck' ), array(), $rate_limit );
		}

		if ( null !== $destination ) {
			// A streamed error body is JSON in the destination file; a streamed success body is the image.
			$size = file_exists( $destination ) ? filesize( $destination ) : false;
			$body = '';
			if ( ( $status < 200 || $status >= 300 ) && false !== $size && $size > 0 ) {
				$body = (string) file_get_contents( $destination, false, null, 0, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local temp file.
			}
		} else {
			$body = (string) wp_remote_retrieve_body( $raw );
			$size = strlen( $body );
		}

		if ( $status < 200 || $status >= 300 ) {
			$decoded = json_decode( $body, true );

			return $this->build_error( $status, is_array( $decoded ) ? $decoded : null, $rate_limit );
		}

		$type = strtolower( (string) wp_remote_retrieve_header( $raw, 'content-type' ) );
		if ( ! str_starts_with( $type, 'image/jpeg' ) || false === $size || $size < 1 || $size >= $max_bytes ) {
			return new ApiError( ApiError::INVALID_RESPONSE, $status, __( 'TagDuck sent an unreadable response.', 'tagduck' ), array(), $rate_limit );
		}

		return new BinaryResponse( $status, null !== $destination ? '' : $body, (int) $size, $rate_limit );
	}

	/**
	 * Builds a typed error from a non-2xx response.
	 *
	 * @param int                      $status     HTTP status.
	 * @param array<string,mixed>|null $decoded    Decoded body.
	 * @param RateLimit                $rate_limit Rate-limit info.
	 * @return ApiError
	 */
	private function build_error( int $status, ?array $decoded, RateLimit $rate_limit ): ApiError {
		$error = ( is_array( $decoded ) && isset( $decoded['error'] ) && is_array( $decoded['error'] ) ) ? $decoded['error'] : array();

		$code    = isset( $error['code'] ) && is_string( $error['code'] ) ? $error['code'] : 'http_' . $status;
		$message = isset( $error['message'] ) && is_string( $error['message'] ) ? $error['message'] : '';
		$extra   = $error;
		unset( $extra['code'], $extra['message'] );

		if ( null === $rate_limit->retry_after && isset( $extra['retryAfter'] ) && is_numeric( $extra['retryAfter'] ) ) {
			$rate_limit = new RateLimit( $rate_limit->limit, $rate_limit->remaining, $rate_limit->reset, (int) $extra['retryAfter'] );
		}

		return new ApiError( $code, $status, $message, $extra, $rate_limit );
	}

	/**
	 * Reads rate-limit headers; every one may be missing.
	 *
	 * @param array<string,mixed>|\WP_Error $raw wp_remote_request() result.
	 * @return RateLimit
	 */
	private function parse_rate_limit( $raw ): RateLimit {
		$read = static function ( string $name ) use ( $raw ): ?int {
			$value = wp_remote_retrieve_header( $raw, $name );
			return ( is_string( $value ) && is_numeric( $value ) ) ? (int) $value : null;
		};

		return new RateLimit(
			$read( 'x-ratelimit-limit' ),
			$read( 'x-ratelimit-remaining' ),
			$read( 'x-ratelimit-reset' ),
			$read( 'retry-after' )
		);
	}
}
