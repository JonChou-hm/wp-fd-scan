<?php
/**
 * Persist audit run results.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Audit_Store {

	public const OPTION_KEY = 'boorsuc_seo_last_audit';

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get(): ?array {
		$data = get_option( self::OPTION_KEY, null );

		if ( ! is_array( $data ) ) {
			return null;
		}

		if ( ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
			$data['items']   = array_map( array( self::class, 'normalize_item' ), $data['items'] );
			$data['summary'] = self::summarize( $data['items'] );
		}

		return $data;
	}

	/**
	 * @param array<int, array<string, mixed>> $items Per-post audit rows.
	 */
	public static function save( array $items ): void {
		$items = array_map( array( self::class, 'normalize_item' ), $items );

		update_option(
			self::OPTION_KEY,
			array(
				'completed_at' => time(),
				'items'        => $items,
				'summary'      => self::summarize( $items ),
			),
			false
		);

		/**
		 * Fires after the latest audit is saved to Audit_Store.
		 * Pro add-on records multi-run history snapshots when licensed.
		 *
		 * @param array<int, array<string, mixed>> $items Per-post audit rows.
		 */
		do_action( 'boorsuc_seo_audit_completed', $items );
	}

	/**
	 * Replace or insert a single audit item (keeps list order by issue_count).
	 *
	 * @param array<string, mixed> $item
	 */
	public static function upsert_item( array $item ): void {
		$post_id = (int) ( $item['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return;
		}

		$item  = self::normalize_item( $item );
		$audit = self::get();
		$items = is_array( $audit['items'] ?? null ) ? $audit['items'] : array();

		$next  = array();
		$found = false;
		foreach ( $items as $existing ) {
			if ( is_array( $existing ) && (int) ( $existing['post_id'] ?? 0 ) === $post_id ) {
				$next[] = $item;
				$found  = true;
				continue;
			}
			$next[] = $existing;
		}

		if ( ! $found ) {
			$next[] = $item;
		}

		usort(
			$next,
			static function ( array $a, array $b ): int {
				return ( (int) ( $b['issue_count'] ?? 0 ) ) <=> ( (int) ( $a['issue_count'] ?? 0 ) );
			}
		);

		self::save( $next );
	}

	public static function clear(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_item_for_post( int $post_id ): ?array {
		if ( $post_id <= 0 ) {
			return null;
		}

		$audit = self::get();
		$items = is_array( $audit['items'] ?? null ) ? $audit['items'] : array();

		foreach ( $items as $item ) {
			if ( (int) ( $item['post_id'] ?? 0 ) === $post_id ) {
				return self::normalize_item( $item );
			}
		}

		return null;
	}

	/**
	 * Remove invalid issues and refresh issue_count for a stored row.
	 *
	 * @param array<string, mixed> $item Audit row.
	 * @return array<string, mixed>
	 */
	public static function normalize_item( array $item ): array {
		$post_type = (string) ( $item['post_type'] ?? '' );
		$post_id   = (int) ( $item['post_id'] ?? 0 );

		if ( '' === $post_type && $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post ) {
				$post_type           = $post->post_type;
				$item['post_type'] = $post_type;
			}
		}

		$issues              = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();
		$item['issues']      = Audit_Rules::filter_issues_for_post_type( $issues, $post_type );
		$item['issue_count'] = count( $item['issues'] );

		return $item;
	}

	/**
	 * One-time cleanup: persist normalized audit rows (drops stale missing_excerpt on pages).
	 */
	public static function maybe_refresh_stored_audit(): void {
		if ( get_option( 'boorsuc_seo_audit_normalized_excerpt', false ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$raw = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $raw ) || empty( $raw['items'] ) || ! is_array( $raw['items'] ) ) {
			update_option( 'boorsuc_seo_audit_normalized_excerpt', true, false );
			return;
		}

		$completed = ! empty( $raw['completed_at'] ) ? (int) $raw['completed_at'] : time();
		$items     = array_map( array( self::class, 'normalize_item' ), $raw['items'] );

		update_option(
			self::OPTION_KEY,
			array(
				'completed_at' => $completed,
				'items'        => $items,
				'summary'      => self::summarize( $items ),
			),
			false
		);

		update_option( 'boorsuc_seo_audit_normalized_excerpt', true, false );
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @return array{
	 *   total_posts:int,
	 *   with_issues:int,
	 *   issue_counts:array<string, int>,
	 *   tier_counts:array<string, int>,
	 *   by_code:array<string, int>,
	 *   posts_by_code:array<string, int>,
	 *   site_health_score:int
	 * }
	 */
	public static function summarize( array $items ): array {
		$with_issues   = 0;
		$by_severity   = array(
			'error'   => 0,
			'warning' => 0,
			'info'    => 0,
		);
		$by_tier       = array_fill_keys( Health_Score::tier_order(), 0 );
		$by_code       = array();
		$posts_by_code = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$open = Health_Score::score_issues_for_item( $item );
			if ( ! empty( $open ) ) {
				++$with_issues;
			}

			$codes_on_post = array();

			foreach ( $open as $issue ) {
				if ( ! is_array( $issue ) ) {
					continue;
				}

				$severity = (string) ( $issue['severity'] ?? 'info' );
				if ( isset( $by_severity[ $severity ] ) ) {
					++$by_severity[ $severity ];
				}

				$code = sanitize_key( (string) ( $issue['code'] ?? '' ) );
				$tier = Health_Score::tier_for_code( $code );
				if ( isset( $by_tier[ $tier ] ) ) {
					++$by_tier[ $tier ];
				}

				if ( '' !== $code ) {
					$by_code[ $code ] = (int) ( $by_code[ $code ] ?? 0 ) + 1;
					$codes_on_post[ $code ] = true;
				}
			}

			foreach ( array_keys( $codes_on_post ) as $code ) {
				$posts_by_code[ $code ] = (int) ( $posts_by_code[ $code ] ?? 0 ) + 1;
			}
		}

		arsort( $by_code );

		return array(
			'total_posts'       => count( $items ),
			'with_issues'       => $with_issues,
			'issue_counts'      => $by_severity,
			'tier_counts'       => $by_tier,
			'by_code'           => $by_code,
			'posts_by_code'     => $posts_by_code,
			'site_health_score' => Health_Score::site_average( $items ),
		);
	}
}
