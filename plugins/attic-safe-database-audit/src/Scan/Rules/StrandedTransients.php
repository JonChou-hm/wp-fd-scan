<?php
namespace Attic\Scan\Rules;

use Attic\Scan\Cursor;
use Attic\Scan\Finding;
use Attic\Support\Log;
use Attic\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Stranded transients — the lowest-risk rule in the set.
 *
 * Phases (tracked in cursor stats):
 *   A. expired _transient_timeout_* pairs  -> high confidence
 *   B. timeout rows with no value row      -> high confidence
 *   C. large value rows with no timeout    -> info
 *
 * When an external object cache is active, transients never touch the
 * options table at all; finding none is then the CORRECT result and the
 * evidence says so explicitly.
 */
final class StrandedTransients implements Rule {

	private const CHUNK = 500;

	private const VALUE_PREFIX    = '_transient_';
	private const TIMEOUT_PREFIX  = '_transient_timeout_';
	private const SITE_VALUE      = '_site_transient_';
	private const SITE_TIMEOUT    = '_site_transient_timeout_';

	/**
	 * Core-managed transients. Their timeouts legitimately lapse and core
	 * regenerates them; flagging them is noise at best and update breakage
	 * at worst.
	 */
	private const PROTECTED_SUFFIXES = [
		'theme_roots',
		'update_core',
		'update_plugins',
		'update_themes',
	];

	public function id(): string {
		return 'stranded_transients';
	}

	public function label(): string {
		return __( 'Stranded transients', 'attic-safe-database-audit' );
	}

	public function target_type(): string {
		return Finding::TYPE_TRANSIENT;
	}

	public static function is_protected( string $key ): bool {
		foreach ( self::PROTECTED_SUFFIXES as $suffix ) {
			if ( $key === $suffix || substr( $key, -strlen( '_' . $suffix ) ) === '_' . $suffix ) {
				return true;
			}
		}
		return (bool) apply_filters( 'attic_protected_transients', false, $key );
	}

	public static function external_cache_active(): bool {
		return (bool) wp_using_ext_object_cache();
	}

	public function batch( Cursor $cursor ): array {
		global $wpdb;

		if ( self::external_cache_active() ) {
			Log::add( 'info', __( 'External object cache detected; transients are not in the database.', 'attic-safe-database-audit' ) );
			return [
				[],
				new Cursor( 0, true, [ 'external_cache' => true, 'logged_phase' => 'done' ] ),
			];
		}

		$phase        = $cursor->stat( 'phase', 'A' );
		$logged_phase = $cursor->stat( 'logged_phase' );

		if ( $phase !== $logged_phase ) {
			switch ( $phase ) {
				case 'A':
					Log::add( 'info', __( 'Scanning transient timeouts (phase A)…', 'attic-safe-database-audit' ) );
					break;
				case 'B':
					Log::add( 'info', __( 'Scanning orphan timeout rows (phase B)…', 'attic-safe-database-audit' ) );
					break;
				case 'C':
					Log::add( 'info', __( 'Scanning large transients without timeouts (phase C)…', 'attic-safe-database-audit' ) );
					break;
			}
		}

		switch ( $cursor->stat( 'phase', 'A' ) ) {
			case 'A':
				return $this->phase_expired( $cursor );
			case 'B':
				return $this->phase_orphan_timeouts( $cursor );
			default:
				return $this->phase_value_only( $cursor );
		}
	}

	private function phase_expired( Cursor $cursor ): array {
		global $wpdb;

		$now = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- keyset scan of own analysis target; no core API reaches these rows.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, option_value
				FROM {$wpdb->options}
				WHERE ( option_name LIKE %s OR option_name LIKE %s )
					AND option_id > %d
					AND option_value + 0 <= %d
				ORDER BY option_id ASC
				LIMIT %d",
				$wpdb->esc_like( self::TIMEOUT_PREFIX ) . '%',
				$wpdb->esc_like( self::SITE_TIMEOUT ) . '%',
				$cursor->last_id,
				$now,
				self::CHUNK + 1
			)
		);

		$has_more = is_array( $rows ) && count( $rows ) > self::CHUNK;
		$rows     = array_slice( (array) $rows, 0, self::CHUNK );

		$findings = [];
		foreach ( $rows as $row ) {
			$is_site   = 0 === strncmp( $row->option_name, self::SITE_TIMEOUT, strlen( self::SITE_TIMEOUT ) );
			$value_pre = $is_site ? self::SITE_VALUE : self::VALUE_PREFIX;
			$value_key = $value_pre . substr(
				$row->option_name,
				strlen( $is_site ? self::SITE_TIMEOUT : self::TIMEOUT_PREFIX )
			);

			if ( self::is_protected( $value_key ) ) {
				continue;
			}

			Log::add( 'warn', sprintf(
				/* translators: 1: transient name, 2: expiration date */
				__( 'Flagged: %1$s (expired %2$s)', 'attic-safe-database-audit' ),
				$value_key,
				gmdate( 'Y-m-d H:i:s', (int) $row->option_value )
			) );

			$findings[] = new Finding(
				[
					'rule'        => $this->id(),
					'target_type' => Finding::TYPE_TRANSIENT,
					'target_key'  => $value_key,
					'confidence'  => Finding::CONF_HIGH,
					'evidence'    => [
						'reason'       => 'timeout_passed',
						'timeout_row'  => $row->option_name,
						'expired_at'   => gmdate( 'Y-m-d H:i:s', (int) $row->option_value ),
						'scope'        => $is_site ? 'site' : 'blog',
						'pair_removal' => __( 'Both the value row and the timeout row are removed together.', 'attic-safe-database-audit' ),
					],
				]
			);
		}

		$last = $rows ? (int) end( $rows )->option_id : $cursor->last_id;

		$new_cursor = new Cursor(
			// The keyset position belongs to THIS phase only. Carrying it into
			// phase B would make phase B skip every row below this watermark.
			$has_more ? $last : 0,
			false, // Never done here — Phase B must still run.
			array_merge( $cursor->stats(), [
				'phase'        => $has_more ? 'A' : 'B',
				'logged_phase' => 'A',
				'expired_found' => $cursor->stat( 'expired_found', 0 ) + count( $findings ),
			] )
		);

		return [ $findings, $new_cursor ];
	}

	private function phase_orphan_timeouts( Cursor $cursor ): array {
		global $wpdb;

		// Both scopes: a site transient's timeout can be stranded exactly the
		// same way, and phase A already reports on both.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see phase A.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.option_id, t.option_name
				FROM {$wpdb->options} t
				LEFT JOIN {$wpdb->options} v
					ON v.option_name = CASE
						WHEN t.option_name LIKE %s
							THEN CONCAT( '_site_transient_', SUBSTRING( t.option_name, %d ) )
						ELSE CONCAT( '_transient_', SUBSTRING( t.option_name, %d ) )
					END
				WHERE ( t.option_name LIKE %s OR t.option_name LIKE %s )
					AND v.option_id IS NULL
					AND t.option_id > %d
				ORDER BY t.option_id ASC
				LIMIT %d",
				$wpdb->esc_like( self::SITE_TIMEOUT ) . '%',
				strlen( self::SITE_TIMEOUT ) + 1,
				strlen( self::TIMEOUT_PREFIX ) + 1,
				$wpdb->esc_like( self::TIMEOUT_PREFIX ) . '%',
				$wpdb->esc_like( self::SITE_TIMEOUT ) . '%',
				$cursor->last_id,
				self::CHUNK + 1
			)
		);

		$has_more = is_array( $rows ) && count( $rows ) > self::CHUNK;
		$rows     = array_slice( (array) $rows, 0, self::CHUNK );

		$findings = [];
		foreach ( $rows as $row ) {
			$is_site        = 0 === strncmp( $row->option_name, self::SITE_TIMEOUT, strlen( self::SITE_TIMEOUT ) );
			$transient_name = ( $is_site ? self::SITE_VALUE : self::VALUE_PREFIX ) . substr(
				$row->option_name,
				strlen( $is_site ? self::SITE_TIMEOUT : self::TIMEOUT_PREFIX )
			);

			if ( self::is_protected( $transient_name ) ) {
				continue;
			}

			Log::add( 'warn', sprintf(
				/* translators: %s: transient name */
				__( 'Flagged: %s (timeout without value)', 'attic-safe-database-audit' ),
				$transient_name
			) );

			$findings[] = new Finding(
				[
					'rule'        => $this->id(),
					'target_type' => Finding::TYPE_TRANSIENT,
					'target_key'  => $transient_name,
					'confidence'  => Finding::CONF_HIGH,
					'evidence'    => [
						'reason'      => 'timeout_row_without_value',
						'timeout_row' => $row->option_name,
						'scope'       => $is_site ? 'site' : 'blog',
					],
				]
			);
		}

		$last = $rows ? (int) end( $rows )->option_id : $cursor->last_id;

		$new_cursor = new Cursor(
			// Reset for phase C — see phase A.
			$has_more ? $last : 0,
			false, // Never done here — Phase C must still run.
			array_merge( $cursor->stats(), [
				'phase'        => $has_more ? 'B' : 'C',
				'logged_phase' => 'B',
				'orphan_timeouts_found' => $cursor->stat( 'orphan_timeouts_found', 0 ) + count( $findings ),
			] )
		);

		return [ $findings, $new_cursor ];
	}

	private function phase_value_only( Cursor $cursor ): array {
		global $wpdb;

		$floor = Settings::load()->autoload_size_floor();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see phase A.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, LENGTH(option_value) AS sz
				FROM {$wpdb->options}
				WHERE ( option_name LIKE %s OR option_name LIKE %s )
					AND option_name NOT LIKE %s
					AND option_name NOT LIKE %s
					AND option_id > %d
					AND LENGTH(option_value) >= %d
				ORDER BY option_id ASC
				LIMIT %d",
				$wpdb->esc_like( self::VALUE_PREFIX ) . '%',
				$wpdb->esc_like( self::SITE_VALUE ) . '%',
				$wpdb->esc_like( self::TIMEOUT_PREFIX ) . '%',
				$wpdb->esc_like( self::SITE_TIMEOUT ) . '%',
				$cursor->last_id,
				$floor,
				self::CHUNK + 1
			)
		);

		$has_more = is_array( $rows ) && count( $rows ) > self::CHUNK;
		$rows     = array_slice( (array) $rows, 0, self::CHUNK );

		$findings = [];
		foreach ( $rows as $row ) {
			if ( self::is_protected( $row->option_name ) ) {
				continue;
			}
			Log::add( 'ok', sprintf(
				/* translators: 1: transient name, 2: human-readable size */
				__( 'Large transient: %1$s (%2$s) — informational only', 'attic-safe-database-audit' ),
				$row->option_name,
				size_format( (int) $row->sz )
			) );
			$findings[] = new Finding(
				[
					'rule'        => $this->id(),
					'target_type' => Finding::TYPE_TRANSIENT,
					'target_key'  => $row->option_name,
					'size_bytes'  => (int) $row->sz,
					'confidence'  => Finding::CONF_INFO,
					'evidence'    => [
						'reason' => 'large_transient_without_timeout',
						'note'   => __( 'Legitimate but large; informational only.', 'attic-safe-database-audit' ),
					],
				]
			);
		}

		$last = $rows ? (int) end( $rows )->option_id : $cursor->last_id;

		$new_cursor = new Cursor(
			$last,
			! $has_more,
			array_merge( $cursor->stats(), [
				'phase'        => $has_more ? 'C' : 'done',
				'logged_phase' => 'C',
				'large_value_found' => $cursor->stat( 'large_value_found', 0 ) + count( $findings ),
			] )
		);

		return [ $findings, $new_cursor ];
	}
}
