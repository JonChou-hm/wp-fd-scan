<?php
/**
 * Database overview, table analysis, and safe table optimization.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Database {

	const OVERVIEW_CACHE_KEY = 'edbo_overview_cache';
	const OVERVIEW_CACHE_TTL = 300; // 5 minutes.

	/**
	 * Get all tables that belong to this WordPress site (respecting the
	 * table prefix), with size information. Cached briefly to avoid
	 * repeated expensive queries on every page load.
	 *
	 * @param bool $force_refresh Bypass cache.
	 * @return array
	 */
	public static function get_tables( $force_refresh = false ) {
		global $wpdb;

		if ( ! $force_refresh ) {
			$cached = get_transient( 'edbo_tables_cache' );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$like  = $wpdb->esc_like( $wpdb->prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_ROWS AS table_rows,
				        DATA_LENGTH AS data_length, INDEX_LENGTH AS index_length,
				        DATA_FREE AS data_free, TABLE_COLLATION AS collation
				 FROM information_schema.TABLES
				 WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s
				 ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC",
				DB_NAME,
				$like
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			$rows = array();
		}

		// On multisite root site, exclude other subsites' tables (e.g. wp_2_*)
		// so they are not misattributed as custom tables on the primary site.
		if ( is_multisite() && is_main_site() ) {
			$subsite_regex = '/^' . preg_quote( $wpdb->prefix, '/' ) . '[0-9]+_/i';
			$rows          = array_filter(
				$rows,
				function( $r ) use ( $subsite_regex ) {
					return ! preg_match( $subsite_regex, $r['name'] );
				}
			);
			$rows          = array_values( $rows );
		}

		$core_tables = self::core_table_names();

		foreach ( $rows as &$row ) {
			$row['data_length']  = (int) $row['data_length'];
			$row['index_length'] = (int) $row['index_length'];
			$row['data_free']    = (int) $row['data_free'];
			$row['table_rows']   = (int) $row['table_rows'];
			$row['total_size']   = $row['data_length'] + $row['index_length'];
			$row['is_core']      = in_array( $row['name'], $core_tables, true );
			$row['can_optimize'] = self::engine_supports_optimize( $row['engine'] );
			$row['is_innodb']    = 'INNODB' === strtoupper( (string) $row['engine'] );
			$row['is_large']     = $row['total_size'] > ( 1024 * 1024 * 1024 ); // > 1 GB.
		}
		unset( $row );

		set_transient( 'edbo_tables_cache', $rows, MINUTE_IN_SECONDS * 5 );

		return $rows;
	}

	/**
	 * List of core WordPress table names (single-site scope, using the
	 * current site's prefix so multisite subsites are handled correctly).
	 *
	 * @return array
	 */
	public static function core_table_names() {
		global $wpdb;

		$core = array(
			$wpdb->posts,
			$wpdb->postmeta,
			$wpdb->comments,
			$wpdb->commentmeta,
			$wpdb->options,
			$wpdb->terms,
			$wpdb->termmeta,
			$wpdb->term_taxonomy,
			$wpdb->term_relationships,
			$wpdb->users,
			$wpdb->usermeta,
			$wpdb->links,
		);

		if ( is_multisite() ) {
			$core[] = $wpdb->blogs;
			$core[] = $wpdb->blog_versions;
			$core[] = $wpdb->registration_log;
			$core[] = $wpdb->signups;
			$core[] = $wpdb->site;
			$core[] = $wpdb->sitemeta;
		}

		return array_unique( $core );
	}

	/**
	 * Whether a storage engine supports OPTIMIZE TABLE in a meaningful way.
	 * InnoDB reclaims space via OPTIMIZE (rebuild) but reports overhead
	 * differently than MyISAM; both are supported. Unknown engines are
	 * treated conservatively as unsupported.
	 *
	 * @param string $engine Storage engine name.
	 * @return bool
	 */
	public static function engine_supports_optimize( $engine ) {
		$engine = strtoupper( (string) $engine );

		return in_array( $engine, array( 'MYISAM', 'INNODB', 'ARIA' ), true );
	}

	/**
	 * Build the high-level database overview used on the Overview page.
	 *
	 * @param bool $force_refresh Bypass cache.
	 * @return array
	 */
	public static function get_overview( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::OVERVIEW_CACHE_KEY );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$tables      = self::get_tables( $force_refresh );
		$total_size  = 0;
		$core_size   = 0;
		$custom_size = 0;
		$core_count  = 0;
		$custom_count = 0;

		foreach ( $tables as $table ) {
			$total_size += $table['total_size'];
			if ( $table['is_core'] ) {
				$core_size += $table['total_size'];
				++$core_count;
			} else {
				$custom_size += $table['total_size'];
				++$custom_count;
			}
		}

		usort(
			$tables,
			function ( $a, $b ) {
				return $b['total_size'] <=> $a['total_size'];
			}
		);

		$largest = array_slice( $tables, 0, 5 );

		$overview = array(
			'total_size'      => $total_size,
			'table_count'     => count( $tables ),
			'core_table_count'   => $core_count,
			'custom_table_count' => $custom_count,
			'core_size'       => $core_size,
			'custom_size'     => $custom_size,
			'largest_tables'  => $largest,
			'component_sizes' => self::get_component_sizes( $tables ),
			'generated_at'    => time(),
		);

		set_transient( self::OVERVIEW_CACHE_KEY, $overview, self::OVERVIEW_CACHE_TTL );

		return $overview;
	}

	/**
	 * Map approximate sizes for the well-known WordPress components
	 * (posts, postmeta, comments, etc.) from the table list already
	 * gathered — avoids any additional queries.
	 *
	 * @param array $tables Result of get_tables().
	 * @return array
	 */
	private static function get_component_sizes( $tables ) {
		global $wpdb;

		$map = array(
			'posts'             => $wpdb->posts,
			'postmeta'          => $wpdb->postmeta,
			'comments'          => $wpdb->comments,
			'commentmeta'       => $wpdb->commentmeta,
			'options'           => $wpdb->options,
			'terms'             => $wpdb->terms,
			'termmeta'          => $wpdb->termmeta,
			'term_relationships' => $wpdb->term_relationships,
		);

		$by_name = array();
		foreach ( $tables as $table ) {
			$by_name[ $table['name'] ] = $table['total_size'];
		}

		$sizes = array();
		foreach ( $map as $label => $table_name ) {
			$sizes[ $label ] = isset( $by_name[ $table_name ] ) ? $by_name[ $table_name ] : 0;
		}

		return $sizes;
	}

	/**
	 * Optimize a single table. Table name MUST already be validated by the
	 * caller against the allowlist returned from get_tables() — this
	 * method does not re-validate against user input.
	 *
	 * @param string $table_name Validated table name.
	 * @return true|WP_Error
	 */
	public static function optimize_table( $table_name ) {
		global $wpdb;

		$valid_names = wp_list_pluck( self::get_tables( true ), 'name' );

		if ( ! in_array( $table_name, $valid_names, true ) ) {
			return new WP_Error( 'edbo_invalid_table', __( 'That table does not belong to this site and cannot be optimized.', 'elevoire-database-optimizer' ) );
		}

		// Identifier placeholder %i is supported in WordPress 6.2+.
		// Table name has also already been validated against a strict allowlist above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query( $wpdb->prepare( 'OPTIMIZE TABLE %i', $table_name ) );

		if ( false === $result ) {
			return new WP_Error(
				'edbo_optimize_failed',
				sprintf(
					/* translators: %s: database table name */
					__( 'The database server did not allow the table "%s" to be optimized.', 'elevoire-database-optimizer' ),
					$table_name
				)
			);
		}

		delete_transient( 'edbo_tables_cache' );
		delete_transient( self::OVERVIEW_CACHE_KEY );
		update_option( 'edbo_last_optimization', time() );

		return true;
	}

	/**
	 * Human-readable byte formatting.
	 *
	 * @param int $bytes    Byte count.
	 * @param int $decimals Decimal places.
	 * @return string
	 */
	public static function format_bytes( $bytes, $decimals = 1 ) {
		$bytes = max( 0, (int) $bytes );

		$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
		$i     = 0;

		while ( $bytes >= 1024 && $i < count( $units ) - 1 ) {
			$bytes /= 1024;
			++$i;
		}

		return number_format_i18n( $bytes, 0 === $i ? 0 : $decimals ) . ' ' . $units[ $i ];
	}

	/**
	 * Clear cached overview/table data (call after any cleanup runs).
	 */
	public static function clear_cache() {
		delete_transient( 'edbo_tables_cache' );
		delete_transient( self::OVERVIEW_CACHE_KEY );
		delete_transient( 'edbo_scan_summary_cache' );
	}
}
