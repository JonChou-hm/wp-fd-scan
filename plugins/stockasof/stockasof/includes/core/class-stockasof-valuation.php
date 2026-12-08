<?php
/**
 * Valuation: each product's value on a date and the report's totals.
 *
 * Pure logic, no WordPress: tested in tests/unit/valuation-test.php.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Value = quantity x the unit cost recorded at the time. Negative quantities (backorders)
 * are shown as they are but count as zero; a product without a cost has no value and is
 * counted separately, never as zero.
 */
class StockAsOf_Valuation {

	/**
	 * One product's line.
	 *
	 * @param mixed $qty       Quantity (number or numeric string), or null.
	 * @param mixed $unit_cost Unit cost, or null when the product has none.
	 * @return array value (float|null), counted_qty (float), negative (bool), no_cost (bool).
	 */
	public static function line( $qty, $unit_cost ) {
		$q        = ( null === $qty || '' === $qty ) ? 0.0 : (float) $qty;
		$counted  = $q > 0 ? $q : 0.0;
		$has_cost = ! ( null === $unit_cost || '' === $unit_cost );
		return array(
			'value'       => $has_cost ? $counted * (float) $unit_cost : null,
			'counted_qty' => $counted,
			'negative'    => $q < 0,
			'no_cost'     => ! $has_cost,
		);
	}

	/**
	 * Adds value, counted_qty, negative and no_cost to each row.
	 *
	 * @param array $rows Rows with qty and unit_cost.
	 * @return array
	 */
	public static function with_values( array $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array_merge( $row, self::line( isset( $row['qty'] ) ? $row['qty'] : null, isset( $row['unit_cost'] ) ? $row['unit_cost'] : null ) );
		}
		return $out;
	}

	/**
	 * Totals for the report.
	 *
	 * @param array $rows Rows from with_values().
	 * @return array value, units, products, no_cost, negative, estimates.
	 */
	public static function summarize( array $rows ) {
		$sum = array(
			'value'     => 0.0,
			'units'     => 0.0,
			'products'  => 0,
			'no_cost'   => 0,
			'negative'  => 0,
			'estimates' => 0,
		);
		foreach ( $rows as $row ) {
			$line = isset( $row['counted_qty'] ) ? $row : array_merge( $row, self::line( isset( $row['qty'] ) ? $row['qty'] : null, isset( $row['unit_cost'] ) ? $row['unit_cost'] : null ) );
			++$sum['products'];
			$sum['units'] += $line['counted_qty'];
			if ( null === $line['value'] ) {
				++$sum['no_cost'];
			} else {
				$sum['value'] += $line['value'];
			}
			if ( $line['negative'] ) {
				++$sum['negative'];
			}
			if ( isset( $row['kind'] ) && 'estimate' === $row['kind'] ) {
				++$sum['estimates'];
			}
		}
		return $sum;
	}

	/**
	 * Keeps rows whose name or SKU contains the search words (case-insensitive), and optionally only those without a cost.
	 *
	 * @param array  $rows         Rows from with_values().
	 * @param string $search       Search text; empty keeps everything.
	 * @param bool   $only_no_cost Keep only products without a cost.
	 * @return array
	 */
	public static function filter( array $rows, $search, $only_no_cost ) {
		$needle = self::lower( trim( (string) $search ) );
		$out    = array();
		foreach ( $rows as $row ) {
			if ( $only_no_cost && empty( $row['no_cost'] ) ) {
				continue;
			}
			if ( '' !== $needle ) {
				$hay = self::lower( ( isset( $row['name'] ) ? $row['name'] : '' ) . ' ' . ( isset( $row['sku'] ) ? $row['sku'] : '' ) );
				if ( false === strpos( $hay, $needle ) ) {
					continue;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Sorts rows by name, sku, qty or value; ties and missing values keep a stable name order.
	 *
	 * @param array  $rows Rows from with_values().
	 * @param string $by   name, sku, qty or value.
	 * @param string $dir  asc or desc.
	 * @return array
	 */
	public static function sort( array $rows, $by, $dir ) {
		$by   = in_array( $by, array( 'name', 'sku', 'qty', 'value' ), true ) ? $by : 'name';
		$sign = ( 'desc' === $dir ) ? -1 : 1;
		$keys = array();
		foreach ( $rows as $i => $row ) {
			$keys[ $i ] = $i;
		}
		usort(
			$keys,
			function ( $a, $b ) use ( $rows, $by, $sign ) {
				$ra  = $rows[ $a ];
				$rb  = $rows[ $b ];
				$cmp = 0;
				if ( 'qty' === $by || 'value' === $by ) {
					$va = isset( $ra[ $by ] ) ? $ra[ $by ] : null;
					$vb = isset( $rb[ $by ] ) ? $rb[ $by ] : null;
					if ( null === $va && null !== $vb ) {
						return 1; // Products without a value go last, whichever the direction.
					}
					if ( null !== $va && null === $vb ) {
						return -1;
					}
					if ( null !== $va ) {
						$cmp = $sign * ( ( (float) $va < (float) $vb ) ? -1 : ( ( (float) $va > (float) $vb ) ? 1 : 0 ) );
					}
				} else {
					$cmp = $sign * strnatcasecmp( isset( $ra[ $by ] ) ? (string) $ra[ $by ] : '', isset( $rb[ $by ] ) ? (string) $rb[ $by ] : '' );
				}
				if ( 0 === $cmp ) {
					$cmp = strnatcasecmp( isset( $ra['name'] ) ? (string) $ra['name'] : '', isset( $rb['name'] ) ? (string) $rb['name'] : '' );
				}
				if ( 0 === $cmp ) {
					$cmp = $a - $b;
				}
				return $cmp;
			}
		);
		$out = array();
		foreach ( $keys as $i ) {
			$out[] = $rows[ $i ];
		}
		return $out;
	}

	/**
	 * One page of rows.
	 *
	 * @param array $rows     Rows.
	 * @param int   $page     Page number from 1.
	 * @param int   $per_page Rows per page.
	 * @return array rows, page, pages, total.
	 */
	public static function page( array $rows, $page, $per_page ) {
		$total    = count( $rows );
		$per_page = max( 1, (int) $per_page );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$page     = min( max( 1, (int) $page ), $pages );
		return array(
			'rows'  => array_slice( $rows, ( $page - 1 ) * $per_page, $per_page ),
			'page'  => $page,
			'pages' => $pages,
			'total' => $total,
		);
	}

	/**
	 * A number for a CSV file: a dot for decimals, no thousands separator, trailing zeros kept to the given decimals.
	 *
	 * @param mixed $value    Number or null.
	 * @param int   $decimals Decimals.
	 * @return string Empty for null.
	 */
	public static function plain_number( $value, $decimals ) {
		if ( null === $value || '' === $value ) {
			return '';
		}
		$text = number_format( (float) $value, max( 0, (int) $decimals ), '.', '' );
		return ( '-0' === rtrim( rtrim( $text, '0' ), '.' ) ) ? ltrim( $text, '-' ) : $text;
	}

	/**
	 * A quantity without needless decimals: 12, 2.5, -3.
	 *
	 * @param mixed $qty Quantity or null.
	 * @return string
	 */
	public static function plain_qty( $qty ) {
		if ( null === $qty || '' === $qty ) {
			return '';
		}
		$text = number_format( (float) $qty, 4, '.', '' );
		$text = rtrim( rtrim( $text, '0' ), '.' );
		return ( '-0' === $text ) ? '0' : $text;
	}

	/**
	 * Lower-case text, multibyte-safe where mbstring exists.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}
