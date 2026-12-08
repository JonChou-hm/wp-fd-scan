<?php
/**
 * REST route that copies a Design Library image into the Media Library.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the import route.
 */
function dosb_register_import_image_route() {
	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/import-image',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_import_image_callback',
			'permission_callback' => function () {
				return current_user_can( 'upload_files' );
			},
			'args'                => array(
				'url' => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'esc_url_raw',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'dosb_register_import_image_route' );

/**
 * Checks that a URL is inside one of the allowed image locations.
 *
 * @param string $url URL to check.
 * @return bool Whether the URL may be downloaded.
 */
function dosb_is_allowed_image_url( $url ) {
	$parts = wp_parse_url( $url );

	if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
		return false;
	}

	if ( false !== strpos( rawurldecode( $parts['path'] ), '..' ) ) {
		return false;
	}

	foreach ( dosb_get_image_sources() as $source ) {
		$allowed = wp_parse_url( $source );

		if (
			isset( $allowed['scheme'], $allowed['host'], $allowed['path'] ) &&
			$allowed['scheme'] === $parts['scheme'] &&
			$allowed['host'] === $parts['host'] &&
			0 === strpos( $parts['path'], $allowed['path'] )
		) {
			return true;
		}
	}

	return false;
}

/**
 * Formats the response for an attachment.
 *
 * @param int $attachment_id Attachment ID.
 * @return WP_REST_Response Response.
 */
function dosb_import_image_response( $attachment_id ) {
	return rest_ensure_response(
		array(
			'id'  => $attachment_id,
			'url' => wp_get_attachment_url( $attachment_id ),
		)
	);
}

/**
 * REST callback: copies an image and returns its new ID and URL.
 *
 * An image that was copied before is reused, found by its source URL.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response|WP_Error Response.
 */
function dosb_import_image_callback( WP_REST_Request $request ) {
	$url = $request->get_param( 'url' );

	if ( ! dosb_is_allowed_image_url( $url ) ) {
		return new WP_Error(
			'dosb_image_not_allowed',
			__( 'This image location is not allowed.', 'designorbital-starter-blocks' ),
			array( 'status' => 403 )
		);
	}

	$existing = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'meta_key'       => '_dosb_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);

	if ( ! empty( $existing ) ) {
		return dosb_import_image_response( (int) $existing[0] );
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$temp_file = download_url( $url, 60 );

	if ( is_wp_error( $temp_file ) ) {
		return new WP_Error(
			'dosb_image_download_failed',
			$temp_file->get_error_message(),
			array( 'status' => 502 )
		);
	}

	$name  = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	$check = wp_check_filetype_and_ext( $temp_file, $name );

	if ( empty( $check['type'] ) || ! in_array( $check['type'], array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) ) {
		wp_delete_file( $temp_file );

		return new WP_Error(
			'dosb_image_invalid_type',
			__( 'This file is not a supported image.', 'designorbital-starter-blocks' ),
			array( 'status' => 415 )
		);
	}

	// The same steps as an upload from the user's computer.
	$attachment_id = media_handle_sideload(
		array(
			'name'     => $name,
			'tmp_name' => $temp_file,
		),
		0
	);

	if ( file_exists( $temp_file ) ) {
		wp_delete_file( $temp_file );
	}

	if ( is_wp_error( $attachment_id ) ) {
		return new WP_Error(
			'dosb_image_import_failed',
			$attachment_id->get_error_message(),
			array( 'status' => 500 )
		);
	}

	update_post_meta( $attachment_id, '_dosb_source_url', $url );

	return dosb_import_image_response( $attachment_id );
}
