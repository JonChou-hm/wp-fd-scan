<?php
/**
 * Internal Link Candidates — provides post data for the SaaS linking engine.
 *
 * Phase 5: GET /internal-link-candidates returns all published posts with
 * title, excerpt, slug, URL, and stripped content (for anchor text matching).
 *
 * The SaaS backend uses this data to compute relevance scores and suggest
 * which pages should link to each other, with what anchor text.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Post_Meta {

	/**
	 * Get schema and featured image status for all published posts.
	 *
	 * @param int $limit Max posts to check
	 * @return array List of { post_id, title, url, has_schema, schema_types, has_featured_image }
	 */
	public static function get_optimization_status( int $limit = 500 ): array {
		$args = array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);

		$query = new WP_Query( $args );
		$results = array();

		foreach ( $query->posts as $post ) {
			$schema_raw = get_post_meta( $post->ID, '_autorankme_schema', true );
			$has_schema = ! empty( $schema_raw );
			$schema_types = array();

			if ( $has_schema ) {
				$decoded = json_decode( $schema_raw, true );
				if ( is_array( $decoded ) ) {
					if ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
						foreach ( $decoded['@graph'] as $item ) {
							if ( isset( $item['@type'] ) ) {
								$schema_types[] = $item['@type'];
							}
						}
					} elseif ( isset( $decoded['@type'] ) ) {
						$schema_types[] = $decoded['@type'];
					}
				}
			}

			$results[] = array(
				'post_id'             => $post->ID,
				'title'               => $post->post_title,
				'url'                 => get_permalink( $post->ID ),
				'has_schema'          => $has_schema,
				'schema_types'        => $schema_types,
				'has_featured_image'  => has_post_thumbnail( $post->ID ),
				'internal_link_count' => Autorankme_Internal_Links::count_internal_links( $post->post_content ),
			);
		}

		wp_reset_postdata();
		return $results;
	}
}

class Autorankme_Internal_Links {

	/**
	 * Get all published posts/pages as link candidates.
	 *
	 * @param array $opts {
	 *   @type string $post_type   Comma-separated post types (default: 'post,page')
	 *   @type int    $limit       Max posts to return (default: 500)
	 *   @type bool   $include_content Include stripped content for anchor matching (default: true)
	 * }
	 * @return array List of candidate posts
	 */
	public static function get_candidates( array $opts = array() ): array {
		$post_types = array_map( 'trim', explode( ',', $opts['post_type'] ?? 'post,page' ) );
		$limit      = absint( $opts['limit'] ?? 500 );
		$include_content = (bool) ( $opts['include_content'] ?? true );

		$args = array(
			'post_type'      => $post_types,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);

		$query = new WP_Query( $args );
		$candidates = array();

		foreach ( $query->posts as $post ) {
			$candidate = array(
				'post_id' => $post->ID,
				'title'   => $post->post_title,
				'excerpt' => wp_trim_words( $post->post_excerpt ?: wp_strip_all_tags( $post->post_content ), 40, '' ),
				'slug'    => $post->post_name,
				'url'     => get_permalink( $post->ID ),
				'type'    => $post->post_type,
				'date'    => $post->post_date,
			);

			if ( $include_content ) {
				// Strip HTML, limit to 2000 chars for API efficiency
				$clean = wp_strip_all_tags( $post->post_content );
				$candidate['content'] = mb_substr( $clean, 0, 2000 );
			}

			// Count existing internal links in this post
			$candidate['internal_link_count'] = self::count_internal_links( $post->post_content );

			$candidates[] = $candidate;
		}

		wp_reset_postdata();
		return $candidates;
	}

	/**
	 * Count internal links in post content.
	 *
	 * @param string $content Post content HTML
	 * @return int Number of internal links
	 */
	public static function count_internal_links( string $content ): int {
		$site_url = home_url();
		$count = 0;

		if ( preg_match_all( '/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>/i', $content, $matches ) ) {
			foreach ( $matches[1] as $href ) {
				// Count links that point to the same domain
				if ( strpos( $href, $site_url ) === 0 || ( strpos( $href, '/' ) === 0 && strpos( $href, '//' ) !== 0 ) ) {
					$count++;
				}
			}
		}

		return $count;
	}

	/**
	 * Get pages that need more internal links (fewer than threshold).
	 *
	 * @param int $threshold Minimum internal links a page should have
	 * @param int $limit     Max pages to return
	 * @return array Pages with few internal links
	 */
	public static function get_underlinked_pages( int $threshold = 3, int $limit = 50 ): array {
		$candidates = self::get_candidates( array( 'limit' => 200, 'include_content' => false ) );
		$underlinked = array();

		foreach ( $candidates as $c ) {
			if ( $c['internal_link_count'] < $threshold ) {
				$underlinked[] = $c;
			}
		}

		// Sort by fewest links first
		usort( $underlinked, function( $a, $b ) {
			return $a['internal_link_count'] - $b['internal_link_count'];
		} );

		return array_slice( $underlinked, 0, $limit );
	}
}
