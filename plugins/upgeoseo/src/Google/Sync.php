<?php
/**
 * Pulling Google index statuses from UPGeoSEO.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Google;

use UPGeoSEO\Visibility\Store;

defined( 'ABSPATH' ) || exit;

/**
 * An hourly WP-Cron event pulls the statuses that changed since its cursor into post meta. It also caches the site
 * summary and the latest change events in an option. Screens read only these caches, never the API, so a list of 200
 * posts renders without a request.
 */
final class Sync {

	/**
	 * WP-Cron hook.
	 */
	const EVENT = 'upgeoseo_google_sync';

	/**
	 * Post meta with a post's latest status.
	 */
	const META = 'upgeoseo_google';

	/**
	 * Post meta present only while a post has open issues, holding its inspection time (ISO 8601, so it sorts). It
	 * lets the Indexing tab list problem posts, newest inspection first; the issues themselves are in META.
	 */
	const ISSUES_META = 'upgeoseo_google_issues';

	/**
	 * Option with the sync's state: since, cursor, events_since, last_run, last_error, retry_at.
	 */
	const STATE_OPTION = 'upgeoseo_google_sync';

	/**
	 * Option with the cached site summary and events.
	 */
	const SITE_OPTION = 'upgeoseo_google_site';

	/**
	 * Status pages per run.
	 */
	const MAX_PAGES = 10;

	/**
	 * Events kept.
	 */
	const MAX_EVENTS = 200;

	/**
	 * Verdicts of contract v1.
	 */
	const VERDICTS = array( 'indexed', 'not_indexed', 'pending', 'unknown', 'error' );

	/**
	 * Issue and event types of contract v1.
	 */
	const ISSUES = array( 'dropped', 'noindex', 'canonical_mismatch', 'crawled_not_indexed_14d' );

	/**
	 * Registers the cron handler.
	 */
	public static function register(): void {
		add_action( self::EVENT, array( self::class, 'cron' ) );
	}

	/**
	 * The cron handler: one run, its outcome kept in the sync state.
	 */
	public static function cron(): void {
		self::run();
	}

	/**
	 * Schedules the hourly sync, starting now.
	 */
	public static function schedule(): void {
		wp_clear_scheduled_hook( self::EVENT );
		wp_schedule_event( time(), 'hourly', self::EVENT );
	}

	/**
	 * The sync's state.
	 *
	 * @return array{since: string, cursor: string, events_since: string, last_run: int, last_error: string, retry_at: int}
	 */
	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'since'        => isset( $state['since'] ) ? (string) $state['since'] : '',
			'cursor'       => isset( $state['cursor'] ) ? (string) $state['cursor'] : '',
			'events_since' => isset( $state['events_since'] ) ? (string) $state['events_since'] : '',
			'last_run'     => isset( $state['last_run'] ) ? (int) $state['last_run'] : 0,
			'last_error'   => isset( $state['last_error'] ) ? (string) $state['last_error'] : '',
			'retry_at'     => isset( $state['retry_at'] ) ? (int) $state['retry_at'] : 0,
		);
	}

	/**
	 * The cached site summary and events.
	 *
	 * @return array{site: array<string, mixed>, events: array<int, array<string, mixed>>, fetched_at: int}
	 */
	public static function cache(): array {
		$cache = get_option( self::SITE_OPTION, array() );
		$cache = is_array( $cache ) ? $cache : array();
		return array(
			'site'       => isset( $cache['site'] ) && is_array( $cache['site'] ) ? $cache['site'] : array(),
			'events'     => isset( $cache['events'] ) && is_array( $cache['events'] ) ? $cache['events'] : array(),
			'fetched_at' => isset( $cache['fetched_at'] ) ? (int) $cache['fetched_at'] : 0,
		);
	}

	/**
	 * One sync run: statuses, then the site summary, then events. It stops at the first failure and records it; a
	 * 429 also holds back runs until its Retry-After.
	 *
	 * @return array{stored: int, error: string}
	 */
	public static function run(): array {
		$state = self::state();
		if ( ! Connection::is_usable() ) {
			return array(
				'stored' => 0,
				'error'  => __( 'The site is not connected to UPGeoSEO.', 'upgeoseo' ),
			);
		}
		if ( $state['retry_at'] > time() ) {
			return array(
				'stored' => 0,
				'error'  => __( 'UPGeoSEO asked to wait before the next sync.', 'upgeoseo' ),
			);
		}

		$stored = 0;
		$newest = $state['since'];
		$pages  = 0;
		do {
			$result = Api::statuses( $state['since'], $state['cursor'] );
			if ( is_wp_error( $result ) ) {
				return self::fail( $state, $result, $stored );
			}
			$items = isset( $result['body']['items'] ) && is_array( $result['body']['items'] ) ? $result['body']['items'] : array();
			foreach ( $items as $item ) {
				$at = is_array( $item ) ? self::store( $item ) : '';
				if ( '' !== $at ) {
					++$stored;
					$newest = strcmp( $at, $newest ) > 0 ? $at : $newest;
				}
			}
			$state['cursor'] = isset( $result['body']['next_cursor'] ) && is_string( $result['body']['next_cursor'] ) ? $result['body']['next_cursor'] : '';
			++$pages;
		} while ( '' !== $state['cursor'] && $pages < self::MAX_PAGES );
		if ( '' === $state['cursor'] ) {
			$state['since'] = $newest; // The walk is complete: the next one starts after the newest status seen.
		}

		$site = Api::site();
		if ( is_wp_error( $site ) ) {
			return self::fail( $state, $site, $stored );
		}
		$cache         = self::cache();
		$cache['site'] = self::site_summary( $site['body'] );
		if ( isset( $cache['site']['plan'] ) ) {
			Connection::set_plan( (string) $cache['site']['plan'] );
		}

		$events = Api::events( $state['events_since'] );
		if ( ! is_wp_error( $events ) && isset( $events['body']['items'] ) && is_array( $events['body']['items'] ) ) {
			foreach ( $events['body']['items'] as $event ) {
				$event = is_array( $event ) ? self::event( $event ) : null;
				if ( null !== $event ) {
					array_unshift( $cache['events'], $event );
					$state['events_since'] = strcmp( $event['detected_at'], $state['events_since'] ) > 0 ? $event['detected_at'] : $state['events_since'];
				}
			}
			$cache['events'] = array_slice( $cache['events'], 0, self::MAX_EVENTS );
		}
		$cache['fetched_at'] = time();
		update_option( self::SITE_OPTION, $cache, false );
		Store::refresh( $cache['site'] );

		$state['last_run']   = time();
		$state['last_error'] = '';
		$state['retry_at']   = 0;
		update_option( self::STATE_OPTION, $state, false );
		return array(
			'stored' => $stored,
			'error'  => '',
		);
	}

	/**
	 * Stores one status item on the post its URL belongs to.
	 *
	 * @param array<string, mixed> $item Status item (contract v1).
	 * @return string The item's inspected_at, or '' when the URL is not a post of this site.
	 */
	public static function store( array $item ): string {
		$url     = isset( $item['url'] ) && is_string( $item['url'] ) ? esc_url_raw( $item['url'] ) : '';
		$post_id = '' === $url ? 0 : url_to_postid( $url );
		if ( ! $post_id ) {
			return '';
		}
		$text   = static function ( $key ) use ( $item ) {
			return isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) ? sanitize_text_field( (string) $item[ $key ] ) : '';
		};
		$issues = isset( $item['issues'] ) && is_array( $item['issues'] ) ? array_values( array_intersect( self::ISSUES, $item['issues'] ) ) : array();
		$meta   = array(
			'verdict'          => in_array( $item['verdict'] ?? '', self::VERDICTS, true ) ? (string) $item['verdict'] : 'unknown',
			'coverage_state'   => $text( 'coverage_state' ),
			'indexing_state'   => $text( 'indexing_state' ),
			'robots_txt_state' => $text( 'robots_txt_state' ),
			'page_fetch_state' => $text( 'page_fetch_state' ),
			'google_canonical' => isset( $item['google_canonical'] ) && is_string( $item['google_canonical'] ) ? esc_url_raw( $item['google_canonical'] ) : '',
			'user_canonical'   => isset( $item['user_canonical'] ) && is_string( $item['user_canonical'] ) ? esc_url_raw( $item['user_canonical'] ) : '',
			'last_crawl_time'  => $text( 'last_crawl_time' ),
			'inspected_at'     => $text( 'inspected_at' ),
			'issues'           => $issues,
		);
		update_post_meta( $post_id, self::META, $meta );
		if ( $issues ) {
			update_post_meta( $post_id, self::ISSUES_META, '' !== $meta['inspected_at'] ? $meta['inspected_at'] : gmdate( 'c' ) );
		} else {
			delete_post_meta( $post_id, self::ISSUES_META );
		}
		return $meta['inspected_at'];
	}

	/**
	 * Records a failed run and returns its outcome.
	 *
	 * @param array<string, mixed> $state  Sync state, with the cursor reached.
	 * @param \WP_Error            $error  The failure.
	 * @param int                  $stored Statuses stored before it.
	 * @return array{stored: int, error: string}
	 */
	private static function fail( array $state, \WP_Error $error, int $stored ): array {
		$state['last_error'] = $error->get_error_message();
		// A plan limit (check_now_limit) is not a rate limit: it never holds back the sync.
		if ( 429 === Api::error_status( $error ) && 'upgeoseo_api_check_now_limit' !== $error->get_error_code() ) {
			$state['retry_at'] = time() + Api::retry_delay( $error );
		}
		update_option( self::STATE_OPTION, $state, false );
		return array(
			'stored' => $stored,
			'error'  => $state['last_error'],
		);
	}

	/**
	 * The site summary kept from GET /sites/{id}: property, Search Console health, budget, counts, and the plan fields
	 * (Plans::from_site()).
	 *
	 * @param array<string, mixed> $body Response body.
	 * @return array<string, mixed>
	 */
	private static function site_summary( array $body ): array {
		$gsc     = isset( $body['gsc'] ) && is_array( $body['gsc'] ) ? $body['gsc'] : array();
		$budget  = isset( $body['budget'] ) && is_array( $body['budget'] ) ? $body['budget'] : array();
		$counts  = isset( $body['counts'] ) && is_array( $body['counts'] ) ? $body['counts'] : array();
		$number  = static function ( array $from, string $key ): int {
			return isset( $from[ $key ] ) && is_numeric( $from[ $key ] ) ? (int) $from[ $key ] : 0;
		};
		$summary = array(
			'property' => isset( $body['property'] ) && is_string( $body['property'] ) ? sanitize_text_field( $body['property'] ) : '',
			'gsc'      => array(
				'status'     => isset( $gsc['status'] ) && in_array( $gsc['status'], array( 'ok', 'needs_reauth', 'missing' ), true ) ? $gsc['status'] : 'missing',
				'reauth_url' => isset( $gsc['reauth_url'] ) && is_string( $gsc['reauth_url'] ) ? esc_url_raw( $gsc['reauth_url'] ) : '',
			),
			'budget'   => array(
				'daily_limit' => $number( $budget, 'daily_limit' ),
				'used_today'  => $number( $budget, 'used_today' ),
				'resets_at'   => isset( $budget['resets_at'] ) && is_string( $budget['resets_at'] ) ? sanitize_text_field( $budget['resets_at'] ) : '',
			),
			'counts'   => array(
				'indexed'     => $number( $counts, 'indexed' ),
				'not_indexed' => $number( $counts, 'not_indexed' ),
				'pending'     => $number( $counts, 'pending' ),
				'unknown'     => $number( $counts, 'unknown' ),
				'error'       => $number( $counts, 'error' ),
			),
		);
		return array_merge( $summary, Plans::from_site( $body ) );
	}

	/**
	 * An event kept from GET /sites/{id}/events, or null when it is malformed.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array{id: string, url: string, type: string, detected_at: string}|null
	 */
	private static function event( array $event ): ?array {
		$type = isset( $event['type'] ) && is_string( $event['type'] ) ? $event['type'] : '';
		if ( ! in_array( $type, array_merge( self::ISSUES, array( 'resolved' ) ), true ) || empty( $event['url'] ) || empty( $event['detected_at'] ) ) {
			return null;
		}
		return array(
			'id'          => isset( $event['id'] ) && is_scalar( $event['id'] ) ? sanitize_text_field( (string) $event['id'] ) : '',
			'url'         => esc_url_raw( (string) $event['url'] ),
			'type'        => $type,
			'detected_at' => sanitize_text_field( (string) $event['detected_at'] ),
		);
	}
}
