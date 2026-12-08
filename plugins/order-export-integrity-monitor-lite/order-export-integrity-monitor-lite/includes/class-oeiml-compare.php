<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pure comparison engine (no WordPress/Woo calls) so it is unit-testable.
 *
 * Duplicate rule: rows sharing an ID whose full contents differ are legitimate multiline rows
 * (line items). Rows sharing an ID that are byte-identical after trimming are true duplicates.
 */
class OEIML_Compare {

	/** Normalise an ID cell to a positive int string, or null. Accepts "123", " #123 ", "123.0". */
	public static function normalize_id( $v ) {
		$v = trim( (string) $v );
		$v = ltrim( $v, '#' );
		$v = trim( $v );
		if ( preg_match( '/^0*([1-9][0-9]{0,17})(\.0+)?$/', $v, $m ) ) {
			return $m[1];
		}
		return null;
	}

	/**
	 * @param int[]|string[] $expected expected order IDs
	 * @param array          $rows     data rows (arrays of cells)
	 * @param int            $col      zero-based ID column index
	 * @param callable|null  $exists   fn(string $id): bool — does the order exist at all (read-only)
	 */
	public static function run( array $expected, array $rows, $col, $exists = null, $nums = null ) {
		$exp = array();
		foreach ( $expected as $e ) {
			$exp[ (string) $e ] = true;
		}
		$by_id   = array(); // id => list of [rownum, sig]
		$invalid = array();
		foreach ( $rows as $i => $r ) {
			$rownum = ( is_array( $nums ) && isset( $nums[ $i ] ) ) ? (int) $nums[ $i ] : $i + 1; // CSV row number when the caller supplies original positions, else data-row number
			$cell   = isset( $r[ $col ] ) ? $r[ $col ] : null;
			$id     = null === $cell ? null : self::normalize_id( $cell );
			if ( null === $id ) {
				$invalid[] = array( 'row' => $rownum, 'value' => null === $cell ? '(column missing in row)' : $cell );
				continue;
			}
			$sig = md5( json_encode( array_map( 'trim', $r ) ) );
			$by_id[ $id ][] = array( $rownum, $sig );
		}

		$missing = array(); $unexpected = array(); $dups = array(); $multi = array();
		foreach ( array_keys( $exp ) as $id ) {
			if ( ! isset( $by_id[ $id ] ) ) { $missing[] = (string) $id; }
		}
		foreach ( $by_id as $id => $list ) {
			$id = (string) $id; // PHP turns numeric string keys into ints
			if ( ! isset( $exp[ $id ] ) ) {
				$unexpected[ $id ] = array(
					'rows'   => array_column( $list, 0 ),
					'exists' => $exists ? (bool) call_user_func( $exists, (string) $id ) : null,
				);
			}
			if ( count( $list ) > 1 ) {
				$sigs   = array_count_values( array_column( $list, 1 ) );
				$extra  = 0;
				foreach ( $sigs as $n ) { $extra += $n - 1; }
				$info = array( 'rows' => array_column( $list, 0 ), 'count' => count( $list ), 'identical_extra' => $extra, 'in_scope' => isset( $exp[ $id ] ) );
				if ( $extra > 0 ) { $dups[ $id ] = $info; } else { $multi[ $id ] = $info; }
			}
		}
		sort( $missing, SORT_NUMERIC );
		ksort( $unexpected, SORT_NUMERIC );
		ksort( $dups, SORT_NUMERIC );
		ksort( $multi, SORT_NUMERIC );

		$pass = ! $missing && ! $unexpected && ! $dups && ! $invalid;
		return array(
			'pass'            => $pass,
			'expected_count'  => count( $exp ),
			'row_count'       => count( $rows ),
			'distinct_exported' => count( $by_id ),
			'missing'         => $missing,
			'unexpected'      => $unexpected,
			'duplicates'      => $dups,
			'multiline'       => $multi,
			'invalid_rows'    => $invalid,
		);
	}
}
