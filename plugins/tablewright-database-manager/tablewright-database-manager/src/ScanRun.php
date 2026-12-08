<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\Actions\RevisionTrimmer;
use Tablewright\DatabaseManager\Actions\TransientCleaner;
use Tablewright\DatabaseManager\Growth\Snapshots;
use Tablewright\DatabaseManager\MetaKeys\Collector;
use Tablewright\DatabaseManager\Modules\Declared;

/**
 * A scan that works in short steps and keeps its place between them.
 *
 * Phases: options -> tables -> meta (meta keys) -> index (read installed code) -> done.
 * Nothing here changes site data. It writes only its own non-autoloaded options.
 */
final class ScanRun {
	public const STATE  = 'tablewright_dm_scan';
	public const REPORT = 'tablewright_dm_report';

	private const PAGE_ROWS   = 2000;
	private const MAX_NAMES   = 150000;
	private const TOP_OPTIONS = 200;
	private const TOP_TABLES  = 100;
	private const REPORT_ROWS = 300;
	private const TOP_META    = 60;
	private const META_ROWS   = 30;
	// Names WordPress builds from pieces, so no literal string in core matches them.
	// WordPress builds these names itself. {taxonomy}_children is the term hierarchy cache from _get_term_hierarchy().
	private const CORE_PATTERNS = '/^(widget_|theme_mods_|auto_update_|sidebars_widgets$|.+_user_roles$|[a-z0-9_]+_children$)/';

	/** @return array<string,mixed> */
	public static function start(): array {
		$state = Collector::defaults() + array(
			'phase'         => 'options',
			'started'       => time(),
			'option_cursor' => 0,
			'options'       => array(),
			'auto'          => array(),
			'tables'        => array(),
			'partial'       => false,
			'needles'       => array(),
			'sources'       => array(),
			'src_cursor'    => 0,
			'refs'          => array(),
		);
		update_option( self::STATE, $state, false );
		return $state;
	}

	/** @return array<string,mixed>|null */
	public static function state(): ?array {
		$s = get_option( self::STATE, null );
		return is_array( $s ) ? $s : null;
	}

	/** @return array<string,mixed>|null */
	public static function report(): ?array {
		$r = get_option( self::REPORT, null );
		return is_array( $r ) ? $r : null;
	}

	/**
	 * Runs until the time budget is used or the scan is done, or, with $onePhase, until the phase changes (so a progress screen sees every step).
	 *
	 * @return array<string,mixed>
	 */
	public static function step( float $seconds = 20.0, bool $onePhase = false ): array {
		$deadline = microtime( true ) + $seconds;
		$state    = self::state() ?? self::start();
		$state   += Collector::defaults(); // A scan that was running before an update has no meta fields yet.
		while ( 'done' !== $state['phase'] && microtime( true ) < $deadline ) {
			$before = $state['phase'] . '|' . $state['option_cursor'] . '|' . $state['src_cursor'] . '|' . $state['meta_i'] . '|' . $state['meta_cursor'];
			$state  = match ( $state['phase'] ) {
				'options' => self::collectOptions( $state, $deadline ),
				'tables'  => self::collectTables( $state ),
				'meta'    => self::collectMeta( $state, $deadline ),
				default   => self::indexCode( $state, $deadline ),
			};
			if ( $before === $state['phase'] . '|' . $state['option_cursor'] . '|' . $state['src_cursor'] . '|' . $state['meta_i'] . '|' . $state['meta_cursor'] ) {
				break; // No progress this round; stop and let the owner continue.
			}
			if ( $onePhase && ! str_starts_with( $before, $state['phase'] . '|' ) ) {
				break;
			}
		}
		if ( 'done' === $state['phase'] && ! isset( $state['reported'] ) ) {
			$report = self::buildReport( $state );
			update_option( self::REPORT, $report, false );
			Snapshots::recordScan( $report );
			$state['reported'] = true;
			$state['options']  = array();
			$state['auto']     = array();
			$state['tables']   = array();
			foreach ( array( 'meta_rows', 'meta_bytes', 'meta_total_rows', 'meta_total_bytes', 'meta_partial' ) as $k ) {
				$state[ $k ] = array();
			}
		}
		update_option( self::STATE, $state, false );
		return $state;
	}

	/** The scan steps in order, for the progress list. @return array<string,string> phase => label */
	public static function steps(): array {
		return array(
			'options' => __( 'Read the options', 'tablewright-database-manager' ),
			'tables'  => __( 'Measure the tables', 'tablewright-database-manager' ),
			'meta'    => __( 'Count the meta keys', 'tablewright-database-manager' ),
			'index'   => __( 'Find which plugin or theme uses what', 'tablewright-database-manager' ),
			'done'    => __( 'Save the results', 'tablewright-database-manager' ),
		);
	}

	/**
	 * How far a scan is: a whole-scan percent, the phase, and a short detail. Reading the code is the slow part, so it weighs most.
	 *
	 * @param array<string,mixed> $state
	 * @return array{percent:int,phase:string,detail:string}
	 */
	public static function progress( array $state ): array {
		global $wpdb;
		$phase  = (string) ( $state['phase'] ?? 'options' );
		$in     = 0.0;
		$detail = '';
		if ( 'options' === $phase ) {
			$max    = max( 1, (int) $wpdb->get_var( "SELECT MAX(option_id) FROM {$wpdb->options}" ) );
			$in     = min( 1.0, (int) $state['option_cursor'] / $max );
			$detail = sprintf( /* translators: %s: number of options */ __( '%s options read', 'tablewright-database-manager' ), number_format_i18n( count( (array) $state['options'] ) ) );
		} elseif ( 'meta' === $phase ) {
			$types  = array_keys( Collector::types() );
			$i      = (int) ( $state['meta_i'] ?? 0 );
			$max    = (int) ( $state['meta_max'] ?? 0 );
			$in     = ( $i + ( $max > 0 ? min( 1.0, (int) $state['meta_cursor'] / $max ) : 0.0 ) ) / max( 1, count( $types ) );
			$detail = isset( $types[ $i ] ) ? sprintf( /* translators: %s: post, comment, term or user */ __( 'Now: %s meta', 'tablewright-database-manager' ), $types[ $i ] ) : '';
		} elseif ( 'index' === $phase ) {
			$total  = max( 1, count( (array) $state['sources'] ) );
			$at     = (int) $state['src_cursor'];
			$in     = min( 1.0, $at / $total );
			$key    = (string) ( $state['sources'][ $at ]['key'] ?? '' );
			$detail = sprintf( /* translators: 1: number done 2: total 3: what is being read */ __( '%1$s of %2$s read. Now: %3$s', 'tablewright-database-manager' ), number_format_i18n( $at ), number_format_i18n( $total ), '' !== $key ? $key : '-' );
		}
		$weights = array(
			'options' => array( 0, 15 ),
			'tables'  => array( 15, 5 ),
			'meta'    => array( 20, 30 ),
			'index'   => array( 50, 49 ),
			'done'    => array( 100, 0 ),
		);
		$w       = $weights[ $phase ] ?? array( 0, 0 );
		return array(
			'percent' => (int) min( 100, floor( $w[0] + $w[1] * $in ) ),
			'phase'   => $phase,
			'detail'  => $detail,
		);
	}

	/** @param array<string,mixed> $state @return array<string,mixed> */
	private static function collectOptions( array $state, float $deadline ): array {
		global $wpdb;
		$values = array_flip( wp_autoload_values_to_autoload() );
		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT option_id, option_name, LENGTH(option_value) AS bytes, autoload FROM {$wpdb->options} WHERE option_id > %d ORDER BY option_id ASC LIMIT " . self::PAGE_ROWS, $state['option_cursor'] )
			);
			foreach ( (array) $rows as $row ) {
				$state['option_cursor'] = (int) $row->option_id;
				if ( count( $state['options'] ) >= self::MAX_NAMES ) {
					$state['partial'] = true;
					continue;
				}
				$state['options'][ $row->option_name ] = (int) $row->bytes;
				if ( isset( $values[ $row->autoload ] ) ) {
					$state['auto'][ $row->option_name ] = 1;
				}
			}
			$fetched = count( (array) $rows );
		} while ( self::PAGE_ROWS === $fetched && microtime( true ) < $deadline );
		if ( $fetched < self::PAGE_ROWS ) {
			$state['phase'] = 'tables';
		}
		return $state;
	}

	/** @param array<string,mixed> $state @return array<string,mixed> */
	private static function collectTables( array $state ): array {
		global $wpdb;
		DbStats::fresh();
		$like = $wpdb->esc_like( $wpdb->base_prefix ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT table_name AS name, (data_length + index_length) AS bytes FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE %s', $like ) );
		if ( ! $rows ) {
			$rows = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $like ) ) as $r ) {
				$rows[] = (object) array(
					'name'  => $r->Name,
					'bytes' => (int) $r->Data_length + (int) $r->Index_length,
				);
			}
		}
		foreach ( $rows as $row ) {
			if ( self::belongsToThisSite( (string) $row->name ) ) {
				$state['tables'][ $row->name ] = (int) $row->bytes;
			}
		}
		$state['phase'] = 'meta';
		return $state;
	}

	/** @param array<string,mixed> $state @return array<string,mixed> */
	private static function collectMeta( array $state, float $deadline ): array {
		$state = Collector::collect( $state, $deadline );
		return Collector::done( $state ) ? self::prepareIndex( $state ) : $state;
	}

	/** Chooses what to look for in the installed code, and which code to read. @param array<string,mixed> $state @return array<string,mixed> */
	private static function prepareIndex( array $state ): array {
		$needles = array();
		foreach ( array_slice( self::optionGroups( $state ), 0, self::TOP_OPTIONS ) as $g ) {
			$needles[] = $g['prefix'];
		}
		foreach ( array_slice( self::tableGroups( $state )['groups'], 0, self::TOP_TABLES ) as $g ) {
			$needles[] = $g['prefix'];
		}
		foreach ( array_keys( Collector::types() ) as $type ) {
			foreach ( array_slice( Collector::groups( $state['meta_rows'][ $type ] ?? array(), $state['meta_bytes'][ $type ] ?? array() ), 0, self::TOP_META ) as $g ) {
				$needles[] = $g['prefix'];
			}
		}
		$needles = array_values( array_unique( array_filter( $needles, static fn( string $n ): bool => strlen( $n ) >= OwnerResolver::MIN_NEEDLE && ! OwnerResolver::isOwn( $n ) ) ) );
		// Plugins often build names at run time ('litespeed.conf.' . $key), so also look for the shorter stems,
		// and for option names that start with the table prefix ($wpdb->prefix . 'give_'), the name without it.
		$stems = array();
		foreach ( $needles as $n ) {
			foreach ( self::stems( $n ) as $stem ) {
				$stems[] = $stem;
			}
			$bare = self::withoutTablePrefix( $n );
			if ( null !== $bare ) {
				$stems[] = $bare;
			}
		}
		$state['needles'] = array_values( array_unique( array_merge( $needles, $stems ) ) );
		$state['sources'] = self::sources();
		$state['phase']   = 'index';
		return $state;
	}

	/** An option or meta name that starts with this site's table prefix, without it: wp_give_ gives give_. Null when it does not apply. */
	public static function withoutTablePrefix( string $name ): ?string {
		global $wpdb;
		$p = (string) $wpdb->prefix;
		return '' !== $p && str_starts_with( $name, $p ) && strlen( $name ) - strlen( $p ) >= OwnerResolver::MIN_NEEDLE ? substr( $name, strlen( $p ) ) : null;
	}

	/**
	 * The first one or two segments of a name, cut at a separator: litespeed.conf.cache- gives litespeed. and litespeed.conf.
	 * Plugins write the start of a name in code and add the rest at run time. Under 6 characters is too vague to mean anything.
	 *
	 * @return list<string>
	 */
	public static function stems( string $name ): array {
		$out = array();
		$len = strlen( $name );
		if ( preg_match_all( '/[._-]/', $name, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $sep ) {
				$stem = substr( $name, 0, (int) $sep[1] + 1 );
				if ( strlen( $stem ) >= 6 && strlen( $stem ) < $len ) {
					$out[] = $stem;
				}
				if ( count( $out ) >= 2 ) {
					break;
				}
			}
		}
		return $out;
	}

	/** @param array<string,mixed> $state @return array<string,mixed> */
	private static function indexCode( array $state, float $deadline ): array {
		$sources = $state['sources'];
		$total   = count( $sources );
		while ( $state['src_cursor'] < $total && microtime( true ) < $deadline ) {
			$src     = $sources[ $state['src_cursor'] ];
			$needles = array();
			foreach ( $state['needles'] as $n ) {
				// Core wins anyway, so don't look for names core already uses.
				if ( 'core' === $src['key'] || ! in_array( 'core', $state['refs'][ $n ] ?? array(), true ) ) {
					$needles[] = $n;
				}
			}
			$r = CodeReferenceIndex::scanSource( $src['dirs'], $needles, $deadline );
			if ( ! $r['finished'] ) {
				return $state; // Out of time inside this source; retry it on the next step.
			}
			foreach ( $r['refs'] as $n ) {
				$state['refs'][ $n ][] = $src['key'];
			}
			$state['partial'] = $state['partial'] || $r['capped'];
			++$state['src_cursor'];
		}
		if ( $state['src_cursor'] >= $total ) {
			$state['phase'] = 'done';
		}
		return $state;
	}

	/**
	 * WordPress core: the includes directory, the admin directory whatever it is called, and the root PHP files.
	 *
	 * @return list<string>
	 */
	public static function coreDirs(): array {
		$root = untrailingslashit( ABSPATH );
		$dirs = array( $root . '/' . WPINC );
		foreach ( (array) glob( $root . '/*', GLOB_ONLYDIR ) as $dir ) {
			// The admin directory is the one holding includes/upgrade.php, so its name isn't assumed.
			if ( is_file( $dir . '/includes/upgrade.php' ) ) {
				$dirs[] = (string) $dir;
			}
		}
		foreach ( (array) glob( $root . '/wp-*.php' ) as $file ) {
			if ( basename( (string) $file ) !== 'wp-config.php' ) {
				$dirs[] = (string) $file;
			}
		}
		return $dirs;
	}

	/** @return list<array{key:string,active:bool,dirs:list<string>}> */
	public static function sources( bool $activeOnly = false ): array {
		// Scans also run from cron, where wp-admin/includes/plugin.php is not loaded; get_plugins() is used straight after this.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$out     = array();
		$out[]   = array(
			'key'    => 'core',
			'active' => true,
			'dirs'   => self::coreDirs(),
		);
		$own     = dirname( plugin_basename( TABLEWRIGHT_DM_FILE ) );
		$plugins = dirname( plugin_dir_path( TABLEWRIGHT_DM_FILE ) );
		foreach ( get_plugins() as $file => $data ) {
			$slug = str_contains( $file, '/' ) ? dirname( $file ) : basename( $file );
			if ( $slug === $own ) {
				continue;
			}
			$out[] = array(
				'key'    => 'plugin:' . $slug,
				'active' => is_plugin_active( $file ) || is_plugin_active_for_network( $file ),
				'dirs'   => array( $plugins . '/' . ( str_contains( $file, '/' ) ? $slug : $file ) ),
			);
		}
		foreach ( get_mu_plugins() as $file => $data ) {
			$out[] = array(
				'key'    => 'mu:' . $file,
				'active' => true,
				'dirs'   => array( WPMU_PLUGIN_DIR . '/' . $file ),
			);
		}
		foreach ( wp_get_themes() as $slug => $theme ) {
			$out[] = array(
				'key'    => 'theme:' . $slug,
				'active' => get_stylesheet() === $slug || get_template() === $slug,
				'dirs'   => array( $theme->get_stylesheet_directory() ),
			);
		}
		return $activeOnly ? array_values( array_filter( $out, static fn( array $s ): bool => $s['active'] && 'core' !== $s['key'] ) ) : $out;
	}

	/**
	 * On a network, a site admin must not see other sites' table names or sizes.
	 * Keeps this site's tables, plus the core tables every site shares.
	 */
	public static function belongsToThisSite( string $table ): bool {
		global $wpdb;
		if ( ! is_multisite() ) {
			return true;
		}
		if ( in_array( strtolower( $table ), array_map( 'strtolower', array_values( $wpdb->tables( 'all' ) ) ), true ) ) {
			return true;
		}
		if ( ! str_starts_with( $table, $wpdb->prefix ) ) {
			return false;
		}
		// The main site's prefix is also the start of every subsite's prefix (wp_ vs wp_2_).
		return ! is_main_site() || 1 !== preg_match( '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '[0-9]+_/', $table );
	}

	/** @param array<string,mixed> $state @return list<array<string,mixed>> */
	private static function optionGroups( array $state ): array {
		return PrefixGrouper::group( $state['options'], 5, $state['auto'] );
	}

	/** @param array<string,mixed> $state @return array{groups:list<array<string,mixed>>,core_bytes:int,core_count:int} */
	private static function tableGroups( array $state ): array {
		global $wpdb;
		$core = array_map( 'strtolower', array_values( $wpdb->tables( 'all' ) ) );
		if ( is_multisite() ) {
			foreach ( $wpdb->ms_global_tables as $t ) {
				$core[] = strtolower( $wpdb->base_prefix . $t );
			}
		}
		$rest      = array();
		$coreBytes = 0;
		$coreCount = 0;
		foreach ( $state['tables'] as $name => $bytes ) {
			if ( in_array( strtolower( $name ), $core, true ) ) {
				$coreBytes += $bytes;
				++$coreCount;
			} else {
				$rest[ str_starts_with( $name, $wpdb->base_prefix ) ? substr( $name, strlen( $wpdb->base_prefix ) ) : $name ] = $bytes;
			}
		}
		return array(
			'groups'     => PrefixGrouper::group( $rest ),
			'core_bytes' => $coreBytes,
			'core_count' => $coreCount,
		);
	}

	/**
	 * Which popular plugin the shipped list ties this group to. A prefix match first, then exact option names:
	 * every sampled member must belong to the same plugin.
	 *
	 * @param array<string,mixed> $g
	 * @return array{slug:string,name:string}|null
	 */
	private static function listed( array $g, string $kind ): ?array {
		$hit = Dataset::match( (string) $g['prefix'], $kind );
		if ( null === $hit && 'options' === $kind ) {
			$hit = Dataset::matchNames( array_map( 'strval', (array) $g['members'] ) );
		}
		return $hit;
	}

	/** @param array<string,mixed> $state @return array<string,mixed> */
	private static function buildReport( array $state ): array {
		global $wpdb;
		$analysed = array_flip( $state['needles'] );
		$complete = ! $state['partial'];
		$sources  = array();
		foreach ( $state['sources'] as $s ) {
			if ( 'core' !== $s['key'] ) {
				$sources[ $s['key'] ] = array( 'active' => $s['active'] );
			}
		}
		$resolve    = static function ( array $g, string $kind ) use ( $state, $analysed, $sources, $complete ): Owner {
			$needle = (string) $g['prefix'];
			if ( preg_match( 'meta' === $kind ? Collector::CORE_PATTERNS : self::CORE_PATTERNS, $needle ) ) {
				return new Owner(
					Owner::CORE,
					'WordPress',
					array(
						array(
							'type'   => 'core_catalog',
							'detail' => 'WordPress builds this name itself.',
						),
					),
					'high'
				);
			}
			$refs = $state['refs'][ $needle ] ?? array();
			$bare = 'tables' === $kind ? null : self::withoutTablePrefix( $needle );
			if ( ! $refs && null !== $bare ) {
				$refs = $state['refs'][ $bare ] ?? array(); // The code writes $wpdb->prefix . 'give_', never the full name.
			}
			// A loaded plugin that declares the prefix is the owner. WordPress core still comes first.
			$declared = 'meta' === $kind || in_array( 'core', $refs, true ) || OwnerResolver::isOwn( $needle ) ? null : Declared::match( $needle, $kind );
			if ( null !== $declared ) {
				return new Owner(
					Owner::ACTIVE,
					$declared['slug'],
					array(
						array(
							'type'   => 'declared',
							'detail' => $declared['name'] . ' says it owns names that start with this.',
						),
					),
					'high',
					$declared['name']
				);
			}
			$listed = 'meta' === $kind ? null : self::listed( $g, $kind );
			// A known owner that is not installed beats a guess from a short stem.
			$gone = null !== $listed && ! isset( $sources[ 'plugin:' . $listed['slug'] ] );
			if ( ! $refs && ! $gone && 'meta' !== $kind && isset( $analysed[ $needle ] ) ) {
				// Nothing uses the full name. If installed code uses a shorter stem, the name is probably built at run time:
				// a weak owner, so the group is reviewed and never called leftover.
				foreach ( self::stems( $needle ) as $stem ) {
					$hits = array_values( array_filter( $state['refs'][ $stem ] ?? array(), static fn( string $k ): bool => 'core' === $k || isset( $sources[ $k ] ) ) );
					if ( ! $hits ) {
						continue;
					}
					if ( in_array( 'core', $hits, true ) ) {
						return Owner::unknown();
					}
					usort(
						$hits,
						static function ( string $a, string $b ) use ( $sources ): int {
							$byActive = (int) $sources[ $b ]['active'] <=> (int) $sources[ $a ]['active'];
							return 0 !== $byActive ? $byActive : strcmp( $a, $b );
						}
					);
					$slug = (string) substr( $hits[0], (int) strpos( $hits[0], ':' ) + 1 );
					return new Owner(
						$sources[ $hits[0] ]['active'] ? Owner::ACTIVE : Owner::INACTIVE,
						$slug,
						array(
							array(
								'type'   => 'stem_reference',
								'detail' => 'The full name is not in any code, but ' . str_replace( ':', ' ', $hits[0] ) . ' uses "' . $stem . '", so it probably builds this name at run time.',
							),
						),
						'low'
					);
				}
			}
			return OwnerResolver::resolve( $needle, $refs, $sources, isset( $analysed[ $needle ] ), $complete, $listed );
		};
		$row        = static function ( array $g, Owner $owner ): array {
			$s = SafetyStatement::for( $owner );
			return array(
				'prefix'         => $g['prefix'],
				'count'          => $g['count'],
				'bytes'          => $g['bytes'],
				'autoload_count' => $g['autoload_count'],
				'autoload_bytes' => $g['autoload_bytes'],
				'members'        => $g['members'],
				'grouped'        => $g['grouped'],
				'owner'          => $owner->toArray(),
				'statement'      => $s['statement'],
				'reason'         => $s['reason'],
			);
		};
		$optionRows = array();
		foreach ( array_slice( self::optionGroups( $state ), 0, self::REPORT_ROWS ) as $g ) {
			$optionRows[] = $row( $g, $resolve( $g, 'options' ) );
		}
		$metaRows = array();
		foreach ( array_keys( Collector::types() ) as $type ) {
			$rows = array();
			foreach ( array_slice( Collector::groups( $state['meta_rows'][ $type ] ?? array(), $state['meta_bytes'][ $type ] ?? array() ), 0, self::META_ROWS ) as $g ) {
				$r         = $row(
					array(
						'count'          => $g['keys'],
						'autoload_count' => 0,
						'autoload_bytes' => 0,
					) + $g,
					$resolve( $g, 'meta' )
				);
				$r['rows'] = $g['rows'];
				$rows[]    = $r;
			}
			$metaRows[ $type ] = array(
				'rows'        => $rows,
				'keys'        => count( $state['meta_bytes'][ $type ] ?? array() ),
				'total_rows'  => (int) ( $state['meta_total_rows'][ $type ] ?? 0 ),
				'total_bytes' => (int) ( $state['meta_total_bytes'][ $type ] ?? 0 ),
				'partial'     => ! empty( $state['meta_partial'][ $type ] ),
			);
		}
		$tables    = self::tableGroups( $state );
		$tableRows = array();
		foreach ( array_slice( $tables['groups'], 0, self::REPORT_ROWS ) as $g ) {
			$r = $row( $g, $resolve( $g, 'tables' ) );
			// Only a lone table can be quarantined, so only a lone table carries its full name.
			$r['table']  = $g['grouped'] ? '' : $wpdb->base_prefix . $g['prefix'];
			$tableRows[] = $r;
		}
		return array(
			'tested_at'          => gmdate( 'c' ),
			'coverage'           => $complete ? 'complete' : 'partial',
			'autoload_bytes'     => array_sum( array_intersect_key( $state['options'], $state['auto'] ) ),
			'autoload_count'     => count( $state['auto'] ),
			'options_count'      => count( $state['options'] ),
			'db_bytes'           => array_sum( $state['tables'] ),
			'core_tables'        => array(
				'count' => $tables['core_count'],
				'bytes' => $tables['core_bytes'],
			),
			'options'            => $optionRows,
			'tables'             => $tableRows,
			'meta'               => $metaRows,
			'expired_transients' => TransientCleaner::preview(),
			'old_revisions'      => RevisionTrimmer::preview( RevisionTrimmer::DEFAULT_KEEP ),
		);
	}
}
