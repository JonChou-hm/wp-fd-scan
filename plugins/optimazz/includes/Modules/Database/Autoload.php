<?php
/**
 * Autoloaded options audit.
 *
 * WordPress loads every "autoloaded" option on every request, front end and
 * admin. Plugins often autoload large values they rarely need (and leave them
 * behind when deleted), which slows every page. This reports the biggest ones
 * and switches autoloading off for the options the admin picks. That is
 * always reversible and never breaks anything: the option keeps its value and
 * is simply read from the database when something asks for it.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Database;

defined( 'ABSPATH' ) || exit;

// Reads/updates the options table's autoload column directly (sizes are not
// available through the Options API); table name comes from $wpdb, and the
// IN (%s,…) placeholders are built from WordPress's own autoload values.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

class Autoload {

	/**
	 * Option listing the options Optimazz stopped autoloading (for Restore).
	 */
	const CHANGED = 'optimazz_autoload_off';

	/**
	 * Total size above which WordPress Site Health warns (800 KB).
	 */
	const WARN_BYTES = 819200;

	/**
	 * Smallest option worth offering (smaller ones don't matter).
	 */
	const MIN_BYTES = 1024;

	/**
	 * Autoload column values that mean "load on every request".
	 *
	 * @return string[]
	 */
	private static function on_values() {
		return function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes' );
	}

	/**
	 * Options WordPress itself reads on (nearly) every page. Switching them
	 * off would add a database query to every request, so they are never
	 * offered. Optimazz's own options are also kept.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function is_protected( $name ) {
		global $wpdb;
		$core = array(
			'siteurl',
			'home',
			'blogname',
			'blogdescription',
			'template',
			'stylesheet',
			'current_theme',
			'active_plugins',
			'rewrite_rules',
			'permalink_structure',
			'cron',
			'sidebars_widgets',
			'widget_block',
			$wpdb->prefix . 'user_roles',
			'theme_mods_' . get_option( 'stylesheet' ),
			'uninstall_plugins',
			'WPLANG',
			'timezone_string',
			'gmt_offset',
			'date_format',
			'time_format',
			'db_version',
			'can_compress_scripts',
		);
		// widget_*: classic widgets render on every page of a classic theme.
		return in_array( $name, $core, true ) || 0 === strpos( $name, 'optimazz_' ) || 0 === strpos( $name, 'widget_' );
	}

	/**
	 * The audit: total autoloaded size and the largest options.
	 *
	 * @param int $limit How many of the largest options to list.
	 * @return array{bytes:int,count:int,warn_bytes:int,items:array,changed:array}
	 */
	public static function report( $limit = 25 ) {
		global $wpdb;
		$values = self::on_values();
		$in     = implode( ',', array_fill( 0, count( $values ), '%s' ) );

		$total = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(option_value)),0) AS bytes FROM {$wpdb->options} WHERE autoload IN ($in)", $values ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ($in) ORDER BY bytes DESC LIMIT %d", array_merge( $values, array( max( 1, (int) $limit ) ) ) ) );

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = array(
				'name'      => (string) $row->option_name,
				'bytes'     => (int) $row->bytes,
				'protected' => self::is_protected( (string) $row->option_name ),
				'small'     => (int) $row->bytes < self::MIN_BYTES,
			);
		}

		// What Optimazz switched off earlier, with current sizes (an option
		// deleted since then is dropped from the list).
		$changed = array();
		foreach ( self::changed_names() as $name ) {
			$bytes = $wpdb->get_var( $wpdb->prepare( "SELECT LENGTH(option_value) FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( null !== $bytes ) {
				$changed[] = array(
					'name'  => $name,
					'bytes' => (int) $bytes,
				);
			}
		}

		return array(
			'bytes'      => $total ? (int) $total->bytes : 0,
			'count'      => $total ? (int) $total->n : 0,
			'warn_bytes' => self::WARN_BYTES,
			'items'      => $items,
			'changed'    => $changed,
		);
	}

	/**
	 * Total autoloaded size in bytes (for the recommendation).
	 *
	 * @return int
	 */
	public static function total_bytes() {
		global $wpdb;
		static $cache = array();
		// Once per request: Recommendations::optimize_all() asks several times.
		if ( isset( $cache[ $wpdb->options ] ) ) {
			return $cache[ $wpdb->options ];
		}
		$values = self::on_values();
		$in     = implode( ',', array_fill( 0, count( $values ), '%s' ) );

		$cache[ $wpdb->options ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE autoload IN ($in)", $values ) );
		return $cache[ $wpdb->options ];
	}

	/**
	 * Stop autoloading these options. Protected, tiny, missing or already
	 * non-autoloaded options are skipped.
	 *
	 * @param string[] $names Option names.
	 * @return string[] The options that were switched off.
	 */
	public static function disable( array $names ) {
		global $wpdb;
		$values = self::on_values();
		$done   = array();
		foreach ( array_unique( array_map( 'strval', $names ) ) as $name ) {
			if ( '' === $name || self::is_protected( $name ) ) {
				continue;
			}
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT autoload, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( ! $row || ! in_array( (string) $row->autoload, $values, true ) || (int) $row->bytes < self::MIN_BYTES ) {
				continue;
			}
			if ( self::set_autoload( $name, false ) ) {
				$done[] = $name;
			}
		}
		if ( $done ) {
			update_option( self::CHANGED, array_values( array_unique( array_merge( self::changed_names(), $done ) ) ), false );
		}
		return $done;
	}

	/**
	 * Autoload again everything Optimazz switched off.
	 *
	 * @return int Options restored.
	 */
	public static function restore() {
		$count = 0;
		foreach ( self::changed_names() as $name ) {
			if ( self::set_autoload( $name, true ) ) {
				++$count;
			}
		}
		delete_option( self::CHANGED );
		return $count;
	}

	/**
	 * Options Optimazz switched off.
	 *
	 * @return string[]
	 */
	private static function changed_names() {
		$list = get_option( self::CHANGED, array() );
		return is_array( $list ) ? array_values( array_filter( array_map( 'strval', $list ) ) ) : array();
	}

	/**
	 * Change one option's autoload flag (WordPress 6.4+ API, or directly on
	 * older versions) and drop the cached copies.
	 *
	 * @param string $name     Option name.
	 * @param bool   $autoload New flag.
	 * @return bool Whether the option exists (the flag is then set).
	 */
	private static function set_autoload( $name, $autoload ) {
		global $wpdb;
		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array( $name => $autoload ) );
		} else {
			$wpdb->update( $wpdb->options, array( 'autoload' => $autoload ? 'yes' : 'no' ), array( 'option_name' => $name ) );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( $name, 'options' );
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}
}
