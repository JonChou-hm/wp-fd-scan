<?php
defined( 'ABSPATH' ) || exit;

/**
 * Smart URL suggestion engine.
 * Builds an index of all public URLs on the site and finds
 * the closest match to a 404 path using Levenshtein distance.
 */
class OF4301_Suggestions {

	const CACHE_KEY = 'of4301_url_index';
	const CACHE_TTL = HOUR_IN_SECONDS;

	// Maximum Levenshtein distance ratio to consider a suggestion valid (0–1).
	const MAX_RATIO = 0.5;

	/**
	 * Find the best URL suggestion for a 404 path.
	 * Returns full URL or empty string if nothing close enough found.
	 */
	public static function find( string $url ): string {
		$path  = strtolower( wp_parse_url( $url, PHP_URL_PATH ) ?? '/' );
		$index = self::get_index();

		if ( empty( $index ) ) {
			return '';
		}

		$best_score = PHP_INT_MAX;
		$best_url   = '';

		foreach ( $index as $candidate_path => $candidate_url ) {
			$dist = levenshtein( $path, $candidate_path );

			// Ratio check: distance relative to the longer string.
			$max_len = max( strlen( $path ), strlen( $candidate_path ) );
			if ( $max_len === 0 ) {
				continue;
			}
			$ratio = $dist / $max_len;

			if ( $ratio < self::MAX_RATIO && $dist < $best_score ) {
				$best_score = $dist;
				$best_url   = $candidate_url;
			}
		}

		return $best_url;
	}

	/**
	 * Get (or build) the URL index.
	 * Returns [ '/path/to/page' => 'https://example.com/path/to/page' ]
	 */
	public static function get_index(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		return self::build_index();
	}

	/**
	 * Build fresh index and cache it.
	 */
	public static function build_index(): array {
		$index = [];

		// 1. All published posts & pages (and custom post types).
		$post_types = get_post_types( [ 'public' => true ], 'names' );
		$posts      = get_posts( [
			'post_type'      => array_values( $post_types ),
			'post_status'    => 'publish',
			'numberposts'    => 2000,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );
		foreach ( $posts as $id ) {
			$link = get_permalink( $id );
			if ( $link ) {
				$path          = strtolower( wp_parse_url( $link, PHP_URL_PATH ) ?? '' );
				$index[ $path ] = $link;
			}
		}

		// 2. All public taxonomies (categories, tags, product_cat, etc.).
		$taxonomies = get_taxonomies( [ 'public' => true ], 'names' );
		foreach ( $taxonomies as $tax ) {
			$terms = get_terms( [ 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 500 ] );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$path          = strtolower( wp_parse_url( $link, PHP_URL_PATH ) ?? '' );
					$index[ $path ] = $link;
				}
			}
		}

		// 3. Static front page & blog page.
		foreach ( [ 'page_on_front', 'page_for_posts' ] as $opt ) {
			$pid = (int) get_option( $opt );
			if ( $pid ) {
				$link = get_permalink( $pid );
				if ( $link ) {
					$path          = strtolower( wp_parse_url( $link, PHP_URL_PATH ) ?? '' );
					$index[ $path ] = $link;
				}
			}
		}

		// Remove homepage (/) — no point suggesting it for everything.
		unset( $index['/'] );

		set_transient( self::CACHE_KEY, $index, self::CACHE_TTL );
		return $index;
	}

	/**
	 * Invalidate the cache (called on post save/delete, term update, etc.).
	 */
	public static function invalidate(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Return how many URLs are in the index.
	 */
	public static function index_count(): int {
		return count( self::get_index() );
	}
}
