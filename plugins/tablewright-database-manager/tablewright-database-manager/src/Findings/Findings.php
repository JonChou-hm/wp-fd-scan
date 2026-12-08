<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Findings;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionSchedulerCleanup;
use Tablewright\DatabaseManager\Actions\OrphanMeta;
use Tablewright\DatabaseManager\Actions\RevisionTrimmer;
use Tablewright\DatabaseManager\Actions\TransientCleaner;
use Tablewright\DatabaseManager\Admin\Shell;
use Tablewright\DatabaseManager\Modules\Registry;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Settings;
use Tablewright\DatabaseManager\SiteHealth\Tests;

/**
 * What the last scan found, sorted by how much it needs attention, each marked safe, unsafe or manual.
 * Built from the same previews the Clean up pages use, and kept for five minutes.
 */
final class Findings {
	public const CACHE = 'tablewright_dm_findings';

	/** Most urgent first. */
	public const LEVELS = array( 'error', 'warning', 'recommended', 'optional' );

	/** safe: goes to a trash or only flips a flag. unsafe: deletes for good. manual: Tablewright only reports it. */
	public const SAFETY = array( 'safe', 'unsafe', 'manual' );

	private const AUTOLOAD_WARN  = 800 * KB_IN_BYTES;
	private const AUTOLOAD_ERROR = 2 * MB_IN_BYTES;

	/** @return array<string,string> */
	public static function levelLabels(): array {
		return array(
			'error'       => __( 'Error', 'tablewright-database-manager' ),
			'warning'     => __( 'Warning', 'tablewright-database-manager' ),
			'recommended' => __( 'Recommended', 'tablewright-database-manager' ),
			'optional'    => __( 'Optional', 'tablewright-database-manager' ),
		);
	}

	/** @return array<string,string> */
	public static function safetyLabels(): array {
		return array(
			'safe'   => __( 'Safe: you can restore it', 'tablewright-database-manager' ),
			'unsafe' => __( 'Unsafe: deleted for good', 'tablewright-database-manager' ),
			'manual' => __( 'Manual: report only', 'tablewright-database-manager' ),
		);
	}

	/** The total from the last count, for the menu badge. Reading it never runs a preview. */
	public const COUNT = 'tablewright_dm_findings_count';

	public static function forget(): void {
		delete_transient( self::CACHE );
	}

	/** Drops the cached list and counts again now. */
	public static function refresh(): void {
		self::forget();
		self::all();
	}

	public static function total(): int {
		return (int) get_option( self::COUNT, 0 );
	}

	/**
	 * Every finding, most urgent first. Empty before the first scan.
	 *
	 * @return list<array{id:string,level:string,safety:string,title:string,detail:string,page:string,anchor:string}>
	 */
	public static function all(): array {
		$report = ScanRun::report();
		if ( ! $report ) {
			update_option( self::COUNT, 0, false );
			return array();
		}
		// A new scan, or a module turning on or off (WooCommerce deactivated, say), makes the cached list stale.
		$key    = $report['tested_at'] . '|' . implode( ',', array_map( static fn( $m ): string => $m->id(), Registry::all() ) );
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && ( $cached['key'] ?? '' ) === $key ) {
			if ( count( $cached['list'] ) !== self::total() ) {
				update_option( self::COUNT, count( $cached['list'] ), false );
			}
			return $cached['list'];
		}
		$list = self::core( $report );
		try {
			$extra = apply_filters( 'tablewright_dm_findings', array() );
		} catch ( \Throwable $e ) {
			$extra = array(); // A module or add-on that throws loses its findings, not the page.
		}
		foreach ( is_array( $extra ) ? $extra : array() as $f ) {
			$ok = self::clean( $f );
			if ( null !== $ok ) {
				$list[] = $ok;
			}
		}
		$list = self::sort( $list );
		update_option( self::COUNT, count( $list ), false );
		set_transient(
			self::CACHE,
			array(
				'key'  => $key,
				'list' => $list,
			),
			5 * MINUTE_IN_SECONDS
		);
		return $list;
	}

	/**
	 * Keeps a finding only when every field is usable. Public so the check can test it.
	 *
	 * @param mixed $f
	 * @return array{id:string,level:string,safety:string,title:string,detail:string,page:string,anchor:string}|null
	 */
	public static function clean( $f ): ?array {
		if ( ! is_array( $f ) ) {
			return null;
		}
		$id     = isset( $f['id'] ) && is_string( $f['id'] ) ? sanitize_key( $f['id'] ) : '';
		$level  = $f['level'] ?? '';
		$safety = $f['safety'] ?? '';
		$title  = isset( $f['title'] ) && is_string( $f['title'] ) ? trim( $f['title'] ) : '';
		$page   = $f['page'] ?? '';
		if ( '' === $id || '' === $title || ! in_array( $level, self::LEVELS, true ) || ! in_array( $safety, self::SAFETY, true ) || ! is_string( $page ) || ! isset( Shell::PAGES[ $page ] ) ) {
			return null;
		}
		return array(
			'id'     => $id,
			'level'  => $level,
			'safety' => $safety,
			'title'  => $title,
			'detail' => isset( $f['detail'] ) && is_string( $f['detail'] ) ? $f['detail'] : '',
			'page'   => $page,
			'anchor' => isset( $f['anchor'] ) && is_string( $f['anchor'] ) ? sanitize_html_class( $f['anchor'] ) : '',
		);
	}

	/**
	 * @param list<array<string,string>> $items
	 * @return array<string,int> level => count, plus 'all'.
	 */
	public static function counts( array $items ): array {
		$out = array_fill_keys( self::LEVELS, 0 );
		foreach ( $items as $f ) {
			++$out[ $f['level'] ];
		}
		return array( 'all' => count( $items ) ) + $out;
	}

	/**
	 * @param list<array<string,string>> $items
	 * @return list<array<string,string>>
	 */
	private static function sort( array $items ): array {
		$rank = array_flip( self::LEVELS );
		usort( $items, static fn( array $a, array $b ): int => $rank[ $a['level'] ] <=> $rank[ $b['level'] ] );
		return array_values( $items );
	}

	/**
	 * What core can tell from the report and its own previews.
	 *
	 * @param array<string,mixed> $report
	 * @return list<array<string,string>>
	 */
	private static function core( array $report ): array {
		$out = array();
		$add = static function ( string $id, string $level, string $safety, string $title, string $detail, string $page, string $anchor = '' ) use ( &$out ): void {
			$out[] = array(
				'id'     => $id,
				'level'  => $level,
				'safety' => $safety,
				'title'  => $title,
				'detail' => $detail,
				'page'   => $page,
				'anchor' => $anchor,
			);
		};

		if ( 'complete' !== $report['coverage'] ) {
			$add( 'scan-incomplete', 'error', 'manual', __( 'The scan could not read everything', 'tablewright-database-manager' ), __( 'Owners are shown with low confidence and moving things to the trash is off until a scan finishes cleanly. Scan again.', 'tablewright-database-manager' ), 'overview' );
		}

		$tables = Tests::snapshot();
		if ( $tables['flagged'] ) {
			/* translators: %s: table names */
			$add( 'tables-flagged', 'error', 'manual', sprintf( _n( '%s table failed its last check', '%s tables failed their last check', count( $tables['flagged'] ), 'tablewright-database-manager' ), number_format_i18n( count( $tables['flagged'] ) ) ), sprintf( __( 'Take a backup, then repair it from the Tables page: %s.', 'tablewright-database-manager' ), implode( ', ', array_slice( $tables['flagged'], 0, 3 ) ) ), 'tables' );
		}

		$auto = (int) $report['autoload_bytes'];
		if ( $auto > self::AUTOLOAD_WARN ) {
			/* translators: %s: size */
			$add( 'autoload', $auto > self::AUTOLOAD_ERROR ? 'error' : 'warning', 'manual', sprintf( __( 'Autoloaded options: %s', 'tablewright-database-manager' ), size_format( $auto, 1 ) ), __( 'They load on every page. WordPress starts warning at about 800 KB. The biggest groups are on the Reports page, where you can turn autoload off for leftovers.', 'tablewright-database-manager' ), 'reports' );
		}

		if ( $tables['myisam'] ) {
			/* translators: %s: number of tables */
			$add( 'myisam', 'warning', 'unsafe', sprintf( _n( '%s table uses the old MyISAM engine', '%s tables use the old MyISAM engine', count( $tables['myisam'] ), 'tablewright-database-manager' ), number_format_i18n( count( $tables['myisam'] ) ) ), __( 'MyISAM can lose data in a crash and locks the whole table on every write. Converting changes the table in place, so take a backup first.', 'tablewright-database-manager' ), 'tables' );
		}

		$found = array(
			'leftover' => array( 0, 0 ),
			'review'   => array( 0, 0 ),
		);
		foreach ( array_merge( $report['options'] ?? array(), $report['tables'] ?? array() ) as $g ) {
			if ( isset( $found[ $g['statement'] ?? '' ] ) ) {
				++$found[ $g['statement'] ][0];
				$found[ $g['statement'] ][1] += (int) $g['bytes'];
			}
		}
		if ( $found['leftover'][0] > 0 ) {
			/* translators: 1: number of groups 2: size */
			$add( 'leftovers', 'recommended', 'safe', sprintf( _n( '%1$s group probably left behind, %2$s', '%1$s groups probably left behind, %2$s', $found['leftover'][0], 'tablewright-database-manager' ), number_format_i18n( $found['leftover'][0] ), size_format( $found['leftover'][1], 1 ) ), __( 'Options and tables that nothing installed uses. They go to the trash, so you can restore them.', 'tablewright-database-manager' ), 'reports' );
		}

		$transients = (bool) wp_using_ext_object_cache() ? 0 : TransientCleaner::preview();
		if ( $transients > 0 ) {
			/* translators: %s: count */
			$add( 'transients', 'recommended', 'unsafe', sprintf( __( 'Expired transients: %s', 'tablewright-database-manager' ), number_format_i18n( $transients ) ), __( 'Cached values past their expiry. Deleting them is safe in practice, but they do not go to the trash.', 'tablewright-database-manager' ), 'cleanup', 'tablewright-safe-actions' );
		}

		foreach ( array(
			'post'    => __( 'post', 'tablewright-database-manager' ),
			'comment' => __( 'comment', 'tablewright-database-manager' ),
			'term'    => __( 'term', 'tablewright-database-manager' ),
			'user'    => __( 'user', 'tablewright-database-manager' ),
		) as $type => $name ) {
			$p = OrphanMeta::preview( $type );
			if ( null !== $p && $p['deletable'] > 0 ) {
				/* translators: 1: kind of meta 2: count */
				$add( 'orphan-' . $type, 'recommended', 'safe', sprintf( __( 'Orphaned %1$s meta: %2$s rows', 'tablewright-database-manager' ), $name, $p['capped'] ? number_format_i18n( OrphanMeta::BATCH ) . '+' : number_format_i18n( $p['deletable'] ) ), __( 'Their owner is gone. They go to the trash, so you can restore them.', 'tablewright-database-manager' ), 'cleanup', 'tablewright-safe-actions' );
			}
		}

		$revisions = RevisionTrimmer::preview( Settings::revisionsKeep() );
		if ( $revisions > 0 ) {
			/* translators: 1: count 2: number kept per post */
			$add( 'revisions', 'optional', 'unsafe', sprintf( __( 'Old revisions: %1$s beyond the newest %2$d per post', 'tablewright-database-manager' ), number_format_i18n( $revisions ), Settings::revisionsKeep() ), __( 'Older versions of your posts. Trimming them can not be undone.', 'tablewright-database-manager' ), 'cleanup', 'tablewright-safe-actions' );
		}

		if ( ActionSchedulerCleanup::available() ) {
			$n = ActionSchedulerCleanup::preview( ActionSchedulerCleanup::cutoff( ActionSchedulerCleanup::DEFAULT_DAYS ) );
			if ( $n > 0 ) {
				/* translators: %s: count */
				$add( 'action-scheduler', 'optional', 'unsafe', sprintf( __( 'Finished Action Scheduler history: %s rows', 'tablewright-database-manager' ), number_format_i18n( $n ) ), __( 'A log of background jobs that already ran. Deleting it can not be undone.', 'tablewright-database-manager' ), 'cleanup', 'tablewright-safe-actions' );
			}
		}

		if ( $found['review'][0] > 0 ) {
			/* translators: 1: number of groups 2: size */
			$add( 'review', 'optional', 'manual', sprintf( _n( '%1$s group to review, %2$s', '%1$s groups to review, %2$s', $found['review'][0], 'tablewright-database-manager' ), number_format_i18n( $found['review'][0] ), size_format( $found['review'][1], 1 ) ), __( 'The owner is unclear. Look at the evidence before you change anything.', 'tablewright-database-manager' ), 'reports' );
		}
		return $out;
	}
}
