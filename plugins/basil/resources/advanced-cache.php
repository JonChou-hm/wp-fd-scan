<?php
/**
 * Basil standalone full-page cache drop-in.
 *
 * Plugin Name: Basil Advanced Cache
 * Description: Serves Basil-owned full-page cache entries before WordPress boots.
 * Version: 0.1.5
 *
 * Basil ownership marker: basil-cache-dropin-v1
 *
 * This source is copied to the WordPress content drop-in directory after its
 * installation placeholders are replaced with validated scalar literals.
 *
 * @package BasilCache
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BASIL_CACHE_DROPIN_FORMAT_VERSION = 1;
const BASIL_CACHE_DROPIN_GUARD          = "<?php exit; __halt_compiler();\n";
const BASIL_CACHE_DROPIN_HEADER_PREFIX  = 'BASIL-CACHE:1:';
const BASIL_CACHE_DROPIN_INVALID_INPUT  = "\0!";
const BASIL_CACHE_DROPIN_SITE_SCHEME    = '__BASIL_CACHE_SITE_SCHEME__';
const BASIL_CACHE_DROPIN_SITE_HOST      = '__BASIL_CACHE_SITE_HOST__';
const BASIL_CACHE_DROPIN_STORAGE_ROOT   = '__BASIL_CACHE_STORAGE_ROOT__';

/**
 * Reject unsafe original server-field bytes without normalizing accepted values.
 *
 * @param mixed $value Candidate SAPI server field.
 */
function basil_cache_sanitize_dropin_server_value( mixed $value ): ?string {
	if ( ! is_string( $value ) ) {
		return null;
	}
	if ( 65536 < strlen( $value ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
		return BASIL_CACHE_DROPIN_INVALID_INPUT;
	}

	return $value;
}

/**
 * Read one pre-WordPress SAPI server field without normalizing cache-key bytes.
 *
 * INPUT_SERVER is not portable across SAPIs and may be empty under FastCGI even
 * when the web server populated $_SERVER. The drop-in runs before WordPress adds
 * magic quotes, so the strictly validated superglobal contains the needed bytes.
 *
 * @param string $name Server field name.
 */
function basil_cache_dropin_server_value( string $name ): ?string {
	$server = $_SERVER;
	$value  = $server[ $name ] ?? null;
	if ( is_string( $value ) && str_contains( $value, '\\' ) ) {
		return BASIL_CACHE_DROPIN_INVALID_INPUT;
	}

	return basil_cache_sanitize_dropin_server_value( $value );
}

/**
 * Resolve the request transport from server-controlled HTTPS indicators.
 */
function basil_cache_dropin_request_scheme(): string {
	$https = basil_cache_dropin_server_value( 'HTTPS' );
	$port  = basil_cache_dropin_server_value( 'SERVER_PORT' );
	if (
		BASIL_CACHE_DROPIN_INVALID_INPUT === $https
		|| BASIL_CACHE_DROPIN_INVALID_INPUT === $port
		|| (
			null !== $port
			&& (
				! ctype_digit( $port )
				|| 1 > (int) $port
				|| 65535 < (int) $port
			)
		)
	) {
		return BASIL_CACHE_DROPIN_INVALID_INPUT;
	}

	return (
		'on' === strtolower( $https ?? '' )
		|| '1' === $https
		|| '443' === $port
	) ? 'https' : 'http';
}

/**
 * Detect a known personalization cookie.
 *
 * @param string|null $header Raw Cookie header.
 */
function basil_cache_dropin_has_private_cookie( ?string $header ): bool {
	if ( null === $header || '' === trim( $header ) ) {
		return false;
	}

	foreach ( explode( ';', $header ) as $cookie ) {
		$separator = strpos( $cookie, '=' );
		if ( false === $separator ) {
			return true;
		}

		$name = strtolower( trim( substr( $cookie, 0, $separator ) ) );
		if ( '' === $name ) {
			return true;
		}

		foreach (
			array(
				'wordpress_',
				'wp-postpass_',
				'comment_author_',
				'wp_woocommerce_session_',
			) as $prefix
		) {
			if ( str_starts_with( $name, $prefix ) ) {
				return true;
			}
		}

		if (
			in_array(
				$name,
				array( 'phpsessid', 'woocommerce_items_in_cart', 'woocommerce_cart_hash' ),
				true
			)
			|| str_contains( $name, 'session' )
			|| str_contains( $name, 'cart' )
			|| str_contains( $name, 'auth' )
		) {
			return true;
		}
	}

	return false;
}

/**
 * Validate the complete pre-WordPress request and return its exact path.
 */
function basil_cache_dropin_request_path(): ?string {
	$method = basil_cache_dropin_server_value( 'REQUEST_METHOD' );
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
		return null;
	}

	if ( BASIL_CACHE_DROPIN_SITE_SCHEME !== basil_cache_dropin_request_scheme() ) {
		return null;
	}

	$query = basil_cache_dropin_server_value( 'QUERY_STRING' );
	if ( null !== $query && '' !== $query ) {
		return null;
	}

	$host = basil_cache_dropin_server_value( 'HTTP_HOST' );
	if (
		null === $host
		|| 1 === preg_match( '/[\x00-\x20\x7F]/', $host )
		|| ! hash_equals( BASIL_CACHE_DROPIN_SITE_HOST, strtolower( $host ) )
	) {
		return null;
	}

	$authorization = basil_cache_dropin_server_value( 'HTTP_AUTHORIZATION' )
		?? basil_cache_dropin_server_value( 'REDIRECT_HTTP_AUTHORIZATION' );
	if ( null !== $authorization && '' !== trim( $authorization ) ) {
		return null;
	}

	if (
		basil_cache_dropin_has_private_cookie(
			basil_cache_dropin_server_value( 'HTTP_COOKIE' )
		)
	) {
		return null;
	}

	$uri = basil_cache_dropin_server_value( 'REQUEST_URI' );
	if (
		null === $uri
		|| '' === $uri
		|| '/' !== $uri[0]
		|| false !== strpbrk( $uri, '?#\\' )
		|| 1 === preg_match( '/[\x00-\x20\x7F]/', $uri )
		|| 8192 < strlen( $uri )
	) {
		return null;
	}

	return $uri;
}

/**
 * Read exactly the requested byte count from a stream.
 *
 * @param SplFileObject $handle Open entry handle.
 * @param int           $length Required byte count.
 */
function basil_cache_dropin_read_exact( SplFileObject $handle, int $length ): ?string {
	$bytes        = '';
	$bytes_length = 0;
	while ( $bytes_length < $length && ! $handle->eof() ) {
		$chunk = $handle->fread( $length - $bytes_length );
		if ( false === $chunk || '' === $chunk ) {
			return null;
		}

		$bytes        .= $chunk;
		$bytes_length += strlen( $chunk );
	}

	return $bytes_length === $length ? $bytes : null;
}

/**
 * Validate metadata fields required for safe header and body streaming.
 *
 * @param mixed  $metadata   Decoded metadata.
 * @param string $key_digest Expected request key.
 * @param int    $file_size  Complete entry size.
 * @param int    $body_offset Known body offset.
 */
function basil_cache_dropin_valid_metadata(
	mixed $metadata,
	string $key_digest,
	int $file_size,
	int $body_offset
): bool {
	if ( ! is_array( $metadata ) || array_is_list( $metadata ) ) {
		return false;
	}

	$keys = array(
		'format_version',
		'key_digest',
		'created_at',
		'expires_at',
		'browser_ttl',
		'content_type',
		'etag',
		'rule_id',
		'body_length',
	);
	if (
		count( $keys ) !== count( $metadata )
		|| array() !== array_diff( array_keys( $metadata ), $keys )
	) {
		return false;
	}

	if (
		BASIL_CACHE_DROPIN_FORMAT_VERSION !== ( $metadata['format_version'] ?? null )
		|| ! is_string( $metadata['key_digest'] ?? null )
		|| ! hash_equals( $key_digest, $metadata['key_digest'] )
		|| ! is_int( $metadata['created_at'] ?? null )
		|| 0 > $metadata['created_at']
		|| ! (
			is_int( $metadata['expires_at'] ?? null )
			|| null === ( $metadata['expires_at'] ?? null )
		)
		|| ! is_int( $metadata['browser_ttl'] ?? null )
		|| 0 > $metadata['browser_ttl']
		|| 31536000 < $metadata['browser_ttl']
		|| ! is_string( $metadata['content_type'] ?? null )
		|| 1 !== preg_match(
			'/\Atext\/html(?:\s*;\s*charset=[A-Za-z0-9._-]+)?\z/Di',
			$metadata['content_type']
		)
		|| ! is_string( $metadata['etag'] ?? null )
		|| 1 !== preg_match( '/\A"[0-9a-f]{64}"\z/D', $metadata['etag'] )
		|| ! is_string( $metadata['rule_id'] ?? null )
		|| 1 !== preg_match(
			'/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D',
			$metadata['rule_id']
		)
		|| ! is_int( $metadata['body_length'] ?? null )
		|| 0 > $metadata['body_length']
		|| 10485760 < $metadata['body_length']
		|| $file_size !== $body_offset + $metadata['body_length']
	) {
		return false;
	}

	$now = time();
	if (
		$metadata['created_at'] > $now
		|| (
			null !== $metadata['expires_at']
			&& (
				$metadata['created_at'] >= $metadata['expires_at']
				|| $now >= $metadata['expires_at']
			)
		)
	) {
		return false;
	}

	return null === $metadata['expires_at']
		|| $metadata['browser_ttl'] <= $metadata['expires_at'] - $metadata['created_at'];
}

/**
 * Send cache response headers after metadata validation.
 *
 * @param array<string, mixed> $metadata Validated metadata.
 * @param int                  $age      Entry age in seconds.
 */
function basil_cache_dropin_send_headers( array $metadata, int $age ): void {
	header( 'Content-Type: ' . $metadata['content_type'] );
	header( 'Cache-Control: public, max-age=' . $metadata['browser_ttl'] . ', must-revalidate' );
	header( 'ETag: ' . $metadata['etag'] );
	header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $metadata['created_at'] ) . ' GMT' );
	header( 'Age: ' . $age );
	header( 'X-Basil-Cache: HIT' );
}

/**
 * Preserve the final immutable response state for miss-path publication.
 *
 * This callback only observes headers. A callback registered later replaces it,
 * leaving the initialized state null so the plugin safely skips publication.
 */
function basil_cache_dropin_capture_response_state(): void {
	$GLOBALS['basil_cache_response_state_v1'] = array(
		'status'  => http_response_code(),
		'headers' => headers_list(),
	);

	$publisher = $GLOBALS['basil_cache_response_publisher_v1'] ?? null;
	if (
		! is_array( $publisher )
		|| array( 0, 1 ) !== array_keys( $publisher )
		|| ! is_object( $publisher[0] )
		|| 'BasilCache\\PageCache\\ResponseCapture' !== get_class( $publisher[0] )
		|| 'publish_after_headers' !== $publisher[1]
		|| ! is_callable( $publisher )
	) {
		return;
	}

	try {
		$publisher();
	} catch ( Throwable ) {
		return;
	}
}

/**
 * Register final response observation only after an eligible cache miss.
 */
function basil_cache_dropin_prepare_miss_capture(): void {
	if (
		array_key_exists( 'basil_cache_response_state_v1', $GLOBALS )
		|| ! function_exists( 'header_register_callback' )
	) {
		return;
	}

	if ( header_register_callback( 'basil_cache_dropin_capture_response_state' ) ) {
		$GLOBALS['basil_cache_response_state_v1'] = null;
	}
}

$basil_cache_dropin_path = basil_cache_dropin_request_path();
if (
	null === $basil_cache_dropin_path
	|| ! in_array( BASIL_CACHE_DROPIN_SITE_SCHEME, array( 'http', 'https' ), true )
	|| str_contains( BASIL_CACHE_DROPIN_SITE_HOST, '__BASIL_CACHE_' )
	|| str_contains( BASIL_CACHE_DROPIN_STORAGE_ROOT, '__BASIL_CACHE_' )
) {
	return;
}

$basil_cache_dropin_key = hash(
	'sha256',
	BASIL_CACHE_DROPIN_SITE_SCHEME
		. "\0"
		. BASIL_CACHE_DROPIN_SITE_HOST
		. "\0"
		. $basil_cache_dropin_path
);

$basil_cache_dropin_file = BASIL_CACHE_DROPIN_STORAGE_ROOT
	. '/active/'
	. substr( $basil_cache_dropin_key, 0, 2 )
	. '/'
	. $basil_cache_dropin_key
	. '.php';
$basil_cache_dropin_root = BASIL_CACHE_DROPIN_STORAGE_ROOT;
if (
	is_link( $basil_cache_dropin_root )
	|| is_link( $basil_cache_dropin_root . '/active' )
	|| is_link( dirname( $basil_cache_dropin_file ) )
	|| is_link( $basil_cache_dropin_file )
	|| ! is_file( $basil_cache_dropin_file )
	|| ! is_readable( $basil_cache_dropin_file )
) {
	basil_cache_dropin_prepare_miss_capture();
	return;
}

$basil_cache_dropin_handle = null;
try {
	$basil_cache_dropin_handle = new SplFileObject( $basil_cache_dropin_file, 'rb' );
} catch ( RuntimeException ) {
	basil_cache_dropin_prepare_miss_capture();
	return;
}

$basil_cache_dropin_stat = $basil_cache_dropin_handle->fstat();

$basil_cache_dropin_guard = basil_cache_dropin_read_exact(
	$basil_cache_dropin_handle,
	strlen( BASIL_CACHE_DROPIN_GUARD )
);

$basil_cache_dropin_header_length = strlen( BASIL_CACHE_DROPIN_HEADER_PREFIX ) + 11;

$basil_cache_dropin_header = basil_cache_dropin_read_exact(
	$basil_cache_dropin_handle,
	$basil_cache_dropin_header_length
);
if (
	! is_array( $basil_cache_dropin_stat )
	|| ! isset( $basil_cache_dropin_stat['size'] )
	|| ! is_int( $basil_cache_dropin_stat['size'] )
	|| BASIL_CACHE_DROPIN_GUARD !== $basil_cache_dropin_guard
	|| null === $basil_cache_dropin_header
	|| ! str_starts_with( $basil_cache_dropin_header, BASIL_CACHE_DROPIN_HEADER_PREFIX )
	|| "\n" !== substr( $basil_cache_dropin_header, -1 )
) {
	basil_cache_dropin_prepare_miss_capture();
	return;
}

$basil_cache_dropin_length_text = substr(
	$basil_cache_dropin_header,
	strlen( BASIL_CACHE_DROPIN_HEADER_PREFIX ),
	10
);
if ( ! ctype_digit( $basil_cache_dropin_length_text ) ) {
	basil_cache_dropin_prepare_miss_capture();
	return;
}

$basil_cache_dropin_metadata_length = (int) $basil_cache_dropin_length_text;
if ( 1 > $basil_cache_dropin_metadata_length || 4096 < $basil_cache_dropin_metadata_length ) {
	basil_cache_dropin_prepare_miss_capture();
	return;
}

$basil_cache_dropin_json = basil_cache_dropin_read_exact(
	$basil_cache_dropin_handle,
	$basil_cache_dropin_metadata_length
);

$basil_cache_dropin_offset   = strlen( BASIL_CACHE_DROPIN_GUARD )
	+ $basil_cache_dropin_header_length
	+ $basil_cache_dropin_metadata_length;
$basil_cache_dropin_metadata = null;
if ( null !== $basil_cache_dropin_json ) {
	try {
		$basil_cache_dropin_metadata = json_decode(
			$basil_cache_dropin_json,
			true,
			16,
			JSON_THROW_ON_ERROR
		);
	} catch ( JsonException ) {
		$basil_cache_dropin_metadata = null;
	}
}

if (
	! basil_cache_dropin_valid_metadata(
		$basil_cache_dropin_metadata,
		$basil_cache_dropin_key,
		$basil_cache_dropin_stat['size'],
		$basil_cache_dropin_offset
	)
) {
	basil_cache_dropin_prepare_miss_capture();
	return;
}

$basil_cache_dropin_age = time() - $basil_cache_dropin_metadata['created_at'];
basil_cache_dropin_send_headers( $basil_cache_dropin_metadata, $basil_cache_dropin_age );

$basil_cache_dropin_if_none_match = basil_cache_dropin_server_value( 'HTTP_IF_NONE_MATCH' );
if ( null !== $basil_cache_dropin_if_none_match ) {
	foreach ( explode( ',', $basil_cache_dropin_if_none_match ) as $basil_cache_dropin_candidate ) {
		$basil_cache_dropin_candidate = trim( $basil_cache_dropin_candidate );
		if ( str_starts_with( $basil_cache_dropin_candidate, 'W/' ) ) {
			$basil_cache_dropin_candidate = substr( $basil_cache_dropin_candidate, 2 );
		}

		if (
			'*' === $basil_cache_dropin_candidate
			|| hash_equals(
				$basil_cache_dropin_metadata['etag'],
				$basil_cache_dropin_candidate
			)
		) {
			header( 'Content-Length: 0' );
			http_response_code( 304 );
			exit;
		}
	}
}

header( 'Content-Length: ' . $basil_cache_dropin_metadata['body_length'] );
if ( 'HEAD' === basil_cache_dropin_server_value( 'REQUEST_METHOD' ) ) {
	exit;
}

$basil_cache_dropin_handle->fpassthru();
exit;
