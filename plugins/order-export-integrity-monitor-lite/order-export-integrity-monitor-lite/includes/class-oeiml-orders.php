<?php
defined( 'ABSPATH' ) || exit;

/** Read-only order lookups through wc_get_orders / wc_get_order. */
class OEIML_Orders {

	public static function date_fields() {
		return array(
			'date_created'   => __( 'Created', 'order-export-integrity-monitor-lite' ),
			'date_paid'      => __( 'Paid', 'order-export-integrity-monitor-lite' ),
			'date_completed' => __( 'Completed', 'order-export-integrity-monitor-lite' ),
			'date_modified'  => __( 'Modified', 'order-export-integrity-monitor-lite' ),
		);
	}

	/** @return int[]|WP_Error */
	public static function ids_for_scope( $field, $tz, $from, $to, array $statuses ) {
		if ( ! isset( self::date_fields()[ $field ] ) ) { return new WP_Error( 'oeim', __( 'Invalid date field.', 'order-export-integrity-monitor-lite' ) ); }
		try { $zone = new DateTimeZone( $tz ); } catch ( Exception $e ) { return new WP_Error( 'oeim', __( 'Invalid timezone.', 'order-export-integrity-monitor-lite' ) ); }
		$d1 = DateTimeImmutable::createFromFormat( '!Y-m-d', $from, $zone );
		$d2 = DateTimeImmutable::createFromFormat( '!Y-m-d', $to, $zone );
		if ( ! $d1 || ! $d2 || $d1 > $d2 ) { return new WP_Error( 'oeim', __( 'Invalid date range.', 'order-export-integrity-monitor-lite' ) ); }
		$start = $d1->getTimestamp();
		$end   = $d2->modify( '+1 day' )->getTimestamp() - 1; // inclusive end of day in chosen zone
		$valid = self::real_statuses();
		$st    = array_values( array_intersect( $statuses, $valid ) );
		if ( ! $st ) { $st = $valid; }
		$ids = wc_get_orders( array(
			'type'    => 'shop_order',
			'status'  => $st,
			'limit'   => -1,
			'return'  => 'ids',
			$field    => $start . '...' . $end,
			'orderby' => 'ID',
			'order'   => 'ASC',
		) );
		return array_map( 'strval', $ids );
	}

	/** Order statuses of real orders; checkout drafts (block checkout carts) are not orders. */
	public static function real_statuses() {
		return array_values( array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ) );
	}

	public static function order_exists( $id ) {
		$o = wc_get_order( (int) $id );
		return $o && 'shop_order' === $o->get_type();
	}
}
