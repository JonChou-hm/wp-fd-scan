<?php
/**
 * Retention: which old history rows to delete.
 *
 * Pure logic, no WordPress: tested in tests/unit/retention-test.php.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rows older than the cut-off are deleted, except each product's last row before it, so its
 * state on the cut-off day is still known. A "removed" row before the cut-off goes too: the
 * product was already gone, and without a row it is not shown, which says the same.
 */
class StockAsOf_Retention {

	/** The choices offered in the settings, in years; 0 means always. */
	const CHOICES = array( 1, 2, 3, 5, 7, 10, 0 );

	/** The default: seven years. */
	const DEFAULT_YEARS = 7;

	/**
	 * The cut-off time for a number of years, or null to keep everything.
	 *
	 * @param int $now   Unix time now.
	 * @param int $years Years to keep; 0 keeps everything.
	 * @return string|null UTC "Y-m-d H:i:s".
	 */
	public static function cutoff( $now, $years ) {
		$years = (int) $years;
		if ( $years <= 0 ) {
			return null;
		}
		$date = new DateTime( '@' . (int) $now );
		$date->setTimezone( new DateTimeZone( 'UTC' ) );
		$date->modify( '-' . $years . ' years' );
		return $date->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A valid number of years from a setting.
	 *
	 * @param mixed $value Setting value.
	 * @return int
	 */
	public static function years( $value ) {
		$value = is_numeric( $value ) ? (int) $value : self::DEFAULT_YEARS;
		return in_array( $value, self::CHOICES, true ) ? $value : self::DEFAULT_YEARS;
	}

	/**
	 * Ids of rows to delete.
	 *
	 * @param array  $rows   Rows recorded before the cut-off: id, product_id, recorded_at, kind.
	 * @param string $cutoff UTC "Y-m-d H:i:s"; rows at or after it are never deleted.
	 * @return int[] Sorted ids.
	 */
	public static function ids_to_delete( array $rows, $cutoff ) {
		$old = array();
		foreach ( $rows as $row ) {
			if ( strcmp( (string) $row['recorded_at'], (string) $cutoff ) < 0 ) {
				$old[] = $row;
			}
		}
		$keep = array();
		foreach ( StockAsOf_Diff::latest_by_product( $old ) as $last ) {
			if ( 'removed' !== $last['kind'] && 'estimate' !== $last['kind'] ) {
				$keep[ (int) $last['id'] ] = true;
			}
		}
		$delete = array();
		foreach ( $old as $row ) {
			if ( ! isset( $keep[ (int) $row['id'] ] ) ) {
				$delete[] = (int) $row['id'];
			}
		}
		sort( $delete );
		return $delete;
	}
}
