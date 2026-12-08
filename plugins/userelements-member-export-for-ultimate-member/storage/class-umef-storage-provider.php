<?php
/**
 * Storage provider contract for export artifacts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface UMEF_Storage_Provider {

	/**
	 * @return string Provider slug (local|s3).
	 */
	public function get_slug();

	/**
	 * Upload a local file and return artifact metadata.
	 *
	 * @param string               $local_path Absolute path to the finished export file.
	 * @param array<string, mixed> $context    Optional context (job_id, schedule_id, format…).
	 * @return array<string, mixed>|\WP_Error Artifact: provider, key, bucket, region, local_path, size, etag…
	 */
	public function store( $local_path, array $context = array() );

	/**
	 * Build a time-limited download URL for an artifact.
	 *
	 * @param array<string, mixed> $artifact   Stored artifact metadata.
	 * @param int                  $expiration Seconds until expiry.
	 * @return string|\WP_Error
	 */
	public function get_download_url( array $artifact, $expiration = DAY_IN_SECONDS );

	/**
	 * Verify the provider can write (and optionally delete) a test object.
	 *
	 * @return true|\WP_Error
	 */
	public function test_connection();
}
