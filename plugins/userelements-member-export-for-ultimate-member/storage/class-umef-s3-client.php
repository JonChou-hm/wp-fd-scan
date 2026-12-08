<?php
/**
 * Minimal S3 client using AWS Signature V4 + WordPress HTTP API.
 * Supports PutObject, DeleteObject, multipart upload, and presigned GET URLs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_S3_Client {

	const MULTIPART_THRESHOLD = 16777216; // 16 MB
	const PART_SIZE           = 8388608;  // 8 MB

	/** @var string */
	private $access_key;

	/** @var string */
	private $secret_key;

	/** @var string */
	private $region;

	/** @var string */
	private $bucket;

	/**
	 * @param string $access_key
	 * @param string $secret_key
	 * @param string $region
	 * @param string $bucket
	 */
	public function __construct( $access_key, $secret_key, $region, $bucket ) {
		$this->access_key = (string) $access_key;
		$this->secret_key = (string) $secret_key;
		$this->region     = (string) $region;
		$this->bucket     = (string) $bucket;
	}

	/**
	 * Upload a local file via PutObject or multipart.
	 *
	 * @param string               $local_path
	 * @param string               $key
	 * @param array<string, mixed> $meta Extra PutObject headers/fields (ContentType, ACL, CacheControl…).
	 * @return array{etag:string,key:string,size:int}|\WP_Error
	 */
	public function upload_file( $local_path, $key, array $meta = array() ) {
		$local_path = (string) $local_path;
		$key        = ltrim( (string) $key, '/' );
		if ( $local_path === '' || ! is_file( $local_path ) || ! is_readable( $local_path ) ) {
			return new WP_Error( 'umef_s3_missing_file', __( 'Export file missing or unreadable.', 'userelements-member-export-for-ultimate-member' ) );
		}
		$size = (int) filesize( $local_path );
		if ( $size >= self::MULTIPART_THRESHOLD ) {
			return $this->multipart_upload( $local_path, $key, $size, $meta );
		}
		$body = file_get_contents( $local_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $body ) {
			return new WP_Error( 'umef_s3_read_failed', __( 'Could not read export file for upload.', 'userelements-member-export-for-ultimate-member' ) );
		}
		$headers = $this->object_headers( $meta, $body );
		$response = $this->request( 'PUT', $key, $headers, $body );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$etag = (string) wp_remote_retrieve_header( $response, 'etag' );
		return array(
			'etag' => trim( $etag, '"' ),
			'key'  => $key,
			'size' => $size,
		);
	}

	/**
	 * @param string $key
	 * @return true|\WP_Error
	 */
	public function delete_object( $key ) {
		$key = ltrim( (string) $key, '/' );
		$response = $this->request( 'DELETE', $key );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return true;
	}

	/**
	 * @param string $key
	 * @param int    $expires_in Seconds.
	 * @return string
	 */
	public function get_presigned_url( $key, $expires_in = DAY_IN_SECONDS ) {
		$key        = ltrim( (string) $key, '/' );
		$expires_in = max( 60, min( (int) $expires_in, 604800 ) );
		$host       = $this->virtual_host();
		$amz_date   = gmdate( 'Ymd\THis\Z' );
		$date_stamp = gmdate( 'Ymd' );
		$credential = $this->access_key . '/' . $date_stamp . '/' . $this->region . '/s3/aws4_request';
		$query      = array(
			'X-Amz-Algorithm'     => 'AWS4-HMAC-SHA256',
			'X-Amz-Credential'    => $credential,
			'X-Amz-Date'          => $amz_date,
			'X-Amz-Expires'       => (string) $expires_in,
			'X-Amz-SignedHeaders' => 'host',
		);
		ksort( $query );
		$canonical_query = $this->build_query( $query );
		$canonical_uri   = '/' . $this->encode_key( $key );
		$canonical_headers = 'host:' . $host . "\n";
		$canonical_request = implode( "\n", array(
			'GET',
			$canonical_uri,
			$canonical_query,
			$canonical_headers,
			'host',
			'UNSIGNED-PAYLOAD',
		) );
		$string_to_sign = implode( "\n", array(
			'AWS4-HMAC-SHA256',
			$amz_date,
			$date_stamp . '/' . $this->region . '/s3/aws4_request',
			hash( 'sha256', $canonical_request ),
		) );
		$signature = hash_hmac( 'sha256', $string_to_sign, $this->signing_key( $date_stamp ) );
		return 'https://' . $host . $canonical_uri . '?' . $canonical_query . '&X-Amz-Signature=' . $signature;
	}

	/**
	 * @param string               $local_path
	 * @param string               $key
	 * @param int                  $size
	 * @param array<string, mixed> $meta
	 * @return array{etag:string,key:string,size:int}|\WP_Error
	 */
	private function multipart_upload( $local_path, $key, $size, array $meta ) {
		$init_headers = $this->object_headers( $meta, '' );
		unset( $init_headers['Content-Length'], $init_headers['x-amz-content-sha256'] );
		$init = $this->request( 'POST', $key, $init_headers, '', array( 'uploads' => '' ) );
		if ( is_wp_error( $init ) ) {
			return $init;
		}
		$xml = simplexml_load_string( (string) wp_remote_retrieve_body( $init ) );
		if ( ! $xml || empty( $xml->UploadId ) ) {
			return new WP_Error( 'umef_s3_multipart_init', __( 'S3 multipart upload could not start.', 'userelements-member-export-for-ultimate-member' ) );
		}
		$upload_id = (string) $xml->UploadId;
		$handle    = fopen( $local_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return new WP_Error( 'umef_s3_open_failed', __( 'Could not open export file for multipart upload.', 'userelements-member-export-for-ultimate-member' ) );
		}
		$parts    = array();
		$part_num = 1;
		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, self::PART_SIZE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( $chunk === false || $chunk === '' ) {
				break;
			}
			$part_headers = array(
				'Content-Type'         => 'application/octet-stream',
				'Content-Length'       => (string) strlen( $chunk ),
				'x-amz-content-sha256' => hash( 'sha256', $chunk ),
			);
			$part_response = $this->request(
				'PUT',
				$key,
				$part_headers,
				$chunk,
				array(
					'partNumber' => (string) $part_num,
					'uploadId'   => $upload_id,
				)
			);
			if ( is_wp_error( $part_response ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				$this->abort_multipart( $key, $upload_id );
				return $part_response;
			}
			$etag = trim( (string) wp_remote_retrieve_header( $part_response, 'etag' ), '"' );
			$parts[] = array(
				'PartNumber' => $part_num,
				'ETag'       => $etag,
			);
			$part_num++;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$complete_xml = '<CompleteMultipartUpload>';
		foreach ( $parts as $part ) {
			$complete_xml .= '<Part><PartNumber>' . (int) $part['PartNumber'] . '</PartNumber><ETag>"' . esc_xml( $part['ETag'] ) . '"</ETag></Part>';
		}
		$complete_xml .= '</CompleteMultipartUpload>';
		$complete = $this->request(
			'POST',
			$key,
			array(
				'Content-Type'         => 'application/xml',
				'Content-Length'       => (string) strlen( $complete_xml ),
				'x-amz-content-sha256' => hash( 'sha256', $complete_xml ),
			),
			$complete_xml,
			array( 'uploadId' => $upload_id )
		);
		if ( is_wp_error( $complete ) ) {
			$this->abort_multipart( $key, $upload_id );
			return $complete;
		}
		$etag = trim( (string) wp_remote_retrieve_header( $complete, 'etag' ), '"' );
		return array(
			'etag' => $etag,
			'key'  => $key,
			'size' => $size,
		);
	}

	/**
	 * @param string $key
	 * @param string $upload_id
	 * @return void
	 */
	private function abort_multipart( $key, $upload_id ) {
		$this->request( 'DELETE', $key, array(), '', array( 'uploadId' => $upload_id ) );
	}

	/**
	 * @param array<string, mixed> $meta
	 * @param string               $body
	 * @return array<string, string>
	 */
	private function object_headers( array $meta, $body ) {
		$content_type = isset( $meta['ContentType'] ) ? (string) $meta['ContentType'] : 'application/octet-stream';
		$headers      = array(
			'Content-Type'         => $content_type,
			'Content-Length'       => (string) strlen( (string) $body ),
			'x-amz-content-sha256' => hash( 'sha256', (string) $body ),
		);
		if ( ! empty( $meta['ACL'] ) ) {
			$headers['x-amz-acl'] = (string) $meta['ACL'];
		}
		if ( ! empty( $meta['CacheControl'] ) ) {
			$headers['Cache-Control'] = (string) $meta['CacheControl'];
		}
		if ( ! empty( $meta['ContentDisposition'] ) ) {
			$headers['Content-Disposition'] = (string) $meta['ContentDisposition'];
		}
		return $headers;
	}

	/**
	 * @param string               $method
	 * @param string               $key
	 * @param array<string, string> $headers
	 * @param string               $body
	 * @param array<string, string> $query
	 * @return array|\WP_Error
	 */
	private function request( $method, $key, array $headers = array(), $body = '', array $query = array() ) {
		$host     = $this->virtual_host();
		$uri_path = '/' . $this->encode_key( ltrim( $key, '/' ) );
		ksort( $query );
		$canonical_query = $this->build_query( $query );
		$url             = 'https://' . $host . $uri_path;
		if ( $canonical_query !== '' ) {
			$url .= '?' . $canonical_query;
		}

		if ( ! isset( $headers['x-amz-content-sha256'] ) ) {
			$headers['x-amz-content-sha256'] = $body === '' ? 'UNSIGNED-PAYLOAD' : hash( 'sha256', $body );
		}
		$amz_date              = gmdate( 'Ymd\THis\Z' );
		$date_stamp            = gmdate( 'Ymd' );
		$headers['host']       = $host;
		$headers['x-amz-date'] = $amz_date;

		$signed_header_keys = array_keys( $headers );
		$signed_header_keys = array_map( 'strtolower', $signed_header_keys );
		sort( $signed_header_keys );
		$canonical_headers = '';
		foreach ( $signed_header_keys as $header_key ) {
			foreach ( $headers as $name => $value ) {
				if ( strtolower( $name ) === $header_key ) {
					$canonical_headers .= $header_key . ':' . trim( (string) $value ) . "\n";
					break;
				}
			}
		}
		$signed_headers    = implode( ';', $signed_header_keys );
		$canonical_request = implode( "\n", array(
			strtoupper( $method ),
			$uri_path,
			$canonical_query,
			$canonical_headers,
			$signed_headers,
			$headers['x-amz-content-sha256'],
		) );
		$string_to_sign = implode( "\n", array(
			'AWS4-HMAC-SHA256',
			$amz_date,
			$date_stamp . '/' . $this->region . '/s3/aws4_request',
			hash( 'sha256', $canonical_request ),
		) );
		$signature = hash_hmac( 'sha256', $string_to_sign, $this->signing_key( $date_stamp ) );
		$headers['Authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $this->access_key . '/' . $date_stamp . '/' . $this->region . '/s3/aws4_request, SignedHeaders=' . $signed_headers . ', Signature=' . $signature;

		$args = array(
			'method'  => strtoupper( $method ),
			'headers' => $headers,
			'body'    => $body,
			'timeout' => 60,
		);
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			$body_snip = (string) wp_remote_retrieve_body( $response );
			if ( strlen( $body_snip ) > 400 ) {
				$body_snip = substr( $body_snip, 0, 400 ) . '…';
			}
			return new WP_Error(
				'umef_s3_http',
				sprintf(
					/* translators: 1: HTTP status, 2: response body */
					__( 'S3 request failed (%1$d): %2$s', 'userelements-member-export-for-ultimate-member' ),
					$code,
					$body_snip
				)
			);
		}
		return $response;
	}

	/**
	 * @return string
	 */
	private function virtual_host() {
		if ( $this->region === 'us-east-1' ) {
			return $this->bucket . '.s3.amazonaws.com';
		}
		return $this->bucket . '.s3.' . $this->region . '.amazonaws.com';
	}

	/**
	 * @param string $date_stamp Ymd
	 * @return string Binary signing key.
	 */
	private function signing_key( $date_stamp ) {
		$k_date    = hash_hmac( 'sha256', $date_stamp, 'AWS4' . $this->secret_key, true );
		$k_region  = hash_hmac( 'sha256', $this->region, $k_date, true );
		$k_service = hash_hmac( 'sha256', 's3', $k_region, true );
		return hash_hmac( 'sha256', 'aws4_request', $k_service, true );
	}

	/**
	 * @param array<string, string> $query
	 * @return string
	 */
	private function build_query( array $query ) {
		if ( empty( $query ) ) {
			return '';
		}
		$parts = array();
		foreach ( $query as $name => $value ) {
			$parts[] = rawurlencode( (string) $name ) . '=' . rawurlencode( (string) $value );
		}
		return implode( '&', $parts );
	}

	/**
	 * Encode object key path segments for URL / canonical request.
	 *
	 * @param string $key
	 * @return string
	 */
	private function encode_key( $key ) {
		$segments = explode( '/', $key );
		$segments = array_map( 'rawurlencode', $segments );
		return implode( '/', $segments );
	}
}
