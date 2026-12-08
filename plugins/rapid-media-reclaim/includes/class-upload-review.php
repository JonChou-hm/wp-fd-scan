<?php
/**
 * Bounded, snapshot-labelled upload ownership hints. Never a deletion policy.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Inventory rows use indexed evidence, never claim live or complete ownership. */
final class Upload_Review {
	const STATUSES = array( 'all', 'indexed_original', 'indexed_derivative', 'indexed_shared', 'possible_derivative_review', 'unindexed_review', 'ownership_unavailable' );

	/**
	 * Normalize the small public filter surface without accepting SQL or paths.
	 *
	 * @param array $input Submitted filters.
	 * @return array Normalized scalar values.
	 * @throws \RuntimeException Invalid filters.
	 */
	public static function filters( array $input ): array {
		$out = array(
			'status'    => 'all',
			'extension' => '',
			'min_bytes' => 0,
		);
		foreach ( $out as $key => $default ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue; }
			$value = $input[ $key ];
			if ( 'min_bytes' === $key ) {
				if ( ! is_int( $value ) && ( ! is_string( $value ) || ! preg_match( '/^[0-9]{1,12}$/D', $value ) ) ) {
					throw new \RuntimeException( 'inventory_filter_invalid' ); }
				if ( (float) $value < 0 || (float) $value > 2147483647 ) {
					throw new \RuntimeException( 'inventory_filter_invalid' ); }
				$out[ $key ] = (int) $value;
			} elseif ( ! is_string( $value ) || ( 'status' === $key ? ! in_array( $value, self::STATUSES, true ) : ! preg_match( '/^[a-z0-9]{0,12}$/D', $value ) ) ) {
				throw new \RuntimeException( 'inventory_filter_invalid' );
			} else {
				$out[ $key ] = $value; }
		}
		return $out;
	}

	/**
	 * Match one saved row, never reinterpreting its filename as an instruction.
	 *
	 * @param array $row Saved inventory row.
	 * @param array $filter Normalized filters.
	 * @return bool Include the row.
	 */
	public static function matches( array $row, array $filter ): bool {
		return ( 'all' === $filter['status'] || ( $row['status'] ?? '' ) === $filter['status'] ) && ( '' === $filter['extension'] || strtolower( pathinfo( $row['path'] ?? '', PATHINFO_EXTENSION ) ) === $filter['extension'] ) && (int) ( $row['bytes'] ?? 0 ) >= $filter['min_bytes'];
	}

	/**
	 * Identity of the configured root, kept private in the server-owned job.
	 *
	 * @return string Root identity or empty when unavailable.
	 */
	public static function root(): string {
		$root = Upload_Audit::resolve( wp_get_upload_dir()['basedir'], '' );
		clearstatcache();
		$stat = null !== $root ? stat( $root ) : false;
		return $stat ? hash( 'sha256', $root . ':' . $stat['dev'] . ':' . $stat['ino'] ) : '';
	}

	/**
	 * Enrich at most one walker batch from a pinned index generation.
	 *
	 * Indexed ownership is a hint only: missing index rows cannot establish orphans
	 * or non-usage. A query failure or shared-path fanout yields unknown coverage.
	 *
	 * @param array $rows Walker rows.
	 * @param int   $generation Snapshot generation selected at job creation.
	 * @return array Enriched rows.
	 */
	public static function annotate( array $rows, int $generation ): array {
		global $wpdb;
		$paths = array();
		foreach ( $rows as $row ) {
			$paths[] = strtolower( $row['path'] );
			if ( preg_match( '/^(.*)-[0-9]+x[0-9]+(\.[^.]+)$/D', $row['path'], $m ) ) {
				$paths[] = strtolower( $m[1] . $m[2] ); }
		}
		$paths = array_values( array_unique( $paths ) );
		$found = array();
		$valid = 0 < $generation && Index::generation() === $generation;
		if ( $valid && $paths ) {
			$table = Installer::table( 'files' );
			$slots = implode( ',', array_fill( 0, count( $paths ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table and placeholder list; bounded exact indexed paths, values prepared.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id,path,kind,size_name FROM {$table} WHERE generation=%d AND path IN ({$slots}) LIMIT 1001", array_merge( array( $generation ), $paths ) ), ARRAY_A );
			$valid = ! $wpdb->last_error && is_array( $found ) && count( $found ) <= 1000;
		}
		$map = array();
		if ( $valid ) {
			foreach ( $found as $file ) {
				$map[ $file['path'] ][] = $file; }
		}
		$registered = get_intermediate_image_sizes();
		foreach ( $rows as &$row ) {
			$row['generation']  = $generation;
			$row['review_only'] = true;
			$row['owners']      = array();
			$row['status']      = $valid ? 'unindexed_review' : 'ownership_unavailable';
			$claims             = $map[ strtolower( $row['path'] ) ] ?? array();
			if ( $claims ) {
				$row['owners']            = array_values( array_unique( array_map( 'intval', array_column( $claims, 'attachment_id' ) ) ) );
				$row['status']            = count( $row['owners'] ) > 1 ? 'indexed_shared' : ( in_array( 'original', array_column( $claims, 'kind' ), true ) ? 'indexed_original' : 'indexed_derivative' );
				$row['unregistered_size'] = false;
				foreach ( $claims as $claim ) {
					if ( 'size' === $claim['kind'] && ! in_array( $claim['size_name'], $registered, true ) ) {
						$row['unregistered_size'] = true; }
				}
			} elseif ( $valid && preg_match( '/^(.*)-[0-9]+x[0-9]+(\.[^.]+)$/D', $row['path'], $m ) ) {
				$parents = $map[ strtolower( $m[1] . $m[2] ) ] ?? array();
				foreach ( $parents as $parent ) {
					if ( 'original' === $parent['kind'] ) {
						$row['status']           = 'possible_derivative_review';
						$row['related_owners'][] = (int) $parent['attachment_id']; }
				}
			}
		}
		unset( $row );
		return $rows;
	}
}
