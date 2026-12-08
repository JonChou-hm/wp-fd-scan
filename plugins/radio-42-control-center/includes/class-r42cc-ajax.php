<?php
/**
 * Admin AJAX endpoints. Each one checks a nonce and a capability, then calls the
 * radio API from PHP.
 *
 * @package Radio42ControlCenter
 */

defined( 'ABSPATH' ) || exit;

final class R42CC_Ajax {

	const AUDIO_EXT = array( 'mp3', 'ogg', 'oga', 'opus', 'flac', 'wav', 'm4a', 'aac' );
	const IMAGE_EXT = array( 'jpg', 'jpeg', 'png', 'webp' );

	/** Oldest Radio 42 Server that supports every feature of this plugin. */
	const MIN_SERVER = '2.1.0';

	public static function init(): void {
		add_action( 'wp_ajax_r42cc', array( self::class, 'handle' ) );
		add_action( 'wp_ajax_r42cc_cover', array( self::class, 'cover' ) );
	}

	/**
	 * Capability needed to drive the radio.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'r42cc_capability', 'manage_options' );
	}

	private static function guard(): void {
		if ( ! check_ajax_referer( 'r42cc', 'nonce', false ) || ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'radio-42-control-center' ) ), 403 );
		}
	}

	/**
	 * Sends a WP_Error or a result as JSON and stops.
	 *
	 * @param array|WP_Error $result Result of an API call.
	 */
	private static function reply( $result ): void {
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 400;
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}
		wp_send_json_success( $result );
	}

	public static function handle(): void {
		self::guard();

		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().

		switch ( $op ) {
			case 'status':
				$status = R42CC_Client::request( 'GET', '/status' );
				if ( ! is_wp_error( $status ) ) {
					$status['cover_src'] = self::cover_src( $status['cover_url'] ?? null );
				}
				self::reply( $status );
				break;

			case 'skip':
				self::reply( R42CC_Client::request( 'POST', '/skip' ) );
				break;

			case 'queue_add':
				$file = self::posted_file( 'file' );
				if ( '' === $file ) {
					wp_send_json_error( array( 'message' => __( 'No sound selected.', 'radio-42-control-center' ) ), 400 );
				}
				self::reply( R42CC_Client::request( 'POST', '/queue', array( 'file' => $file ) ) );
				break;

			case 'library':
				$items = R42CC_Client::request( 'GET', '/library' );
				if ( ! is_wp_error( $items ) ) {
					foreach ( $items as $key => $item ) {
						$items[ $key ]['cover_src'] = self::cover_src( $item['cover_url'] ?? null );
					}
				}
				self::reply( $items );
				break;

			case 'delete':
				$file = self::posted_file( 'file' );
				if ( '' === $file ) {
					wp_send_json_error( array( 'message' => __( 'No sound selected.', 'radio-42-control-center' ) ), 400 );
				}
				$path = self::api_path( $file );
				self::reply( R42CC_Client::request( 'DELETE', '/library/' . $path ) );
				break;

			case 'remove':
			case 'restore':
				$file = self::posted_file( 'file' );
				if ( '' === $file ) {
					wp_send_json_error( array( 'message' => __( 'No sound selected.', 'radio-42-control-center' ) ), 400 );
				}
				self::reply( R42CC_Client::request( 'POST', 'remove' === $op ? '/playlist/remove' : '/playlist/restore', array( 'file' => $file ) ) );
				break;

			case 'removed':
				$items = R42CC_Client::request( 'GET', '/removed' );
				if ( ! is_wp_error( $items ) ) {
					foreach ( $items as $key => $item ) {
						$items[ $key ]['cover_src'] = self::cover_src( $item['cover_url'] ?? null );
					}
				}
				self::reply( $items );
				break;

			case 'purge':
				$file = self::posted_file( 'file' );
				if ( '' === $file ) {
					wp_send_json_error( array( 'message' => __( 'No sound selected.', 'radio-42-control-center' ) ), 400 );
				}
				$path = self::api_path( $file );
				self::reply( R42CC_Client::request( 'DELETE', '/removed/' . $path ) );
				break;

			case 'upload':
				self::upload();
				break;

			case 'test':
				self::test();
				break;

			case 'health':
				self::health();
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Unknown action.', 'radio-42-control-center' ) ), 400 );
		}
	}

	/**
	 * A file name from the POST body (the nonce was verified in guard()). Names are
	 * validated, never "cleaned": the server must receive exactly the name it listed.
	 */
	private static function posted_file( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return isset( $_POST[ $key ] ) ? self::clean_name( (string) wp_unslash( $_POST[ $key ] ), true ) : '';
	}

	/**
	 * Validates a file name coming from the browser or the API. Returns '' when it is
	 * unsafe (control characters, backslash, invalid UTF-8, empty, "." or ".." segment).
	 *
	 * @param string $name         Raw name.
	 * @param bool   $allow_subdir Whether "folder/file.mp3" is accepted.
	 */
	private static function clean_name( string $name, bool $allow_subdir = false ): string {
		$name = trim( $name );
		if ( '' === $name || ! preg_match( '//u', $name ) || preg_match( '/[\x00-\x1F\x7F\\\\]/', $name ) ) {
			return '';
		}
		$parts = explode( '/', $name );
		if ( ! $allow_subdir && count( $parts ) > 1 ) {
			return '';
		}
		foreach ( $parts as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return '';
			}
		}
		return $name;
	}

	/**
	 * URL-encodes a validated name, segment by segment, for an API path.
	 */
	private static function api_path( string $file ): string {
		return implode( '/', array_map( 'rawurlencode', explode( '/', $file ) ) );
	}

	/**
	 * Covers go through this site (proxy) so they work even when the API is on a
	 * private address or plain HTTP while the admin runs on HTTPS.
	 *
	 * @param string|null $cover_url cover_url as returned by the API.
	 */
	private static function cover_src( ?string $cover_url ): ?string {
		if ( empty( $cover_url ) ) {
			return null;
		}
		$name = rawurldecode( basename( (string) wp_parse_url( $cover_url, PHP_URL_PATH ) ) );
		return add_query_arg(
			array(
				'action' => 'r42cc_cover',
				'name'   => rawurlencode( $name ), // add_query_arg() does not encode values.
				'nonce'  => wp_create_nonce( 'r42cc' ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	public static function cover(): void {
		if ( ! check_ajax_referer( 'r42cc', 'nonce', false ) || ! current_user_can( self::capability() ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}

		$name   = isset( $_GET['name'] ) ? self::clean_name( (string) wp_unslash( $_GET['name'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by clean_name(); nonce checked above.
		$mimes  = array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'webp' => 'image/webp',
		);
		$ext    = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $name || ! isset( $mimes[ $ext ] ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}

		$bytes = R42CC_Client::cover( $name );
		if ( is_wp_error( $bytes ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}

		// Covers rarely change: let the browser keep them instead of calling the radio API for every thumbnail.
		$etag = '"' . md5( $bytes ) . '"';
		header( 'Content-Type: ' . $mimes[ $ext ] );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, max-age=3600' );
		header( 'ETag: ' . $etag );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) === $etag ) {
			status_header( 304 );
			exit;
		}
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary image, type forced above.
		exit;
	}

	private static function upload(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file = isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ? $_FILES['file'] : null;
		if ( null === $file ) {
			wp_send_json_error( array( 'message' => __( 'No file received.', 'radio-42-control-center' ) ), 400 );
		}

		$name = self::clean_name( wp_basename( wp_unslash( (string) $file['name'] ) ) );
		self::check_upload( $file, $name, self::AUDIO_EXT );

		$type   = wp_check_filetype( $name );
		$result = R42CC_Client::upload(
			'/library/' . rawurlencode( $name ),
			$file['tmp_name'],
			$type['type'] ? $type['type'] : 'application/octet-stream'
		);
		if ( is_wp_error( $result ) ) {
			self::reply( $result );
		}

		// Optional cover, stored under the same base name as the sound.
		$result['cover'] = false;
		$cover           = isset( $_FILES['cover'] ) && is_array( $_FILES['cover'] ) ? $_FILES['cover'] : null;
		if ( null !== $cover && UPLOAD_ERR_NO_FILE !== (int) $cover['error'] ) {
			$cover_name = self::clean_name( wp_basename( wp_unslash( (string) $cover['name'] ) ) );
			self::check_upload( $cover, $cover_name, self::IMAGE_EXT );

			$cover_type = wp_check_filetype( $cover_name );
			$stem       = pathinfo( (string) ( $result['file'] ?? $name ), PATHINFO_FILENAME );
			$cover_res  = R42CC_Client::upload(
				'/covers/' . rawurlencode( $stem . '.' . strtolower( pathinfo( $cover_name, PATHINFO_EXTENSION ) ) ),
				$cover['tmp_name'],
				$cover_type['type'] ? $cover_type['type'] : 'application/octet-stream'
			);
			if ( is_wp_error( $cover_res ) ) {
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message. */
							__( 'The sound was added, but not its cover: %s', 'radio-42-control-center' ),
							$cover_res->get_error_message()
						),
					),
					502
				);
			}
			$result['cover'] = true;
		}
		// phpcs:enable

		wp_send_json_success( $result );
	}

	/**
	 * Validates one uploaded file; ends the request with an error when invalid.
	 *
	 * @param array    $file    Entry of $_FILES.
	 * @param string   $name    Sanitized file name.
	 * @param string[] $allowed Allowed extensions.
	 */
	private static function check_upload( array $file, string $name, array $allowed ): void {
		$error = (int) $file['error'];
		if ( UPLOAD_ERR_OK !== $error ) {
			$message = ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error )
				? sprintf(
					/* translators: %s: maximum upload size, e.g. "64 MB". */
					__( 'File too large for this WordPress (limit: %s).', 'radio-42-control-center' ),
					size_format( wp_max_upload_size() )
				)
				: __( 'The upload failed.', 'radio-42-control-center' );
			wp_send_json_error( array( 'message' => $message ), 400 );
		}

		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $name || ! in_array( $ext, $allowed, true ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: list of extensions. */
						__( 'Unsupported file type. Allowed: %s.', 'radio-42-control-center' ),
						implode( ', ', $allowed )
					),
				),
				415
			);
		}

		if ( ! is_uploaded_file( $file['tmp_name'] ) || 0 === (int) $file['size'] ) {
			wp_send_json_error( array( 'message' => __( 'Invalid or empty file.', 'radio-42-control-center' ) ), 400 );
		}
	}

	/**
	 * Warns when the radio server is older than this plugin needs.
	 */
	private static function health(): void {
		$warning = '';
		$health  = R42CC_Client::request( 'GET', '/health', null, false );
		if ( ! is_wp_error( $health ) && isset( $health['version'] ) && is_string( $health['version'] ) && version_compare( $health['version'], self::MIN_SERVER, '<' ) ) {
			$warning = sprintf(
				/* translators: 1: installed server version, 2: required version. */
				__( 'Your radio server is version %1$s. Some features (such as removing a sound from the playlist) need version %2$s or later: update the Radio 42 Server playbook.', 'radio-42-control-center' ),
				$health['version'],
				self::MIN_SERVER
			);
		}
		wp_send_json_success( array( 'warning' => $warning ) );
	}

	/**
	 * "Test connection" button on the settings page.
	 */
	private static function test(): void {
		if ( '' === R42CC_Client::base_url() ) {
			wp_send_json_error( array( 'message' => __( 'Enter the API URL and token, then save.', 'radio-42-control-center' ) ), 400 );
		}

		$health = R42CC_Client::request( 'GET', '/health', null, false );
		if ( is_wp_error( $health ) ) {
			self::reply( $health );
		}

		$status = R42CC_Client::request( 'GET', '/status' );
		if ( is_wp_error( $status ) ) {
			self::reply( $status );
		}

		if ( empty( $health['engine'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The API answers, but the broadcast engine (Liquidsoap) does not.', 'radio-42-control-center' ) ), 502 );
		}

		$station = ( isset( $status['station'] ) && is_scalar( $status['station'] ) ) ? (string) $status['station'] : '';

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %s: radio name. */
					__( 'Connected to “%s”.', 'radio-42-control-center' ),
					$station
				),
			)
		);
	}
}
