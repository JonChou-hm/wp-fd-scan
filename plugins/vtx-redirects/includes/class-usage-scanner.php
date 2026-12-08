<?php
/**
 * Site content usage scanner.
 *
 * @package VTX_Redirects
 */

namespace Vortex\Vtx_Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Searches site content for redirect path references.
 */
final class Usage_Scanner {
	const RESULT_LIMIT = 100;

	/**
	 * Search post content for source/destination references.
	 *
	 * @param string $source      Source path.
	 * @param string $destination Destination.
	 * @return array<int,array<string,mixed>>
	 */
	public function scan( $source, $destination ) {
		$needles = array_filter(
			array_unique(
				array(
					Normalizer::source_path( $source ),
					Normalizer::destination( $destination ),
				)
			)
		);

		if ( empty( $needles ) ) {
			return array();
		}

		$post_ids = array();

		foreach ( $needles as $needle ) {
			$query = new \WP_Query(
				array(
					's'                   => $needle,
					'post_type'           => 'any',
					'post_status'         => 'any',
					'posts_per_page'      => self::RESULT_LIMIT,
					'fields'              => 'ids',
					'orderby'             => 'modified',
					'order'               => 'DESC',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);

			$post_ids = array_merge( $post_ids, $query->posts );
		}

		$post_ids = array_slice( array_values( array_unique( array_map( 'absint', $post_ids ) ) ), 0, self::RESULT_LIMIT );
		$results  = array();

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
				continue;
			}

			$results[] = array(
				'id'     => (int) $post->ID,
				'title'  => get_the_title( $post->ID ) ? get_the_title( $post->ID ) : __( '(no title)', 'vtx-redirects' ),
				'type'   => sanitize_key( $post->post_type ),
				'status' => sanitize_key( $post->post_status ),
				'edit'   => get_edit_post_link( $post->ID, 'raw' ),
				'view'   => get_permalink( $post->ID ),
			);
		}

		return $results;
	}
}
