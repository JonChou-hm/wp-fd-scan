<?php
/**
 * Auto-Redirect Engine — automatically creates 301 redirects for high-hit 404s.
 *
 * Phase 6D: When the 404 tracker captures dead URLs with 10+ hits, this engine
 * finds the best redirect target by matching slugs against existing posts.
 * High-confidence matches are auto-redirected; low-confidence queued for approval.
 *
 * Supports: Redirection plugin (preferred), native WP rewrite rules (fallback).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Auto_Redirect {

	const MIN_HITS = 5;
	const HIGH_CONFIDENCE = 70; // Auto-redirect above this %

	/**
	 * Find redirect candidates from the 404 buffer.
	 *
	 * @return array List of { source_url, target_url, target_title, confidence, auto }
	 */
	public static function find_candidates(): array {
		$buffer = get_option( 'autorankme_404_buffer', array() );
		if ( empty( $buffer ) ) return array();

		$candidates = array();

		foreach ( $buffer as $entry ) {
			if ( ( $entry['hits'] ?? 0 ) < self::MIN_HITS ) continue;

			$url = $entry['url'] ?? '';
			if ( empty( $url ) ) continue;

			$match = self::find_best_match( $url );
			if ( $match ) {
				$candidates[] = array(
					'source_url'   => $url,
					'target_url'   => $match['url'],
					'target_title' => $match['title'],
					'target_id'    => $match['post_id'],
					'confidence'   => $match['confidence'],
					'hits'         => $entry['hits'],
					'auto'         => $match['confidence'] >= self::HIGH_CONFIDENCE,
				);
			}
		}

		// Sort by hits descending
		usort( $candidates, function( $a, $b ) { return $b['hits'] - $a['hits']; } );

		return $candidates;
	}

	/**
	 * Apply a redirect (creates it via Redirection plugin or WP rewrite).
	 *
	 * @param string $from Source URL path
	 * @param string $to   Target URL
	 * @return array { success, method, message }
	 */
	public static function apply_redirect( string $from, string $to ): array {
		// Normalize: ensure $from is a relative path
		$parsed = wp_parse_url( $from );
		$path = $parsed['path'] ?? $from;
		$path = '/' . ltrim( $path, '/' );

		// Strategy 1: Redirection plugin (if available)
		if ( self::has_redirection_plugin() ) {
			return self::apply_via_redirection_plugin( $path, $to );
		}

		// Strategy 2: Native WP redirect via option + template_redirect hook
		return self::apply_via_wp_option( $path, $to );
	}

	/**
	 * Get all AutoRankMe-managed redirects.
	 */
	public static function get_redirects(): array {
		return get_option( 'autorankme_redirects', array() );
	}

	/**
	 * Remove a redirect.
	 */
	public static function remove_redirect( string $from ): bool {
		$redirects = self::get_redirects();
		$path = '/' . ltrim( wp_parse_url( $from, PHP_URL_PATH ) ?? $from, '/' );

		if ( isset( $redirects[ $path ] ) ) {
			unset( $redirects[ $path ] );
			update_option( 'autorankme_redirects', $redirects );
			return true;
		}
		return false;
	}

	// ── Private methods ────────────────────────────────────────────────────

	/**
	 * Find the best matching published post for a dead URL.
	 */
	private static function find_best_match( string $url ): ?array {
		$parsed = wp_parse_url( $url );
		$path = trim( $parsed['path'] ?? '', '/' );
		if ( empty( $path ) ) return null;

		// Extract slug from path
		$segments = explode( '/', $path );
		$slug = end( $segments );
		$slug = preg_replace( '/\.[a-z]+$/', '', $slug ); // remove extension
		if ( empty( $slug ) ) return null;

		// Strategy 1: Exact slug match
		$post = self::find_by_slug( $slug );
		if ( $post ) {
			return array(
				'post_id'    => $post->ID,
				'url'        => get_permalink( $post->ID ),
				'title'      => $post->post_title,
				'confidence' => 95,
			);
		}

		// Strategy 2: Partial slug match (slug contains or is contained by existing)
		$slug_words = explode( '-', $slug );
		if ( count( $slug_words ) >= 2 ) {
			// Search for posts whose slug contains the core words
			$search_term = implode( ' ', array_slice( $slug_words, 0, 3 ) );
			$results = get_posts( array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				's'              => $search_term,
				'posts_per_page' => 5,
			) );

			if ( $results ) {
				// Score each result by slug similarity
				$best = null;
				$best_score = 0;

				foreach ( $results as $r ) {
					$r_slug_words = explode( '-', $r->post_name );
					$common = count( array_intersect( $slug_words, $r_slug_words ) );
					$score = $common / max( count( $slug_words ), count( $r_slug_words ) ) * 100;

					if ( $score > $best_score ) {
						$best_score = $score;
						$best = $r;
					}
				}

				if ( $best && $best_score >= 40 ) {
					return array(
						'post_id'    => $best->ID,
						'url'        => get_permalink( $best->ID ),
						'title'      => $best->post_title,
						'confidence' => intval( min( 85, $best_score ) ),
					);
				}
			}
		}

		// Strategy 3: Redirect to homepage (low confidence)
		return array(
			'post_id'    => 0,
			'url'        => home_url( '/' ),
			'title'      => 'Homepage',
			'confidence' => 20,
		);
	}

	private static function find_by_slug( string $slug ): ?WP_Post {
		$posts = get_posts( array(
			'name'           => $slug,
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'posts_per_page' => 1,
		) );
		return $posts[0] ?? null;
	}

	private static function has_redirection_plugin(): bool {
		return class_exists( 'Red_Item' ) || defined( 'REDIRECTION_FILE' );
	}

	private static function apply_via_redirection_plugin( string $from, string $to ): array {
		if ( ! class_exists( 'Red_Item' ) ) {
			return array( 'success' => false, 'method' => 'redirection', 'message' => 'Redirection class not found' );
		}

		try {
			Red_Item::create( array(
				'url'         => $from,
				'action_data' => array( 'url' => $to ),
				'action_type' => 'url',
				'action_code' => 301,
				'match_type'  => 'url',
				'group_id'    => 1,
			) );

			return array( 'success' => true, 'method' => 'redirection_plugin', 'message' => "301 redirect created: $from → $to" );
		} catch ( \Exception $e ) {
			return array( 'success' => false, 'method' => 'redirection', 'message' => $e->getMessage() );
		}
	}

	private static function apply_via_wp_option( string $from, string $to ): array {
		$redirects = self::get_redirects();
		$redirects[ $from ] = array(
			'to'         => $to,
			'code'       => 301,
			'created_at' => gmdate( 'c' ),
		);
		update_option( 'autorankme_redirects', $redirects );

		return array( 'success' => true, 'method' => 'wp_option', 'message' => "301 redirect stored: $from → $to" );
	}
}

/**
 * Handle AutoRankMe-managed redirects via template_redirect.
 * Only fires for redirects stored in autorankme_redirects option.
 */
add_action( 'template_redirect', function() {
	$raw = isset( $_SERVER['REQUEST_URI'] )
		? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) )
		: '';
	$path = '/' . ltrim( $raw, '/' );
	$path = strtok( $path, '?' ); // strip query string

	$redirects = get_option( 'autorankme_redirects', array() );
	if ( isset( $redirects[ $path ] ) ) {
		$target = $redirects[ $path ]['to'];
		$code = $redirects[ $path ]['code'] ?? 301;
		wp_redirect( $target, $code );
		exit;
	}
}, 1 ); // Priority 1 = very early
