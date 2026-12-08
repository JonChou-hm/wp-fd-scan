<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\SiteHealth;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\TableMaintenance;
use Tablewright\DatabaseManager\Actions\TransientCleaner;
use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\ScanRun;

/**
 * Three direct Site Health tests. They only read what is already stored, plus one cached count and one
 * cached table list. They never start a scan and never run CHECK TABLE. WordPress core already warns about
 * autoloaded options, so that one is left to core.
 */
final class Tests {
	public const CACHE = 'tablewright_dm_health';

	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'add' ) );
	}

	/** @param array<string,mixed> $tests @return array<string,mixed> */
	public static function add( array $tests ): array {
		$tests['direct']['tablewright_leftovers']  = array(
			'label' => __( 'Leftovers from removed plugins', 'tablewright-database-manager' ),
			'test'  => array( self::class, 'leftovers' ),
		);
		$tests['direct']['tablewright_transients'] = array(
			'label' => __( 'Expired transients', 'tablewright-database-manager' ),
			'test'  => array( self::class, 'transients' ),
		);
		$tests['direct']['tablewright_tables']     = array(
			'label' => __( 'Database table health', 'tablewright-database-manager' ),
			'test'  => array( self::class, 'tables' ),
		);
		return $tests;
	}

	/** @return array<string,mixed> */
	private static function result( string $id, string $status, string $label, string $description ): array {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Performance', 'tablewright-database-manager' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( AdminPage::url() ) . '">' . esc_html__( 'Open Tablewright', 'tablewright-database-manager' ) . '</a></p>',
			'test'        => $id,
		);
	}

	/** @return array<string,mixed> */
	public static function leftovers(): array {
		$r  = Rules::leftovers( ScanRun::report(), time() );
		$id = 'tablewright_leftovers';
		switch ( $r['state'] ) {
			case 'none':
				return self::result( $id, 'recommended', __( 'Your database has not been scanned yet', 'tablewright-database-manager' ), __( 'A scan shows what is making your database big and which plugin owns it. It only reads.', 'tablewright-database-manager' ) );
			case 'stale':
				return self::result( $id, 'recommended', __( 'The last database scan is over 30 days old', 'tablewright-database-manager' ), __( 'Scan again to see what has changed. A scan only reads.', 'tablewright-database-manager' ) );
			case 'leftovers':
				return self::result(
					$id,
					'recommended',
					__( 'Your database has leftovers from removed plugins', 'tablewright-database-manager' ),
					sprintf( /* translators: 1: number of groups 2: size */ _n( 'The last scan found %1$s group of options and tables, %2$s in total, that nothing installed uses. Review them before you remove anything.', 'The last scan found %1$s groups of options and tables, %2$s in total, that nothing installed uses. Review them before you remove anything.', $r['groups'], 'tablewright-database-manager' ), number_format_i18n( $r['groups'] ), (string) size_format( $r['bytes'], 1 ) )
				);
			default:
				return self::result( $id, 'good', __( 'No big leftovers from removed plugins were found', 'tablewright-database-manager' ), __( 'The last scan found nothing large that no installed plugin or theme uses.', 'tablewright-database-manager' ) );
		}
	}

	/** One count and one table list, cached for an hour. */
	public static function snapshot(): array {
		$s = get_transient( self::CACHE );
		if ( is_array( $s ) ) {
			return $s;
		}
		$myisam = array();
		foreach ( TableMaintenance::tables() as $t ) {
			if ( 'myisam' === strtolower( $t['engine'] ) ) {
				$myisam[] = $t['name'];
			}
		}
		$flagged = array_keys( array_filter( TableMaintenance::lastCheck()['results'], static fn( string $v ): bool => 'OK' !== $v ) );
		$s       = array(
			'expired' => (bool) wp_using_ext_object_cache() ? 0 : TransientCleaner::preview(),
			'myisam'  => $myisam,
			'flagged' => $flagged,
		);
		set_transient( self::CACHE, $s, HOUR_IN_SECONDS );
		return $s;
	}

	/** @return array<string,mixed> */
	public static function transients(): array {
		$r  = Rules::transients( (int) self::snapshot()['expired'], (bool) wp_using_ext_object_cache() );
		$id = 'tablewright_transients';
		if ( 'many' === $r['state'] ) {
			return self::result( $id, 'recommended', __( 'Your database holds many expired transients', 'tablewright-database-manager' ), sprintf( /* translators: %s: number */ __( 'There are %s expired transients. They are safe to delete, and WordPress normally clears them on its own. You can do it from Tablewright, or switch on the automatic cleanup there.', 'tablewright-database-manager' ), number_format_i18n( $r['count'] ) ) );
		}
		if ( 'external' === $r['state'] ) {
			return self::result( $id, 'good', __( 'Transients are not stored in the database', 'tablewright-database-manager' ), __( 'An external object cache is in use, so expired transients do not pile up in the options table.', 'tablewright-database-manager' ) );
		}
		return self::result( $id, 'good', __( 'Expired transients are under control', 'tablewright-database-manager' ), __( 'There are not many expired transients waiting in the database.', 'tablewright-database-manager' ) );
	}

	/** @return array<string,mixed> */
	public static function tables(): array {
		$s  = self::snapshot();
		$r  = Rules::tables( (array) $s['myisam'], (array) $s['flagged'] );
		$id = 'tablewright_tables';
		if ( 'good' === $r['state'] ) {
			return self::result( $id, 'good', __( 'Database tables look healthy', 'tablewright-database-manager' ), __( 'No table uses the old MyISAM engine, and the last table check found no problems.', 'tablewright-database-manager' ) );
		}
		$parts = array();
		if ( $r['myisam'] ) {
			$parts[] = sprintf( /* translators: 1: number of tables 2: table names */ _n( '%1$s table still uses the old MyISAM engine (%2$s).', '%1$s tables still use the old MyISAM engine (%2$s).', count( $r['myisam'] ), 'tablewright-database-manager' ), number_format_i18n( count( $r['myisam'] ) ), implode( ', ', array_slice( $r['myisam'], 0, 5 ) ) );
		}
		if ( $r['flagged'] ) {
			$parts[] = sprintf( /* translators: %s: table names */ __( 'The last check flagged: %s.', 'tablewright-database-manager' ), implode( ', ', array_slice( $r['flagged'], 0, 5 ) ) );
		}
		return self::result( $id, 'recommended', __( 'Some database tables need attention', 'tablewright-database-manager' ), implode( ' ', $parts ) . ' ' . __( 'Tablewright can check tables and convert MyISAM ones. Take a backup first.', 'tablewright-database-manager' ) );
	}
}
