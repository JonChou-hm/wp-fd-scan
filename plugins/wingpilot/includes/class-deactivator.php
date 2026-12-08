<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin deactivation. Clears scheduled hooks but does NOT delete
 * data — data removal happens only in uninstall.php.
 */
class Deactivator {

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'wppilot_heartbeat_cron' );
		wp_clear_scheduled_hook( 'wppilot_deliver_events' );
	}
}
