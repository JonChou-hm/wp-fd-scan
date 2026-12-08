<?php
/**
 * The cached AI visibility results.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Visibility;

use UPGeoSEO\Google\Api;
use UPGeoSEO\Google\Plans;

defined( 'ABSPATH' ) || exit;

/**
 * One option, upgeoseo_visibility (not autoloaded), keeps the latest finished run and, on Pro, the weekly history.
 * The AI visibility tab reads only this cache. The hourly sync refreshes it when the backend reports a newer run, and a
 * snapshot started from the tab stores its run when it finishes.
 */
final class Store {

	/**
	 * Option name.
	 */
	const OPTION = 'upgeoseo_visibility';

	/**
	 * Engines the plugin knows by name; others are kept by their key.
	 */
	const ENGINES = array( 'google_ai_overview', 'google_ai_mode', 'chatgpt', 'perplexity', 'gemini' );

	/**
	 * Run statuses of contract v1.
	 */
	const STATUSES = array( 'queued', 'running', 'done', 'partial', 'failed' );

	/**
	 * Results kept per run.
	 */
	const MAX_RESULTS = 100;

	/**
	 * The cache: the latest run (or null), the history and when it was fetched.
	 *
	 * @return array{run: array<string, mixed>|null, history: array<int, array<string, mixed>>, fetched_at: int}
	 */
	public static function get(): array {
		$value = get_option( self::OPTION, array() );
		$value = is_array( $value ) ? $value : array();
		return array(
			'run'        => isset( $value['run'] ) && is_array( $value['run'] ) ? $value['run'] : null,
			'history'    => isset( $value['history'] ) && is_array( $value['history'] ) ? $value['history'] : array(),
			'fetched_at' => isset( $value['fetched_at'] ) ? (int) $value['fetched_at'] : 0,
		);
	}

	/**
	 * Stores a finished run (done or partial). Unfinished runs are not stored.
	 *
	 * @param array<string, mixed> $body A run body of contract v1: run, summary, results, competitors.
	 * @return array<string, mixed>|null The stored run, or null when the body is not a finished run.
	 */
	public static function save_run( array $body ): ?array {
		$run = self::run( $body );
		if ( null === $run || ! in_array( $run['status'], array( 'done', 'partial' ), true ) ) {
			return null;
		}
		$cache               = self::get();
		$cache['run']        = $run;
		$cache['fetched_at'] = time();
		update_option( self::OPTION, $cache, false );
		return $run;
	}

	/**
	 * Stores the weekly history.
	 *
	 * @param array<string, mixed> $body History body: weeks.
	 */
	public static function save_history( array $body ): void {
		$weeks = array();
		foreach ( (array) ( $body['weeks'] ?? array() ) as $week ) {
			if ( ! is_array( $week ) || empty( $week['week'] ) || ! is_string( $week['week'] ) ) {
				continue;
			}
			$by_engine = array();
			foreach ( (array) ( $week['by_engine'] ?? array() ) as $engine => $rate ) {
				if ( is_numeric( $rate ) ) {
					$by_engine[ sanitize_key( (string) $engine ) ] = self::rate( $rate );
				}
			}
			$weeks[] = array(
				'week'          => sanitize_text_field( $week['week'] ),
				'citation_rate' => self::rate( $week['citation_rate'] ?? 0 ),
				'cited'         => self::count( $week['cited'] ?? 0 ),
				'prompts'       => self::count( $week['prompts'] ?? 0 ),
				'by_engine'     => $by_engine,
			);
		}
		$cache            = self::get();
		$cache['history'] = array_slice( $weeks, -52 );
		update_option( self::OPTION, $cache, false );
	}

	/**
	 * Refreshes the cache after a sync: fetches the latest run only when the backend reports another run ID, and the
	 * history on Pro and Agency.
	 *
	 * @param array<string, mixed> $site The cached site summary.
	 */
	public static function refresh( array $site ): void {
		if ( ! isset( $site['visibility'] ) || ! is_array( $site['visibility'] ) ) {
			return;
		}
		$latest = (string) ( $site['visibility']['latest_run_id'] ?? '' );
		$cache  = self::get();
		if ( '' === $latest || ( null !== $cache['run'] && $cache['run']['id'] === $latest ) ) {
			return;
		}
		$result = Api::visibility_latest();
		if ( is_wp_error( $result ) ) {
			return;
		}
		self::save_run( $result['body'] );
		if ( Plans::FREE !== Plans::normalize( $site['plan'] ?? '' ) ) {
			$history = Api::visibility_history( 12 );
			if ( ! is_wp_error( $history ) ) {
				self::save_history( $history['body'] );
			}
		}
	}

	/**
	 * Removes the cache.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * A run body, cleaned: run fields, summary, up to MAX_RESULTS results and competitors. Null when malformed.
	 *
	 * @param array<string, mixed> $body Run body.
	 * @return array<string, mixed>|null
	 */
	public static function run( array $body ): ?array {
		$run = isset( $body['run'] ) && is_array( $body['run'] ) ? $body['run'] : null;
		if ( null === $run || empty( $run['id'] ) || ! is_scalar( $run['id'] ) ) {
			return null;
		}
		$text    = static function ( array $from, string $key ): string {
			return isset( $from[ $key ] ) && is_scalar( $from[ $key ] ) ? sanitize_text_field( (string) $from[ $key ] ) : '';
		};
		$engines = array();
		foreach ( (array) ( $run['engines'] ?? array() ) as $engine ) {
			if ( is_array( $engine ) && ! empty( $engine['engine'] ) && is_string( $engine['engine'] ) ) {
				$engines[] = array(
					'engine' => sanitize_key( $engine['engine'] ),
					'status' => in_array( $engine['status'] ?? '', array( 'done', 'timeout', 'error' ), true ) ? $engine['status'] : 'error',
				);
			}
		}
		$summary = isset( $body['summary'] ) && is_array( $body['summary'] ) ? $body['summary'] : array();
		$results = array();
		foreach ( array_slice( (array) ( $body['results'] ?? array() ), 0, self::MAX_RESULTS ) as $result ) {
			if ( ! is_array( $result ) || empty( $result['prompt'] ) || ! is_string( $result['prompt'] ) ) {
				continue;
			}
			$results[] = array(
				'prompt'       => sanitize_text_field( $result['prompt'] ),
				'source_query' => $text( $result, 'source_query' ),
				'engine'       => isset( $result['engine'] ) && is_string( $result['engine'] ) ? sanitize_key( $result['engine'] ) : '',
				'cited'        => ! empty( $result['cited'] ),
				'mentioned'    => ! empty( $result['mentioned'] ),
				'cited_urls'   => self::urls( $result['cited_urls'] ?? array() ),
				'top_sources'  => self::domains( $result['top_sources'] ?? array() ),
			);
		}
		$competitors = array();
		foreach ( (array) ( $body['competitors'] ?? array() ) as $competitor ) {
			if ( is_array( $competitor ) && ! empty( $competitor['domain'] ) && is_string( $competitor['domain'] ) ) {
				$competitors[] = array(
					'domain'    => self::domain( $competitor['domain'] ),
					'citations' => self::count( $competitor['citations'] ?? 0 ),
				);
			}
		}
		return array(
			'id'          => sanitize_text_field( (string) $run['id'] ),
			'kind'        => in_array( $run['kind'] ?? '', array( 'snapshot', 'weekly' ), true ) ? $run['kind'] : 'snapshot',
			'status'      => in_array( $run['status'] ?? '', self::STATUSES, true ) ? $run['status'] : 'failed',
			'cached'      => ! empty( $run['cached'] ),
			'created_at'  => $text( $run, 'created_at' ),
			'finished_at' => $text( $run, 'finished_at' ),
			'engines'     => $engines,
			'summary'     => array(
				'prompts'       => self::count( $summary['prompts'] ?? 0 ),
				'cited'         => self::count( $summary['cited'] ?? 0 ),
				'mentioned'     => self::count( $summary['mentioned'] ?? 0 ),
				'citation_rate' => self::rate( $summary['citation_rate'] ?? 0 ),
			),
			'results'     => $results,
			'competitors' => array_slice( $competitors, 0, 10 ),
		);
	}

	/**
	 * A rate between 0 and 1.
	 *
	 * @param mixed $value Value.
	 */
	private static function rate( $value ): float {
		return is_numeric( $value ) ? round( max( 0.0, min( 1.0, (float) $value ) ), 4 ) : 0.0;
	}

	/**
	 * A count of 0 or more.
	 *
	 * @param mixed $value Value.
	 */
	private static function count( $value ): int {
		return is_numeric( $value ) ? max( 0, (int) $value ) : 0;
	}

	/**
	 * URLs, http(s) only, at most 10.
	 *
	 * @param mixed $urls URLs.
	 * @return string[]
	 */
	private static function urls( $urls ): array {
		$out = array();
		foreach ( array_slice( (array) $urls, 0, 10 ) as $url ) {
			$url = is_string( $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
			if ( '' !== $url ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	/**
	 * Domains, at most 10.
	 *
	 * @param mixed $domains Domains.
	 * @return string[]
	 */
	private static function domains( $domains ): array {
		return array_values( array_filter( array_map( array( self::class, 'domain' ), array_slice( array_filter( (array) $domains, 'is_string' ), 0, 10 ) ) ) );
	}

	/**
	 * A host name, lower case, letters, digits, dots and hyphens only.
	 *
	 * @param string $domain Domain.
	 */
	private static function domain( string $domain ): string {
		return (string) preg_replace( '/[^a-z0-9.\-]/', '', strtolower( $domain ) );
	}
}
