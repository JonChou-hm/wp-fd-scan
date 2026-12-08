<?php
/**
 * The report for one store day, used by the admin page, the CSV export and StockAsOf Pro.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * A day is either recorded (on or after the day recording began), estimated (a month end
 * before it, when Pro has estimated it), before recording (nothing known), or in the future.
 */
class StockAsOf_Report {

	/**
	 * The store's time zone.
	 *
	 * @return DateTimeZone
	 */
	public static function timezone() {
		return wp_timezone();
	}

	/**
	 * Today in the store's time zone.
	 *
	 * @param int|null $now Unix time (tests).
	 * @return string YYYY-MM-DD.
	 */
	public static function today( $now = null ) {
		return StockAsOf_Dates::local_day( null === $now ? StockAsOf_Dates::now() : (int) $now, self::timezone() );
	}

	/**
	 * The store day recording began, or null.
	 *
	 * @return string|null YYYY-MM-DD.
	 */
	public static function started_day() {
		$at = StockAsOf_Installer::started_at();
		return null === $at ? null : StockAsOf_Dates::local_day( $at, self::timezone() );
	}

	/**
	 * Month ends that have estimates, newest first.
	 *
	 * @return string[] YYYY-MM-DD.
	 */
	public static function estimate_days() {
		$out = array();
		foreach ( StockAsOf_Store::estimate_times() as $utc ) {
			$out[] = StockAsOf_Dates::local_day_of_utc( $utc, self::timezone() );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The report for a day.
	 *
	 * @param string   $day YYYY-MM-DD (store day).
	 * @param int|null $now Unix time (tests).
	 * @return array day, mode (recorded, estimate, before, future), rows (with values), summary,
	 *               started_day, off (the periods StockAsOf was off that touch this day).
	 */
	public static function for_day( $day, $now = null ) {
		$tz      = self::timezone();
		$today   = self::today( $now );
		$started = self::started_day();
		$result  = array(
			'day'         => $day,
			'mode'        => 'recorded',
			'rows'        => array(),
			'summary'     => StockAsOf_Valuation::summarize( array() ),
			'started_day' => $started,
			'off'         => array(),
			'cutoff'      => StockAsOf_Dates::day_end_utc( $day, $tz ),
		);
		if ( strcmp( $day, $today ) > 0 ) {
			$result['mode'] = 'future';
			return $result;
		}
		if ( null === $started || strcmp( $day, $started ) < 0 ) {
			$estimates = StockAsOf_Store::estimate_rows( $result['cutoff'] );
			if ( empty( $estimates ) ) {
				$result['mode'] = 'before';
				return $result;
			}
			$result['mode'] = 'estimate';
			$rows           = array_values( $estimates );
		} else {
			$rows = array_values( StockAsOf_Store::rows_as_of( $result['cutoff'] ) );
		}
		$result['rows']    = StockAsOf_Valuation::with_values( $rows );
		$result['summary'] = StockAsOf_Valuation::summarize( $result['rows'] );
		$result['off']     = self::off_periods_touching( $day, $tz );
		return $result;
	}

	/**
	 * The periods StockAsOf was switched off that the day's end falls in: changes made between
	 * switching off and the day's end are missing from the day's values. (The check that runs
	 * when StockAsOf is switched back on corrects everything after that.)
	 *
	 * @param string       $day YYYY-MM-DD.
	 * @param DateTimeZone $tz  Store time zone.
	 * @return array List of array( from, to ) Unix times; "to" is null while still off.
	 */
	public static function off_periods_touching( $day, DateTimeZone $tz ) {
		$end = StockAsOf_Dates::utc_ts( StockAsOf_Dates::day_end_utc( $day, $tz ) );
		$out = array();
		foreach ( StockAsOf_Installer::off_periods() as $period ) {
			$from = (int) $period[0];
			$to   = null === $period[1] ? null : (int) $period[1];
			if ( $from <= $end && ( null === $to || $end <= $to ) ) {
				$out[] = $period;
			}
		}
		return $out;
	}

	/**
	 * The CSV lines of a report (a header, then one line per product, sorted by name).
	 *
	 * @param array $result From for_day().
	 * @return string[]
	 */
	public static function csv_lines( array $result ) {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
		$tz       = self::timezone();
		$suffix   = '' === $currency ? '' : ' (' . $currency . ')';
		$lines    = array(
			StockAsOf_Csv::line(
				array(
					__( 'Date', 'stockasof' ),
					__( 'Product ID', 'stockasof' ),
					__( 'Parent ID', 'stockasof' ),
					__( 'SKU', 'stockasof' ),
					__( 'Product', 'stockasof' ),
					__( 'Quantity', 'stockasof' ),
					__( 'Unit cost', 'stockasof' ) . $suffix,
					__( 'Value', 'stockasof' ) . $suffix,
					__( 'Cost from', 'stockasof' ),
					__( 'Recorded at (store time)', 'stockasof' ),
					__( 'Estimate', 'stockasof' ),
					__( 'Note', 'stockasof' ),
				)
			),
		);
		foreach ( StockAsOf_Valuation::sort( $result['rows'], 'name', 'asc' ) as $row ) {
			$lines[] = StockAsOf_Csv::line(
				array(
					$result['day'],
					(int) $row['product_id'],
					(int) $row['parent_id'],
					(string) $row['sku'],
					(string) $row['name'],
					StockAsOf_Valuation::plain_qty( $row['qty'] ),
					StockAsOf_Valuation::plain_number( $row['unit_cost'], max( $decimals, 2 ) ),
					StockAsOf_Valuation::plain_number( $row['value'], $decimals ),
					StockAsOf_Costs::label( (string) $row['cost_source'] ),
					self::local_time( (string) $row['recorded_at'], $tz ),
					'estimate' === $row['kind'],
					isset( $row['note'] ) ? (string) $row['note'] : '',
				)
			);
		}
		/**
		 * Filters the lines of a day's CSV file (StockAsOf Pro adds the month's figures to a month end's file).
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $lines  CSV lines, each ending in CRLF.
		 * @param array    $result The day's report, from StockAsOf_Report::for_day().
		 */
		$filtered = apply_filters( 'stockasof_csv_lines', $lines, $result );
		return is_array( $filtered ) ? array_values( $filtered ) : $lines;
	}

	/**
	 * A UTC time as store time, "Y-m-d H:i".
	 *
	 * @param string       $utc UTC "Y-m-d H:i:s".
	 * @param DateTimeZone $tz  Store time zone.
	 * @return string
	 */
	public static function local_time( $utc, DateTimeZone $tz ) {
		$d = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
		$d->setTimezone( $tz );
		return $d->format( 'Y-m-d H:i' );
	}
}
