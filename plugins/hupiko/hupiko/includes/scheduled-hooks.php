<?php

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'hupiko_clear_scheduled_hooks' ) ) {

	function hupiko_clear_scheduled_hooks() {

		foreach ( array(
			'hupiko_daily_sales_aggregation',
			'hupiko_onhold_autocancel',
			'hupiko_cancelled_cleanup',
			'hupiko_order_index_daily',
			'hupiko_campaigns_boundary',
			'hupiko_campaigns_recalc',
		) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		foreach ( array(
			'hupiko_return_notify',
			'hupiko_return_lock_gc',
		) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}
}
