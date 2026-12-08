<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

/** Finds the option rows of one scanned group, live. */
final class OptionGroup {
	public const MAX_NAMES = 20000;

	/** @return array<string,mixed>|null The group's row from the last scan, or null. */
	public static function fromReport( string $prefix ): ?array {
		foreach ( (array) ( ScanRun::report()['options'] ?? array() ) as $row ) {
			if ( $row['prefix'] === $prefix ) {
				return $row;
			}
		}
		return null;
	}

	/** @return array<string,int> Name => bytes of the rows in the group right now. */
	public static function names( string $prefix, bool $grouped, bool $onlyAutoload ): array {
		global $wpdb;
		$args  = array();
		$where = array();
		foreach ( array( '', '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $lead ) {
			$where[] = 'option_name LIKE %s';
			$args[]  = $wpdb->esc_like( $lead . $prefix ) . '%';
		}
		$extra = '';
		if ( $onlyAutoload ) {
			$values = wp_autoload_values_to_autoload();
			$extra  = ' AND autoload IN (' . implode( ',', array_fill( 0, count( $values ), '%s' ) ) . ')';
			$args   = array_merge( $args, $values );
		}
		$args[] = self::MAX_NAMES;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where holds only fixed 'option_name LIKE %s' fragments; every value goes through prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE (" . implode( ' OR ', $where ) . ")$extra LIMIT %d", $args ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$base = PrefixGrouper::base( $row->option_name );
			if ( $grouped ? str_starts_with( $base, $prefix ) : $base === $prefix ) {
				$out[ $row->option_name ] = (int) $row->bytes;
			}
		}
		return $out;
	}
}
