<?php
/**
 * Content Staleness Monitor — detects pages that haven't been updated
 * recently and may be losing rankings.
 *
 * Phase 6E: Scans post_modified dates for all published content. Pages
 * older than a configurable threshold (default 90 days) are flagged as stale.
 * Pushes stale page list to the SaaS backend for auto-refresh queuing.
 *
 * AutoRankMe's proactive approach: don't wait for rankings to drop.
 * Detect stale content before Google penalizes it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Staleness_Monitor {

	const DEFAULT_THRESHOLD_DAYS = 90;

	/**
	 * Scan all published content for staleness.
	 *
	 * @param int $threshold_days Pages older than this are stale
	 * @return array { stale: [], fresh: [], stats: {} }
	 */
	// Pages to exclude from staleness check (non-content informational pages)
	const EXCLUDED_SLUGS = array(
		'privacy', 'privacy-policy', 'terms', 'terms-of-service', 'terms-and-conditions',
		'contact', 'contact-us', 'about', 'about-us', 'disclaimer',
		'sitemap', 'cookie-policy', 'cookies', 'gdpr', 'legal',
		'imprint', 'impressum', 'responsible-gambling', 'responsible-gaming',
	);

	public static function scan( int $threshold_days = 0 ): array {
		if ( $threshold_days <= 0 ) {
			$threshold_days = self::DEFAULT_THRESHOLD_DAYS;
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$threshold_days} days" ) );

		$all_posts = get_posts( array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'modified',
			'order'          => 'ASC', // oldest first
		) );

		// Filter out non-content pages (privacy, contact, sitemap, etc.)
		$all_posts = array_filter( $all_posts, function( $post ) {
			$slug = $post->post_name;
			// Exclude by slug match
			if ( in_array( $slug, self::EXCLUDED_SLUGS, true ) ) return false;
			// Exclude homepage
			if ( $post->ID == get_option( 'page_on_front' ) ) return false;
			// Exclude very short pages (< 100 words) — likely not content pages
			$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
			if ( $word_count < 100 ) return false;
			return true;
		} );
		$all_posts = array_values( $all_posts ); // reindex

		$stale = array();
		$fresh = array();

		foreach ( $all_posts as $post ) {
			$modified = $post->post_modified_gmt;
			$days_old = floor( ( time() - strtotime( $modified ) ) / DAY_IN_SECONDS );

			$entry = array(
				'post_id'      => $post->ID,
				'title'        => $post->post_title,
				'url'          => get_permalink( $post->ID ),
				'type'         => $post->post_type,
				'modified_at'  => $modified,
				'days_since'   => $days_old,
				'word_count'   => str_word_count( wp_strip_all_tags( $post->post_content ) ),
			);

			if ( $modified < $cutoff ) {
				$entry['staleness'] = self::calculate_staleness( $days_old, $threshold_days );
				$stale[] = $entry;
			} else {
				$fresh[] = $entry;
			}
		}

		$avg_age = 0;
		if ( count( $all_posts ) > 0 ) {
			$total_days = array_sum( array_map( function( $p ) {
				return floor( ( time() - strtotime( $p->post_modified_gmt ) ) / DAY_IN_SECONDS );
			}, $all_posts ) );
			$avg_age = round( $total_days / count( $all_posts ) );
		}

		return array(
			'stale' => $stale,
			'fresh' => $fresh,
			'stats' => array(
				'total'          => count( $all_posts ),
				'stale_count'    => count( $stale ),
				'fresh_count'    => count( $fresh ),
				'stale_pct'      => count( $all_posts ) > 0 ? round( count( $stale ) / count( $all_posts ) * 100 ) : 0,
				'avg_age_days'   => $avg_age,
				'threshold_days' => $threshold_days,
				'oldest_days'    => ! empty( $stale ) ? $stale[0]['days_since'] : 0,
			),
		);
	}

	/**
	 * Get just the stale pages (for dashboard display).
	 */
	public static function get_stale_pages( int $limit = 50, int $threshold_days = 0 ): array {
		$result = self::scan( $threshold_days );
		return array_slice( $result['stale'], 0, $limit );
	}

	/**
	 * Mark a page as refreshed (updates post_modified to now).
	 * Called after the SaaS pushes updated content.
	 */
	public static function mark_refreshed( int $post_id ): bool {
		$result = wp_update_post( array(
			'ID'                => $post_id,
			'post_modified'     => current_time( 'mysql' ),
			'post_modified_gmt' => current_time( 'mysql', true ),
		) );
		return ! is_wp_error( $result );
	}

	/**
	 * Calculate a staleness severity score (0-100).
	 * Higher = more urgent to refresh.
	 */
	private static function calculate_staleness( int $days_old, int $threshold ): int {
		// Linear scale: at threshold = 20, at 2x threshold = 60, at 3x = 90+
		$ratio = $days_old / max( 1, $threshold );
		$score = intval( min( 100, $ratio * 30 + 10 ) );
		return $score;
	}
}
