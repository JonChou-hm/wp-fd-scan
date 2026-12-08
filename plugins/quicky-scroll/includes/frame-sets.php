<?php
/**
 * Frame sets: the image sequences made by the Video to Frames converter.
 * The frames themselves are ordinary Media Library images; a set only remembers
 * their order so the hero block can use them in one click.
 */

namespace Quicky_Scroll;

defined( 'ABSPATH' ) || exit;

const REST_NAMESPACE = 'quicky-scroll/v1';

/** Largest video the converter accepts, in MB. The video never leaves the browser; this keeps its memory use sensible. */
const MAX_VIDEO_MB = 50;

/** Most frames one set may hold. */
const MAX_FRAMES = 300;

/** Saved sets, newest first. */
function get_frame_sets() {
	$sets = get_option( SETS_OPTION, [] );
	return is_array( $sets ) ? array_values( $sets ) : [];
}

/** One saved set by ID, or null. */
function get_frame_set( $id ) {
	foreach ( get_frame_sets() as $set ) {
		if ( ( $set['id'] ?? '' ) === $id ) {
			return prepare_frame_set( $set );
		}
	}
	return null;
}

/**
 * Whether the current user may remove a set from the list: the person who made it,
 * or an editor (anyone who can edit other people's posts). Sets saved before the
 * maker was recorded count as made by nobody, so only editors can remove those.
 */
function can_delete_frame_set( array $set ) {
	$author = (int) ( $set['author'] ?? 0 );
	return ( $author && get_current_user_id() === $author ) || current_user_can( 'edit_others_posts' );
}

/** A set as the REST API returns it: frames that were deleted from the Media Library are dropped. */
function prepare_frame_set( array $set ) {
	$frames = array_values( array_filter( array_map( 'absint', (array) ( $set['frames'] ?? [] ) ), function ( $id ) {
		return 'attachment' === get_post_type( $id );
	} ) );
	return [
		'id'         => (string) ( $set['id'] ?? '' ),
		'name'       => (string) ( $set['name'] ?? '' ),
		'frames'     => $frames,
		'width'      => (int) ( $set['width'] ?? 0 ),
		'height'     => (int) ( $set['height'] ?? 0 ),
		'created'    => (int) ( $set['created'] ?? 0 ),
		'poster'     => $frames ? (string) wp_get_attachment_image_url( $frames[0], 'thumbnail' ) : '',
		'can_delete' => can_delete_frame_set( $set ),
	];
}

add_action( 'rest_api_init', function () {
	register_rest_route( REST_NAMESPACE, '/frame-sets', [
		[
			'methods'             => \WP_REST_Server::READABLE,
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'callback'            => function () {
				return rest_ensure_response( array_map( __NAMESPACE__ . '\prepare_frame_set', get_frame_sets() ) );
			},
		],
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'permission_callback' => function () {
				return current_user_can( 'upload_files' );
			},
			'args'                => [
				'name'   => [
					'type'      => 'string',
					'required'  => true,
					'minLength' => 1,
					'maxLength' => 100,
				],
				'frames' => [
					'type'     => 'array',
					'required' => true,
					'items'    => [ 'type' => 'integer' ],
					'minItems' => 2,
					'maxItems' => MAX_FRAMES,
				],
				'width'  => [ 'type' => 'integer', 'minimum' => 0, 'default' => 0 ],
				'height' => [ 'type' => 'integer', 'minimum' => 0, 'default' => 0 ],
			],
			'callback'            => function ( \WP_REST_Request $request ) {
				$frames = array_map( 'absint', $request['frames'] );
				foreach ( $frames as $id ) {
					if ( ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
						return new \WP_Error( 'quicky_scroll_bad_frame', __( 'One of the frames is not an image you can use.', 'quicky-scroll' ), [ 'status' => 400 ] );
					}
				}
				$set  = [
					'id'      => strtolower( wp_generate_password( 12, false ) ),
					'name'    => sanitize_text_field( $request['name'] ),
					'frames'  => $frames,
					'width'   => (int) $request['width'],
					'height'  => (int) $request['height'],
					'created' => time(),
					'author'  => get_current_user_id(),
				];
				$sets = get_frame_sets();
				array_unshift( $sets, $set );
				update_option( SETS_OPTION, $sets, false );
				return rest_ensure_response( prepare_frame_set( $set ) );
			},
		],
	] );

	// Forgets a set. Its images stay in the Media Library.
	register_rest_route( REST_NAMESPACE, '/frame-sets/(?P<id>[a-z0-9]+)', [
		'methods'             => \WP_REST_Server::DELETABLE,
		'permission_callback' => function () {
			return current_user_can( 'upload_files' );
		},
		'callback'            => function ( \WP_REST_Request $request ) {
			$sets  = get_frame_sets();
			$found = null;
			$kept  = [];
			foreach ( $sets as $set ) {
				if ( null === $found && ( $set['id'] ?? '' ) === $request['id'] ) {
					$found = $set;
				} else {
					$kept[] = $set;
				}
			}
			if ( null === $found ) {
				return new \WP_Error( 'quicky_scroll_not_found', __( 'That frame set no longer exists.', 'quicky-scroll' ), [ 'status' => 404 ] );
			}
			if ( ! can_delete_frame_set( $found ) ) {
				return new \WP_Error( 'quicky_scroll_forbidden', __( 'Only the person who made this frame set, or an editor, can remove it.', 'quicky-scroll' ), [ 'status' => rest_authorization_required_code() ] );
			}
			update_option( SETS_OPTION, $kept, false );
			return rest_ensure_response( [ 'deleted' => true ] );
		},
	] );
} );

/**
 * Frames uploaded by the converter only get the small thumbnail size. The hero
 * always uses the full image, so the other sizes would just fill the disk
 * (a 150-frame set would otherwise create several hundred extra files).
 */
function is_frame_upload() {
	return defined( 'REST_REQUEST' ) && REST_REQUEST
		&& ! empty( $_GET['quicky_scroll_frame'] ) // phpcs:ignore WordPress.Security.NonceVerification -- size choice only; the REST route checks permissions
		&& current_user_can( 'upload_files' );
}

add_filter( 'intermediate_image_sizes_advanced', function ( $sizes ) {
	return is_frame_upload() ? array_intersect_key( $sizes, [ 'thumbnail' => true ] ) : $sizes;
} );

// Frames over 2560 px would also get a "-scaled" copy, and the hero would play
// that smaller copy instead of the frame the converter made.
add_filter( 'big_image_size_threshold', function ( $threshold ) {
	return is_frame_upload() ? false : $threshold;
} );
