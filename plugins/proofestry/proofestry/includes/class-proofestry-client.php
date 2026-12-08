<?php
/**
 * A small client for the Proofestry API. Every call fails soft: it returns a WP_Error and never throws, so an upload is never blocked by this plugin.
 * The API key is sent only in the Authorization header and is never put in a message, a log or a page.
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Proofestry_Client {

	const DEFAULT_BASE  = 'https://api.proofestry.dev';
	const CLEAN_LIMIT   = 1048576;    // Inline limit of clean_metadata and mark_content (bytes of the file).
	const SCAN_LIMIT    = 4194304;    // Inline limit of scan_file, scan_metadata, detect_provenance and check_redactions.
	const MAX_FILE      = 1073741824; // The largest file the API takes (1 GiB), through its upload jobs.
	const MEMORY_UPLOAD = 33554432;   // Without PHP's cURL a file over this many bytes cannot be uploaded (it would be read into memory).

	/** @var string */
	private $key;

	/**
	 * @param string $key The Proofestry API key (pf_live_... or pf_test_...).
	 */
	public function __construct( $key ) {
		$this->key = (string) $key;
	}

	/**
	 * The API base URL: https only, except 127.0.0.1 and localhost (development). Set PROOFESTRY_API_BASE in wp-config.php to point elsewhere.
	 *
	 * @return string
	 */
	public static function base() {
		$base = defined( 'PROOFESTRY_API_BASE' ) ? (string) PROOFESTRY_API_BASE : self::DEFAULT_BASE;
		$base = untrailingslashit( $base );
		$host = wp_parse_url( $base, PHP_URL_HOST );
		if ( 0 !== strpos( $base, 'https://' ) && ! in_array( $host, array( '127.0.0.1', 'localhost' ), true ) ) {
			return self::DEFAULT_BASE;
		}
		return $base;
	}

	/**
	 * A key looks right (shape only; the service decides whether it is valid).
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	public static function looks_like_key( $key ) {
		return 1 === preg_match( '/^pf_(live|test)_[A-Za-z0-9]{16,64}$/', (string) $key );
	}

	/**
	 * @param string $method HTTP method.
	 * @param string $path   Path under /sub (for example /v1/usage).
	 * @param array|null $body JSON body.
	 * @param int $timeout   Seconds.
	 * @return array|WP_Error Decoded JSON on success.
	 */
	public function request( $method, $path, $body = null, $timeout = 15, array $extra_headers = array() ) {
		if ( '' === $this->key ) {
			return new WP_Error( 'proofestry_no_key', __( 'No Proofestry API key is set.', 'proofestry' ) );
		}
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array_merge(
				array(
					'Authorization' => 'Bearer ' . $this->key,
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
					'User-Agent'    => self::user_agent(),
				),
				$extra_headers
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::base() . '/sub' . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'proofestry_unreachable', __( 'Proofestry could not be reached.', 'proofestry' ) );
		}
		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 && is_array( $decoded ) ) {
			return $decoded;
		}
		$messages = array(
			401 => __( 'The Proofestry API key was not accepted.', 'proofestry' ),
			402 => __( 'The Proofestry subscription needs attention: its payment failed.', 'proofestry' ),
			404 => __( 'This Proofestry feature is not available yet.', 'proofestry' ),
			409 => __( 'The file already carries Content Credentials, so it was left unchanged.', 'proofestry' ),
			413 => __( 'The file is too large for this call.', 'proofestry' ),
			415 => __( 'Proofestry does not support this file type.', 'proofestry' ),
			429 => __( 'The Proofestry rate limit was reached; try again in a moment.', 'proofestry' ),
		);
		$message = isset( $messages[ $status ] ) ? $messages[ $status ] : __( 'Proofestry returned an error.', 'proofestry' );
		if ( 422 === $status && is_array( $decoded ) && isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
			$message = $decoded['message'];
		}
		$retry = (int) wp_remote_retrieve_header( $response, 'retry-after' );
		return new WP_Error( 'proofestry_http_' . $status, $message, array( 'status' => $status, 'retry_after' => $retry > 0 ? min( $retry, 3600 ) : 0 ) );
	}

	/**
	 * @return string
	 */
	public static function user_agent() {
		return 'proofestry-wordpress/' . PROOFESTRY_VERSION . '; WordPress/' . get_bloginfo( 'version' );
	}

	/**
	 * A free route outside /sub (no key needed), for example POST /v1/ledgers.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path (for example /v1/ledgers).
	 * @param array|null $body   JSON body.
	 * @return array|WP_Error
	 */
	public function request_free( $method, $path, $body = null ) {
		$args = array(
			'method'      => $method,
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => array( 'Accept' => 'application/json', 'Content-Type' => 'application/json', 'User-Agent' => self::user_agent() ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::base() . $path, $args );
		$decoded  = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 300 || ! is_array( $decoded ) ) {
			return new WP_Error( 'proofestry_unreachable', __( 'Proofestry could not be reached.', 'proofestry' ) );
		}
		return $decoded;
	}

	/**
	 * Create the site's compliance ledger once (a free call) and remember it. Marks made through this plugin are added to it, and the report is made from it.
	 *
	 * @return array|WP_Error array( 'id' => string, 'token' => string ).
	 */
	public function ledger() {
		$id    = (string) get_option( 'proofestry_ledger_id', '' );
		$token = (string) get_option( 'proofestry_ledger_token', '' );
		if ( '' !== $id && '' !== $token ) {
			return array( 'id' => $id, 'token' => $token );
		}
		$made = $this->request_free( 'POST', '/v1/ledgers', array( 'label' => substr( wp_strip_all_tags( get_bloginfo( 'name' ) ), 0, 100 ) ) );
		if ( is_wp_error( $made ) || empty( $made['ledger_id'] ) || empty( $made['token'] ) ) {
			return new WP_Error( 'proofestry_ledger', __( 'The compliance ledger could not be created.', 'proofestry' ) );
		}
		update_option( 'proofestry_ledger_id', sanitize_text_field( $made['ledger_id'] ), false );
		update_option( 'proofestry_ledger_token', sanitize_text_field( $made['token'] ), false );
		return array( 'id' => (string) $made['ledger_id'], 'token' => (string) $made['token'] );
	}

	/**
	 * @return array|WP_Error Plan, limits and the units left.
	 */
	public function usage() {
		return $this->request( 'GET', '/v1/usage' );
	}

	/**
	 * Remove metadata from a JPEG, PNG or WebP of up to 1 MiB in one call. Larger images go through job() (see Proofestry_Tasks).
	 *
	 * @param string $bytes File contents.
	 * @return array|WP_Error array( 'bytes' => string, 'report' => array ).
	 */
	public function clean( $bytes ) {
		if ( strlen( $bytes ) > self::CLEAN_LIMIT ) {
			return new WP_Error( 'proofestry_too_large', __( 'The image is larger than 1 MB for a single call; it goes through an upload job instead.', 'proofestry' ) );
		}
		$result = $this->request( 'POST', '/v1/scan/metadata/clean', array( 'file_base64' => base64_encode( $bytes ) ), 20 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$cleaned = isset( $result['cleaned_file_base64'] ) ? base64_decode( (string) $result['cleaned_file_base64'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $cleaned || '' === $cleaned ) {
			return new WP_Error( 'proofestry_bad_response', __( 'Proofestry returned no cleaned file.', 'proofestry' ) );
		}
		unset( $result['cleaned_file_base64'] );
		return array( 'bytes' => $cleaned, 'report' => $result );
	}

	/**
	 * Scan a document or image for hidden content, active content and prompt-injection text (up to 4 MiB in one call).
	 *
	 * @param string $bytes File contents.
	 * @return array|WP_Error The scan result (overall_risk, findings, ...).
	 */
	public function scan( $bytes ) {
		if ( strlen( $bytes ) > self::SCAN_LIMIT ) {
			return new WP_Error( 'proofestry_too_large', __( 'The file is larger than 4 MB for a single call; it goes through an upload job instead.', 'proofestry' ) );
		}
		return $this->request( 'POST', '/v1/scan/file', array( 'file_base64' => base64_encode( $bytes ) ), 25 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Mark an image of up to 1 MiB with a compliance profile (a signed manifest, a watermark and a fingerprint). Larger images go through job().
	 *
	 * @param string $bytes   File contents.
	 * @param array  $options Request fields: profile, provider_name, system_name, system_version, strip_metadata, ledger_id, ...
	 * @param string $ledger_token The ledger's token when `ledger_id` is in the options.
	 * @return array|WP_Error array( 'bytes' => string, 'report' => array ).
	 */
	public function mark( $bytes, array $options, $ledger_token = '' ) {
		if ( strlen( $bytes ) > self::CLEAN_LIMIT ) {
			return new WP_Error( 'proofestry_too_large', __( 'The image is larger than 1 MB for a single call; it goes through an upload job instead.', 'proofestry' ) );
		}
		$headers = '' !== $ledger_token ? array( 'X-Resource-Token' => $ledger_token ) : array();
		$result  = $this->request( 'POST', '/v1/provenance/mark', array_merge( $options, array( 'file_base64' => base64_encode( $bytes ) ) ), 40, $headers ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$marked = isset( $result['marked_file_base64'] ) ? base64_decode( (string) $result['marked_file_base64'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $marked || '' === $marked ) {
			return new WP_Error( 'proofestry_bad_response', __( 'Proofestry returned no marked file.', 'proofestry' ) );
		}
		unset( $result['marked_file_base64'] );
		return array( 'bytes' => $marked, 'report' => $result );
	}

	/**
	 * One inline call that takes a file as base64 (scan_metadata, detect_provenance, check_redactions, scan_file) for a file of up to 4 MiB.
	 *
	 * @param string $tool_path Path under /sub, for example /v1/scan/provenance.
	 * @param string $file      File path.
	 * @return array|WP_Error
	 */
	public function inline_file( $tool_path, $file ) {
		$size = filesize( $file );
		if ( false === $size || $size > self::SCAN_LIMIT ) {
			return new WP_Error( 'proofestry_too_large', __( 'The file is larger than 4 MB for a single call.', 'proofestry' ) );
		}
		$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $bytes ) {
			return new WP_Error( 'proofestry_read', __( 'The file could not be read.', 'proofestry' ) );
		}
		return $this->request( 'POST', $tool_path, array( 'file_base64' => base64_encode( $bytes ) ), 30 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	// ---- Upload jobs: files over the inline limits, up to 1 GiB. The file is streamed from and to disk; it is never held in memory. ----

	/**
	 * Create an upload job (1 unit; the result is charged when it is fetched).
	 *
	 * @param string $tool_path Path under /sub, for example /v1/scan/metadata/clean.
	 * @param string $name      File name (informational).
	 * @param int    $size      Exact size in bytes.
	 * @param array  $options   Extra request fields (mark options).
	 * @param array  $headers   Extra headers (X-Resource-Token for a ledger).
	 * @return array|WP_Error array( 'job_id', 'token', 'upload' => array( 'url', 'fields' ), ... )
	 */
	public function job_create( $tool_path, $name, $size, array $options = array(), array $headers = array() ) {
		if ( $size < 1 || $size > self::MAX_FILE ) {
			return new WP_Error( 'proofestry_too_large', __( 'The file is larger than 1 GiB, which is the most Proofestry takes.', 'proofestry' ) );
		}
		$job = $this->request( 'POST', $tool_path . '/jobs', array_merge( $options, array( 'filename' => substr( sanitize_file_name( $name ), 0, 200 ), 'size_bytes' => (int) $size ) ), 20, $headers );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		if ( empty( $job['job_id'] ) || empty( $job['token'] ) || empty( $job['upload']['url'] ) || ! isset( $job['upload']['fields'] ) || ! is_array( $job['upload']['fields'] ) ) {
			return new WP_Error( 'proofestry_bad_response', __( 'Proofestry returned an unexpected answer when creating the upload.', 'proofestry' ) );
		}
		return $job;
	}

	/**
	 * Upload the file to the job's presigned form, streaming it from disk (PHP's cURL reads the file as it sends).
	 *
	 * @param array  $upload The `upload` part of the created job: url and fields.
	 * @param string $file   File path.
	 * @return true|WP_Error
	 */
	public function job_upload( array $upload, $file ) {
		$url = (string) $upload['url'];
		$url = 0 === strpos( $url, '/' ) ? self::base() . $url : $url;
		if ( 0 !== strpos( $url, 'https://' ) && ! in_array( wp_parse_url( $url, PHP_URL_HOST ), array( '127.0.0.1', 'localhost' ), true ) ) {
			return new WP_Error( 'proofestry_bad_response', __( 'Proofestry returned an upload address this plugin will not use.', 'proofestry' ) );
		}
		$size = filesize( $file );
		if ( function_exists( 'curl_init' ) && class_exists( 'CURLFile' ) ) {
			$fields         = $upload['fields'];
			$fields['file'] = new CURLFile( $file, 'application/octet-stream', 'upload' );
			$hook           = static function ( $handle ) use ( $fields ) {
				curl_setopt( $handle, CURLOPT_POSTFIELDS, $fields ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
			};
			add_action( 'http_api_curl', $hook, 10, 1 );
			$response = wp_remote_post( $url, array( 'timeout' => 900, 'redirection' => 0, 'body' => 'x', 'headers' => array( 'User-Agent' => self::user_agent() ) ) );
			remove_action( 'http_api_curl', $hook, 10 );
		} elseif ( false !== $size && $size <= self::MEMORY_UPLOAD ) {
			$boundary = wp_generate_password( 24, false );
			$body     = '';
			foreach ( $upload['fields'] as $name => $value ) {
				$body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"" . str_replace( '"', '', (string) $name ) . "\"\r\n\r\n" . $value . "\r\n";
			}
			$body    .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"file\"; filename=\"upload\"\r\nContent-Type: application/octet-stream\r\n\r\n" . file_get_contents( $file ) . "\r\n--" . $boundary . "--\r\n"; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$response = wp_remote_post( $url, array( 'timeout' => 300, 'redirection' => 0, 'body' => $body, 'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary, 'User-Agent' => self::user_agent() ) ) );
		} else {
			return new WP_Error( 'proofestry_no_curl', __( 'Files over 32 MB need the PHP cURL extension on this server to be uploaded without using a lot of memory.', 'proofestry' ) );
		}
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'proofestry_upload', __( 'The file could not be uploaded to Proofestry.', 'proofestry' ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error( 'proofestry_upload', __( 'Proofestry did not accept the upload.', 'proofestry' ), array( 'status' => $status ) );
		}
		return true;
	}

	/**
	 * @param string $tool_path Path under /sub.
	 * @param string $job_id    Job id.
	 * @param string $token     The job's token.
	 * @return array|WP_Error status (awaiting_upload, running, done, failed), tier, error, error_message.
	 */
	public function job_status( $tool_path, $job_id, $token ) {
		return $this->request( 'GET', $tool_path . '/jobs/' . rawurlencode( $job_id ), null, 15, array( 'X-Resource-Token' => $token ) );
	}

	/**
	 * Fetch the result of a finished job (this is the charged call).
	 *
	 * @param string $tool_path Path under /sub.
	 * @param string $tier      The tier named by the status.
	 * @param string $job_id    Job id.
	 * @param string $token     The job's token.
	 * @return array|WP_Error
	 */
	public function job_result( $tool_path, $tier, $job_id, $token ) {
		return $this->request( 'GET', $tool_path . '/results/' . rawurlencode( $tier ) . '/' . rawurlencode( $job_id ), null, 60, array( 'X-Resource-Token' => $token ) );
	}

	/**
	 * Download a produced file (the result's short-lived link) straight to disk.
	 *
	 * @param string $url  The result's download_url (https, or the local development host).
	 * @param string $dest Destination path.
	 * @return true|WP_Error
	 */
	public function download( $url, $dest ) {
		if ( 0 === strpos( $url, '/' ) ) {
			$url = self::base() . $url;
		}
		if ( 0 !== strpos( $url, 'https://' ) && ! in_array( wp_parse_url( $url, PHP_URL_HOST ), array( '127.0.0.1', 'localhost' ), true ) ) {
			return new WP_Error( 'proofestry_bad_response', __( 'Proofestry returned a download address this plugin will not use.', 'proofestry' ) );
		}
		$response = wp_remote_get( $url, array( 'timeout' => 900, 'redirection' => 0, 'stream' => true, 'filename' => $dest, 'headers' => array( 'User-Agent' => self::user_agent() ) ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			wp_delete_file( $dest );
			return new WP_Error( 'proofestry_download', __( 'The produced file could not be downloaded.', 'proofestry' ) );
		}
		return true;
	}
}
