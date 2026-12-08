<?php
/**
 * Temporarily sets up WordPress as if a given page were being viewed.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic;

use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * The editor previews templates with real content ("this post", "this
 * category"). Tags and widgets read the normal WordPress globals, so the
 * preview builds the matching query, swaps the globals, runs the callback and
 * restores everything. Only content the current user may read is used.
 *
 * Preview spec: { kind: single|archive|search|not_found, id?, taxonomy?, post_type?, author?, search? }
 */
final class PreviewScope {

	/**
	 * Run a callback with the globals of a preview target.
	 *
	 * @param array<string, mixed> $spec     Preview spec.
	 * @param callable             $callback Work to do inside the scope.
	 * @return mixed The callback's result.
	 */
	public static function run( array $spec, callable $callback ): mixed {
		global $wp_query, $wp_the_query, $post;

		$saved = array( $wp_query, $wp_the_query, $post );
		$query = self::query( $spec );

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in finally.
		$wp_query     = $query;
		$wp_the_query = $query;
		$post         = $query->post ?? null;
		// phpcs:enable

		if ( $post instanceof \WP_Post ) {
			setup_postdata( $post );
		}

		try {
			return $callback();
		} finally {
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
			list( $wp_query, $wp_the_query, $post ) = $saved;
			// phpcs:enable
			if ( $post instanceof \WP_Post ) {
				setup_postdata( $post );
			}
		}
	}

	/**
	 * Clean a preview spec from the editor. Unknown or unreadable targets
	 * fall back to "no specific content".
	 *
	 * @param mixed $raw Raw spec.
	 * @return array<string, mixed>
	 */
	public static function sanitize( mixed $raw ): array {
		$raw  = is_array( $raw ) ? $raw : array();
		$kind = in_array( $raw['kind'] ?? '', array( 'single', 'archive', 'search', 'not_found' ), true ) ? $raw['kind'] : '';
		$spec = array( 'kind' => $kind );

		if ( 'single' === $kind ) {
			$id         = absint( $raw['id'] ?? 0 );
			$spec['id'] = $id > 0 && current_user_can( 'read_post', $id ) ? $id : 0;
		}

		if ( 'archive' === $kind ) {
			$taxonomy = sanitize_key( (string) ( $raw['taxonomy'] ?? '' ) );
			$term     = absint( $raw['id'] ?? 0 );
			if ( '' !== $taxonomy && taxonomy_exists( $taxonomy ) && is_taxonomy_viewable( $taxonomy ) && $term > 0 && get_term( $term, $taxonomy ) instanceof \WP_Term ) {
				$spec['taxonomy'] = $taxonomy;
				$spec['id']       = $term;
			}
			$author = absint( $raw['author'] ?? 0 );
			if ( $author > 0 && get_userdata( $author ) ) {
				$spec['author'] = $author;
			}
			$type = sanitize_key( (string) ( $raw['post_type'] ?? '' ) );
			// Only public content types (never private ones such as form submissions).
			if ( '' !== $type && post_type_exists( $type ) && is_post_type_viewable( $type ) ) {
				$spec['post_type'] = $type;
			}
		}

		if ( 'search' === $kind ) {
			$spec['search'] = mb_substr( sanitize_text_field( (string) ( $raw['search'] ?? '' ) ), 0, 100 );
		}

		return $spec;
	}

	/**
	 * Build the query of a spec (only published, readable content).
	 *
	 * @param array<string, mixed> $spec Clean spec.
	 */
	private static function query( array $spec ): WP_Query {
		$per_page = (int) get_option( 'posts_per_page', 10 );

		switch ( $spec['kind'] ?? '' ) {
			case 'single':
				$id = (int) ( $spec['id'] ?? 0 );
				if ( 0 === $id ) {
					$latest = get_posts(
						array(
							'numberposts' => 1,
							'fields'      => 'ids',
						)
					);
					$id     = (int) ( $latest[0] ?? 0 );
				}
				$query              = new WP_Query(
					array(
						'p'           => $id,
						'post_type'   => (string) get_post_type( $id ),
						'post_status' => 'any',
					)
				);
				$query->is_single   = 'page' !== get_post_type( $id );
				$query->is_page     = 'page' === get_post_type( $id );
				$query->is_singular = true;
				$query->the_post();
				$query->rewind_posts();
				$query->queried_object    = get_post( $id );
				$query->queried_object_id = $id;
				return $query;

			case 'archive':
				$args = array( 'posts_per_page' => $per_page );
				if ( isset( $spec['taxonomy'] ) ) {
					$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Editor preview only.
						array(
							'taxonomy' => $spec['taxonomy'],
							'terms'    => (int) $spec['id'],
						),
					);
				} elseif ( isset( $spec['author'] ) ) {
					$args['author'] = (int) $spec['author'];
				} else {
					$args['post_type'] = $spec['post_type'] ?? 'post';
				}
				$query             = new WP_Query( $args );
				$query->is_archive = true;
				if ( isset( $spec['taxonomy'] ) ) {
					$query->is_category       = 'category' === $spec['taxonomy'];
					$query->is_tag            = 'post_tag' === $spec['taxonomy'];
					$query->is_tax            = ! $query->is_category && ! $query->is_tag;
					$query->queried_object    = get_term( (int) $spec['id'], (string) $spec['taxonomy'] );
					$query->queried_object_id = (int) $spec['id'];
				} elseif ( isset( $spec['author'] ) ) {
					$query->is_author         = true;
					$query->queried_object    = get_userdata( (int) $spec['author'] );
					$query->queried_object_id = (int) $spec['author'];
				} else {
					$query->is_post_type_archive = true;
					$query->queried_object       = get_post_type_object( (string) ( $spec['post_type'] ?? 'post' ) );
				}
				return $query;

			case 'search':
				$query            = new WP_Query(
					array(
						's'              => (string) ( $spec['search'] ?? '' ),
						'posts_per_page' => $per_page,
					)
				);
				$query->is_search = true;
				return $query;

			case 'not_found':
				$query = new WP_Query();
				$query->set_404();
				return $query;
		}//end switch

		return new WP_Query();
	}
}
