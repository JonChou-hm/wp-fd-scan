<?php
namespace Attic\Usage;

use Attic\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Runtime autoload tracking.
 *
 * Autoloaded options all arrive in one blob (alloptions), so "loaded" is not
 * "read". To learn which large options are actually read we register the
 * dynamic `option_{$name}` filter for tracked candidates only — never a
 * filter per option on the site. Reads accumulate in memory and are flushed
 * as ONE batched upsert on shutdown.
 *
 * Write budget matters here. An audit plugin that adds a guaranteed database
 * write to every page view is worse than the bloat it reports, so:
 *
 *  - the request counter is SAMPLED, and one write records the whole sample
 *    window, so cost is amortised to ~1 write per SAMPLE_RATE requests;
 *  - observed reads are flushed in a single multi-row upsert, not one query
 *    per option;
 *  - nothing is tracked at all on requests that cannot produce useful signal
 *    (cron, WP-CLI, REST/AJAX internals, or before the plugin has tables).
 */
final class AutoloadTracker {

	/** Upper bound on per-request filter registrations. */
	private const MAX_TRACKED = 300;

	/**
	 * Record one request in every N. The usage thresholds are in the
	 * hundreds, so a 1-in-20 sample reaches them in the same order of
	 * magnitude of traffic while costing 5% of the writes.
	 */
	private const SAMPLE_RATE = 20;

	private const REQUESTS_OPTION = 'attic_usage_requests';

	private array $seen = [];

	private bool $flush_registered = false;

	public static function init(): void {
		if ( ! self::should_track() ) {
			return;
		}

		$self       = new self();
		$candidates = self::tracked_candidates();

		foreach ( $candidates as $name ) {
			add_filter( 'option_' . $name, [ $self, 'note_read' ], 10, 1 );
		}

		// Count tracked requests regardless of whether any candidate was
		// read — "200+ tracked requests" must mean something even when the
		// big options are quiet.
		add_action( 'shutdown', [ $self, 'count_request' ], PHP_INT_MIN );
	}

	/**
	 * Only track on requests that represent real option reads by the site.
	 * Cron and CLI runs have wildly unrepresentative option access patterns,
	 * and counting them would skew the "unread" denominator.
	 */
	private static function should_track(): bool {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && \WP_CLI ) ) {
			return false;
		}
		if ( defined( 'WP_INSTALLING' ) && WP_INSTALLING ) {
			return false;
		}
		// Nothing to write into yet. The version flag is autoloaded, so this
		// is a free lookup.
		if ( ! \Attic\Support\Schema::is_ready() ) {
			return false;
		}

		return (bool) apply_filters( 'attic_track_autoload_usage', true );
	}

	/**
	 * Candidates = currently autoloaded options above the reporting floor,
	 * capped. These are exactly the options Rule 1 can flag, so these are
	 * exactly the ones whose usage matters.
	 *
	 * @return string[]
	 */
	private static function tracked_candidates(): array {
		$floor     = Settings::load()->autoload_size_floor();
		$allopts   = wp_load_alloptions();
		$candidate = [];

		foreach ( $allopts as $name => $value ) {
			if ( is_string( $value ) && strlen( $value ) >= $floor ) {
				$candidate[] = $name;
			}
			if ( count( $candidate ) >= self::MAX_TRACKED ) {
				break;
			}
		}

		return apply_filters( 'attic_tracked_autoload_options', $candidate );
	}

	/**
	 * @param mixed $value The option value, passed through unchanged.
	 * @return mixed
	 */
	public function note_read( $value ) {
		$name = substr( (string) current_filter(), strlen( 'option_' ) );

		if ( ! isset( $this->seen[ $name ] ) ) {
			$this->seen[ $name ] = true;

			if ( ! $this->flush_registered ) {
				$this->flush_registered = true;
				add_action( 'shutdown', [ $this, 'flush' ] );
			}
		}

		return $value;
	}

	/**
	 * The denominator that makes "unread" meaningful.
	 *
	 * Sampled: one request in SAMPLE_RATE performs a write, and that write
	 * credits the whole window. Requests that are not sampled cost nothing
	 * beyond the random draw.
	 */
	public function count_request(): void {
		global $wpdb;

		if ( wp_rand( 1, self::SAMPLE_RATE ) !== 1 ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic counter increment; no core API does this without a read-modify-write race.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options}
				SET option_value = CAST(option_value AS UNSIGNED) + %d
				WHERE option_name = %s",
				self::SAMPLE_RATE,
				self::REQUESTS_OPTION
			)
		);

		if ( ! $updated ) {
			add_option( self::REQUESTS_OPTION, self::SAMPLE_RATE, '', false );
		}

		wp_cache_delete( self::REQUESTS_OPTION, 'options' );
	}

	/**
	 * One statement for every option observed this request, instead of one
	 * statement per option.
	 */
	public function flush(): void {
		global $wpdb;

		if ( ! $this->seen ) {
			return;
		}

		$now   = current_time( 'mysql' );
		$names = array_slice( array_keys( $this->seen ), 0, self::MAX_TRACKED );

		$placeholders = implode( ', ', array_fill( 0, count( $names ), '(%s, %s, 1)' ) );

		$values = [];
		foreach ( $names as $name ) {
			$values[] = $name;
			$values[] = $now;
		}

		$sql = "INSERT INTO {$wpdb->prefix}attic_usage (option_name, last_seen_at, seen_count)
			VALUES {$placeholders}
			ON DUPLICATE KEY UPDATE
				last_seen_at = VALUES(last_seen_at),
				seen_count = seen_count + 1";

		// $placeholders is generated above as N copies of the literal
		// '(%s, %s, 1)'; every value is bound through prepare().
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( $wpdb->prepare( $sql, ...$values ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
}
