<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Metrics {

	const OPTION_PREFIX  = 'neuroon_conversion_metrics_';
	const RETENTION_DAYS = 90;

	public static function increment( $counter ) {
		$key     = self::OPTION_PREFIX . gmdate( 'Ymd' );
		$metrics = get_option( $key, array() );

		if ( ! is_array( $metrics ) ) {
			$metrics = array();
		}

		$metrics[ $counter ] = isset( $metrics[ $counter ] ) ? (int) $metrics[ $counter ] + 1 : 1;
		update_option( $key, $metrics, false );

		delete_option( self::OPTION_PREFIX . gmdate( 'Ymd', time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS ) ) );
	}

	public static function summary( $days = 14 ) {
		$totals = array();

		for ( $i = 0; $i < $days; $i++ ) {
			$metrics = get_option( self::OPTION_PREFIX . gmdate( 'Ymd', time() - ( $i * DAY_IN_SECONDS ) ), array() );

			if ( ! is_array( $metrics ) ) {
				continue;
			}

			foreach ( $metrics as $counter => $count ) {
				$totals[ $counter ] = isset( $totals[ $counter ] ) ? $totals[ $counter ] + (int) $count : (int) $count;
			}
		}

		$seen       = isset( $totals['orders_countable_seen'] ) ? $totals['orders_countable_seen'] : 0;
		$attributed = isset( $totals['orders_attributed'] ) ? $totals['orders_attributed'] : 0;

		$totals['attribution_rate'] = $seen > 0 ? round( $attributed / $seen, 4 ) : null;

		return $totals;
	}
}
