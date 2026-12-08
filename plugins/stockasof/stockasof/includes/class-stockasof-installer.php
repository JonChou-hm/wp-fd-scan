<?php
/**
 * Activation, deactivation and table upgrades.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activation creates the table and asks for a first check; deactivation remembers when
 * StockAsOf stopped, so the report can say values in that time may be out of date.
 */
class StockAsOf_Installer {

	const DB_VERSION     = '1';
	const DB_OPTION      = 'stockasof_db_version';
	const STARTED_OPTION = 'stockasof_started_at';
	const OFF_SINCE      = 'stockasof_off_since';
	const OFF_PERIODS    = 'stockasof_off_periods';

	/**
	 * Activation, for one site or every site of a network.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}
		self::activate_site();
	}

	/**
	 * Activation on the current site.
	 *
	 * @param int|null $now Unix time (tests).
	 */
	public static function activate_site( $now = null ) {
		$now = null === $now ? StockAsOf_Dates::now() : (int) $now;
		StockAsOf_Store::create_table();
		update_option( self::DB_OPTION, self::DB_VERSION, true );
		$first = ! get_option( self::STARTED_OPTION ) || 'start' === get_option( StockAsOf_Scheduler::PENDING_OPTION );
		if ( ! get_option( self::STARTED_OPTION ) ) {
			update_option( self::STARTED_OPTION, $now, true );
		}
		$off = (int) get_option( self::OFF_SINCE, 0 );
		if ( $off > 0 ) {
			$periods   = get_option( self::OFF_PERIODS, array() );
			$periods   = is_array( $periods ) ? $periods : array();
			$periods[] = array( $off, $now );
			update_option( self::OFF_PERIODS, array_slice( $periods, -50 ), false );
			delete_option( self::OFF_SINCE );
		}
		// Autoloaded, so checking it on each request costs no query; removed once the check starts.
		update_option( StockAsOf_Scheduler::PENDING_OPTION, $first ? 'start' : 'check', true );
	}

	/**
	 * Deactivation: remember when, and drop the scheduled checks.
	 */
	public static function deactivate() {
		update_option( self::OFF_SINCE, StockAsOf_Dates::now(), false );
		StockAsOf_Scheduler::unschedule_all();
		delete_option( StockAsOf_Checker::RUN_OPTION );
		update_option( StockAsOf_Scheduler::PENDING_OPTION, '', true );
	}

	/**
	 * Creates or updates the table after an update of the plugin.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			StockAsOf_Store::create_table();
			update_option( self::DB_OPTION, self::DB_VERSION, true );
			if ( ! get_option( self::STARTED_OPTION ) ) {
				update_option( self::STARTED_OPTION, StockAsOf_Dates::now(), true );
				update_option( StockAsOf_Scheduler::PENDING_OPTION, 'start', true );
			}
		}
	}

	/**
	 * Whether the table exists and recording has begun.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return self::DB_VERSION === get_option( self::DB_OPTION ) && (int) get_option( self::STARTED_OPTION, 0 ) > 0;
	}

	/**
	 * When recording began (Unix time), or null.
	 *
	 * @return int|null
	 */
	public static function started_at() {
		$at = (int) get_option( self::STARTED_OPTION, 0 );
		return $at > 0 ? $at : null;
	}

	/**
	 * The times StockAsOf was switched off: list of array( from, to ) Unix times; "to" is null while still off.
	 *
	 * @return array
	 */
	public static function off_periods() {
		$periods = get_option( self::OFF_PERIODS, array() );
		$periods = is_array( $periods ) ? $periods : array();
		$off     = (int) get_option( self::OFF_SINCE, 0 );
		if ( $off > 0 ) {
			$periods[] = array( $off, null );
		}
		return $periods;
	}
}
