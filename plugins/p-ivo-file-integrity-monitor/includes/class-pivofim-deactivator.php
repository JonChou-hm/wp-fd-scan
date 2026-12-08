<?php
defined( 'ABSPATH' ) || exit;

class Pivofim_Deactivator {

	public static function deactivate() {
		wp_clear_scheduled_hook( 'pivofim_scan_event' );
		wp_clear_scheduled_hook( 'pivofim_scan_continue_event' );
		wp_clear_scheduled_hook( 'pivofim_initial_baseline_scan' );
	}
}
