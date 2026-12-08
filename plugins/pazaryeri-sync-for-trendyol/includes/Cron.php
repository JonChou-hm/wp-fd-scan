<?php
namespace WooTrendyolSync;

class Cron {
	const HOOK_STOCK = 'tysync_cron_stock';
	const HOOK_BATCH = 'tysync_cron_batch_check';

	public static function schedules( $s ) {
		$s['tysync_15min'] = array(
			'interval' => 15 * 60,
			'display'  => __( 'Every 15 minutes (Trendyol Sync)', 'pazaryeri-sync-for-trendyol' ),
		);
		return $s;
	}

	public static function reschedule( $interval ) {
		self::clear();
		// The Pro add-on returns false here and runs the same work through Action Scheduler.
		if ( ! apply_filters( 'tysync_use_wp_cron', true ) ) {
			return;
		}
		wp_schedule_event( time() + 60, $interval, self::HOOK_STOCK );
		wp_schedule_event( time() + 900, 'hourly', self::HOOK_BATCH );
	}

	public static function hooks() {
		return array( self::HOOK_STOCK, self::HOOK_BATCH );
	}

	public static function clear() {
		foreach ( self::hooks() as $h ) {
			wp_clear_scheduled_hook( $h );
		}
	}
}
