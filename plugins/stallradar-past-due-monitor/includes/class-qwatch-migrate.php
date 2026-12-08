<?php
/**
 * Carry settings across from the old prefix.
 *
 * The plugin directory requires prefixes of at least four characters. Every
 * option this plugin stored used "pda_", which is three, so all of them had to
 * be renamed. Renaming a stored option is not a code change - it is a data
 * change, and doing it without moving the values means a site that upgrades
 * silently loses its alert threshold, its recipient address and its webhook
 * URL, and starts emailing the wrong person or nobody at all.
 *
 * So this runs once, copies each value across under the new name, and deletes
 * the old row. It is deliberately a plain list rather than a prefix loop: a
 * loop over "everything starting pda_" would also move rows belonging to some
 * other plugin that happened to choose the same prefix, and this file runs on
 * sites we cannot see.
 *
 * @package StallRadar
 */

defined( 'ABSPATH' ) || exit;

/**
 * One-time move of options and the scheduled event.
 */
class QWATCH_Migrate {

	/**
	 * Marks the move as done, so the work happens once per site.
	 */
	const FLAG = 'qwatch_migrated_from_pda';

	/**
	 * old option name => new option name.
	 *
	 * @var array<string,string>
	 */
	const OPTIONS = array(
		'pda_alerts_enabled'  => 'qwatch_alerts_enabled',
		'pda_alert_threshold' => 'qwatch_alert_threshold',
		'pda_alert_last_sent' => 'qwatch_alert_last_sent',
		'pda_alert_email'     => 'qwatch_alert_email',
		'pda_alert_frequency' => 'qwatch_alert_frequency',
		'pda_webhook_url'     => 'qwatch_webhook_url',
		'pda_history'         => 'qwatch_history',
		'pda_autorepair'      => 'qwatch_autorepair',
		'pda_autorepair_last' => 'qwatch_autorepair_last',
	);

	/**
	 * Move anything left over from the old naming.
	 */
	public static function run() {
		if ( get_option( self::FLAG ) ) {
			return;
		}

		foreach ( self::OPTIONS as $old => $new ) {
			$value = get_option( $old, null );
			if ( null !== $value && false === get_option( $new, false ) ) {
				update_option( $new, $value, false );
			}
			delete_option( $old );
		}

		// The cron event is keyed by hook name, so the old one would keep
		// firing at a hook nothing listens to any more while the new one was
		// never scheduled. Clear it; QWATCH_Alerts::init() schedules the new
		// one on this same load.
		$stale = wp_next_scheduled( 'pda_daily_check' );
		if ( $stale ) {
			wp_clear_scheduled_hook( 'pda_daily_check' );
		}

		update_option( self::FLAG, 1, false );
	}
}
