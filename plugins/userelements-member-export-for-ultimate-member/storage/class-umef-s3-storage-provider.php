<?php
/**
 * Amazon S3 storage provider.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_S3_Storage_Provider implements UMEF_Storage_Provider {

	/** @var array<string, mixed> */
	private $settings;

	/**
	 * @param array<string, mixed> $settings
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * @return string
	 */
	public function get_slug() {
		return 's3';
	}

	/**
	 * @param string               $local_path
	 * @param array<string, mixed> $context
	 * @return array<string, mixed>|\WP_Error
	 */
	public function store( $local_path, array $context = array() ) {
		$local_path = (string) $local_path;
		if ( $local_path === '' || ! is_file( $local_path ) ) {
			return new WP_Error( 'umef_s3_missing', __( 'Export file not found.', 'userelements-member-export-for-ultimate-member' ) );
		}

		$client = $this->client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$key  = $this->build_object_key( $local_path, $context );
		$meta = array(
			'ContentType'        => $this->guess_content_type( $local_path ),
			'ContentDisposition' => 'attachment; filename="' . basename( $local_path ) . '"',
			'CacheControl'       => 'private, max-age=0, no-cache',
		);
		if ( ! empty( $this->settings['s3_object_acl'] ) && $this->settings['s3_object_acl'] !== 'private' ) {
			$meta['ACL'] = (string) $this->settings['s3_object_acl'];
		}

		/**
		 * Filter S3 object metadata before upload.
		 *
		 * @param array  $meta       PutObject-style meta.
		 * @param string $local_path Local file path.
		 * @param string $key        Object key.
		 * @param array  $context    Export context.
		 */
		$meta = apply_filters( 'umef_object_meta', $meta, $local_path, $key, $context );

		$result = $client->upload_file( $local_path, $key, is_array( $meta ) ? $meta : array() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$artifact = array(
			'provider'   => 's3',
			'bucket'     => (string) $this->settings['s3_bucket'],
			'region'     => (string) $this->settings['s3_region'],
			'key'        => $result['key'],
			'etag'       => $result['etag'],
			'size'       => $result['size'],
			'local_path' => $local_path,
		);

		if ( ! empty( $this->settings['s3_remove_local'] ) ) {
			@unlink( $local_path );
			$artifact['local_path'] = '';
			$artifact['local_removed'] = true;
		}

		return $artifact;
	}

	/**
	 * @param array<string, mixed> $artifact
	 * @param int                  $expiration
	 * @return string|\WP_Error
	 */
	public function get_download_url( array $artifact, $expiration = DAY_IN_SECONDS ) {
		$key = isset( $artifact['key'] ) ? (string) $artifact['key'] : '';
		if ( $key === '' ) {
			return new WP_Error( 'umef_s3_key', __( 'Missing S3 object key.', 'userelements-member-export-for-ultimate-member' ) );
		}

		$delivery_domain = isset( $this->settings['s3_delivery_domain'] ) ? trim( (string) $this->settings['s3_delivery_domain'] ) : '';
		$acl             = isset( $this->settings['s3_object_acl'] ) ? (string) $this->settings['s3_object_acl'] : 'private';

		// Public objects via CloudFront / custom domain: stable URL (bucket lifecycle still applies).
		if ( $delivery_domain !== '' && $acl === 'public-read' ) {
			$domain = preg_replace( '#^https?://#i', '', $delivery_domain );
			$domain = untrailingslashit( (string) $domain );
			$url    = 'https://' . $domain . '/' . ltrim( str_replace( '%2F', '/', rawurlencode( $key ) ), '/' );
			/**
			 * Filter the public delivery URL for an export artifact.
			 *
			 * @param string $url
			 * @param array  $artifact
			 * @param int    $expiration
			 */
			return apply_filters( 'umef_download_url', $url, $artifact, $expiration );
		}

		// Private: token that regenerates a short-lived presigned URL on access (email-friendly).
		$token = wp_generate_password( 32, false );
		set_transient(
			'umef_token_' . $token,
			array(
				'provider' => 's3',
				'bucket'   => isset( $artifact['bucket'] ) ? (string) $artifact['bucket'] : (string) $this->settings['s3_bucket'],
				'region'   => isset( $artifact['region'] ) ? (string) $artifact['region'] : (string) $this->settings['s3_region'],
				'key'      => $key,
			),
			$expiration
		);
		$url = add_query_arg(
			array(
				'action' => 'umef_download_secure',
				'token'  => $token,
			),
			admin_url( 'admin-ajax.php' )
		);

		/**
		 * Filter the download URL for an export artifact.
		 *
		 * @param string $url
		 * @param array  $artifact
		 * @param int    $expiration
		 */
		return apply_filters( 'umef_download_url', $url, $artifact, $expiration );
	}

	/**
	 * Create a fresh presigned URL for a stored token payload.
	 *
	 * @param array<string, mixed> $artifact
	 * @param int                  $expiration
	 * @return string|\WP_Error
	 */
	public function get_presigned_url( array $artifact, $expiration = HOUR_IN_SECONDS ) {
		$client = $this->client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$key = isset( $artifact['key'] ) ? (string) $artifact['key'] : '';
		if ( $key === '' ) {
			return new WP_Error( 'umef_s3_key', __( 'Missing S3 object key.', 'userelements-member-export-for-ultimate-member' ) );
		}
		$url = $client->get_presigned_url( $key, $expiration );
		return apply_filters( 'umef_download_url', $url, $artifact, $expiration );
	}

	/**
	 * @return true|\WP_Error
	 */
	public function test_connection() {
		$client = $this->client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$prefix = isset( $this->settings['s3_prefix'] ) ? (string) $this->settings['s3_prefix'] : 'umef-exports/';
		$key    = trailingslashit( trim( $prefix, '/' ) ) . '.um-export-write-test-' . wp_generate_password( 8, false ) . '.txt';
		$tmp    = wp_tempnam( 'um-export-s3-test' );
		if ( ! $tmp ) {
			return new WP_Error( 'umef_s3_temp', __( 'Could not create a temporary test file.', 'userelements-member-export-for-ultimate-member' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $tmp, 'um-export-write-test' );
		$result = $client->upload_file(
			$tmp,
			$key,
			array( 'ContentType' => 'text/plain' )
		);
		@unlink( $tmp );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$deleted = $client->delete_object( $key );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		return true;
	}

	/**
	 * @return UMEF_S3_Client|\WP_Error
	 */
	private function client() {
		$access = isset( $this->settings['s3_access_key'] ) ? (string) $this->settings['s3_access_key'] : '';
		$secret = isset( $this->settings['s3_secret_key'] ) ? (string) $this->settings['s3_secret_key'] : '';
		$region = isset( $this->settings['s3_region'] ) ? (string) $this->settings['s3_region'] : '';
		$bucket = isset( $this->settings['s3_bucket'] ) ? (string) $this->settings['s3_bucket'] : '';
		if ( $access === '' || $secret === '' || $region === '' || $bucket === '' ) {
			return new WP_Error( 'umef_s3_config', __( 'S3 credentials, region, or bucket are incomplete.', 'userelements-member-export-for-ultimate-member' ) );
		}
		return new UMEF_S3_Client( $access, $secret, $region, $bucket );
	}

	/**
	 * @param string               $local_path
	 * @param array<string, mixed> $context
	 * @return string
	 */
	private function build_object_key( $local_path, array $context ) {
		$prefix = isset( $this->settings['s3_prefix'] ) ? trim( (string) $this->settings['s3_prefix'], '/' ) : 'um-exports';
		$date   = gmdate( 'Y/m' );
		$name   = basename( $local_path );
		$key    = ( $prefix !== '' ? $prefix . '/' : '' ) . $date . '/' . $name;
		/**
		 * Filter the S3 object key for an export artifact.
		 *
		 * @param string $key
		 * @param string $local_path
		 * @param array  $context
		 */
		return (string) apply_filters( 'umef_object_key', $key, $local_path, $context );
	}

	/**
	 * @param string $local_path
	 * @return string
	 */
	private function guess_content_type( $local_path ) {
		$ext = strtolower( pathinfo( $local_path, PATHINFO_EXTENSION ) );
		$map = array(
			'csv'  => 'text/csv',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'txt'  => 'text/plain',
		);
		return isset( $map[ $ext ] ) ? $map[ $ext ] : 'application/octet-stream';
	}
}
