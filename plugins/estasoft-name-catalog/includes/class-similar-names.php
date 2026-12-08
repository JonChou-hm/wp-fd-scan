<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes "similar names" dynamically - nothing is hard-coded or
 * manually curated. For a given name, we pull a bounded candidate pool
 * of other published names starting with the same letter, then rank
 * them by string-similarity (Levenshtein distance) in PHP and cache
 * the result for a day so repeat page views are fast.
 *
 * Note on scale: the candidate query filters by the first letter of
 * the title via a prepared LIKE, then LIMIT-bounds the result set
 * before any PHP comparison runs. This keeps the expensive part
 * (Levenshtein) working over at most a few hundred rows regardless of
 * how many total names exist. For directories beyond ~50-100k names,
 * consider adding a dedicated, indexed lookup table (see readme.txt).
 */
class WPNED_Similar {

	private static $instance = null;

	const CANDIDATE_LIMIT = 300;
	const CACHE_TTL        = DAY_IN_SECONDS;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// No hooks needed here beyond what's called on-demand from the
		// template; cache invalidation is triggered from
		// class-meta-fields.php on save.
	}

	/**
	 * Returns an array of similar names for the given post:
	 * array( array( 'ID' => int, 'title' => string, 'link' => string ), ... )
	 *
	 * @param int $post_id
	 * @param int $limit
	 * @return array
	 */
	public static function get_similar_names( $post_id, $limit = 20 ) {
		$post_id = absint( $post_id );
		$limit   = max( 1, min( 50, absint( $limit ) ) );

		$cache_key = self::cache_key( $post_id );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached && is_array( $cached ) ) {
			return array_slice( $cached, 0, $limit );
		}

		$title = get_the_title( $post_id );
		if ( '' === trim( (string) $title ) ) {
			return array();
		}

		$candidates = self::get_candidates( $post_id, $title );

		if ( empty( $candidates ) ) {
			set_transient( $cache_key, array(), self::CACHE_TTL );
			return array();
		}

		$scored = self::rank_by_similarity( $title, $candidates );

		set_transient( $cache_key, $scored, self::CACHE_TTL );

		return array_slice( $scored, 0, $limit );
	}

	/**
	 * Pulls a bounded pool of other published names sharing the same
	 * first letter. Uses a fully prepared statement - the only
	 * user-influenced value here (the letter) is derived server-side
	 * from the post's own title, never from request input.
	 *
	 * @param int    $exclude_id
	 * @param string $title
	 * @return array [ [ID, post_title], ... ]
	 */
	private static function get_candidates( $exclude_id, $title ) {
		global $wpdb;

		$first_letter = wpned_safe_substr( $title, 0, 1 );
		if ( '' === $first_letter ) {
			return array();
		}

		$like = $wpdb->esc_like( $first_letter ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title FROM {$wpdb->posts}
				 WHERE post_type = %s
				   AND post_status = %s
				   AND ID != %d
				   AND post_title LIKE %s
				 LIMIT %d",
				'wpned_name',
				'publish',
				$exclude_id,
				$like,
				self::CANDIDATE_LIMIT
			),
			ARRAY_A
		);

		return $rows ? $rows : array();
	}

	/**
	 * Ranks candidates by Levenshtein distance to the source title
	 * (case-insensitive), closest first.
	 *
	 * @param string $title
	 * @param array  $candidates
	 * @return array
	 */
	private static function rank_by_similarity( $title, $candidates ) {
		$source = function_exists( 'mb_strtolower' ) ? mb_strtolower( $title ) : strtolower( $title );

		$scored = array();

		foreach ( $candidates as $row ) {
			$candidate_title = $row['post_title'];
			$compare         = function_exists( 'mb_strtolower' ) ? mb_strtolower( $candidate_title ) : strtolower( $candidate_title );

			// levenshtein() only handles single-byte input reliably; that's
			// an acceptable approximation for a lightweight ranking signal
			// and never touches output escaping (it's not rendered).
			$distance = levenshtein( substr( $source, 0, 255 ), substr( $compare, 0, 255 ) );

			$scored[] = array(
				'ID'       => (int) $row['ID'],
				'title'    => $candidate_title,
				'link'     => get_permalink( (int) $row['ID'] ),
				'distance' => $distance,
			);
		}

		usort(
			$scored,
			function ( $a, $b ) {
				return $a['distance'] <=> $b['distance'];
			}
		);

		return $scored;
	}

	private static function cache_key( $post_id ) {
		return 'wpned_similar_' . $post_id;
	}

	/**
	 * Called from class-meta-fields.php whenever a name is saved, so a
	 * renamed title doesn't keep serving a stale similar-names list.
	 *
	 * @param int $post_id
	 */
	public static function clear_cache_for( $post_id ) {
		delete_transient( self::cache_key( absint( $post_id ) ) );
	}
}
