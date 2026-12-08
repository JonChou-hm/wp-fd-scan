<?php
/**
 * The one list of every option name the plugin owns. uninstall.php deletes
 * exactly this list, and a test compares the two.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Options {

	// The link: integration id, key id, public key, SEALED private key. Autoload off.
	const LINK = 'alalvera_wc_link';
	// A flag with no secret ('1' or '0'); the only option that autoloads.
	const CONNECTED = 'alalvera_wc_connected';
	// A connect that was started and not yet returned.
	const PENDING = 'alalvera_wc_pending';
	// Counter, clock offset, last run ids, last error code, the run in progress.
	const STATE = 'alalvera_wc_state';
	// Ids waiting for a delta run.
	const DIRTY = 'alalvera_wc_dirty';
	// Chosen policy pages and the "prices differ by visitor" tick.
	const SETTINGS = 'alalvera_wc_settings';
	// The ids listed by a full run in progress.
	const RUNLIST = 'alalvera_wc_runlist';
	// When the proof address last answered (throttle).
	const PROOF_AT = 'alalvera_wc_proof_at';
	// The challenges of our server's recent asks, so an ask read from a log cannot be replayed.
	const ASKS = 'alalvera_wc_asks';

	// How long a started connect may be returned (seconds).
	const PENDING_MAX_AGE = 600;

	// The Action Scheduler group of every scheduled action of the plugin.
	const AS_GROUP = 'alalvera-wc';

	/**
	 * Every option name. Keep in step with the constants above.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array(
			self::LINK,
			self::CONNECTED,
			self::PENDING,
			self::STATE,
			self::DIRTY,
			self::SETTINGS,
			self::RUNLIST,
			self::PROOF_AT,
			self::ASKS,
		);
	}

	/**
	 * Read an option that holds an array.
	 *
	 * @param string $name One of the constants above.
	 * @return array
	 */
	public static function get_array( $name ) {
		$value = get_option( $name, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Save an option, autoload off (the flag alone autoloads).
	 *
	 * @param string $name  One of the constants above.
	 * @param mixed  $value Value to store.
	 */
	public static function put( $name, $value ) {
		update_option( $name, $value, self::CONNECTED === $name );
	}

	/**
	 * Delete an option.
	 *
	 * @param string $name One of the constants above.
	 */
	public static function remove( $name ) {
		delete_option( $name );
	}

	/**
	 * Is there a stored link? The flag is cheap; the link itself is checked too.
	 *
	 * @return bool
	 */
	public static function connected() {
		if ( '1' !== (string) get_option( self::CONNECTED, '0' ) ) {
			return false;
		}
		$link = self::get_array( self::LINK );
		return ! empty( $link['key_id'] ) && ! empty( $link['sealed'] );
	}

	/**
	 * Is there a started connect that has not expired?
	 *
	 * @return bool
	 */
	public static function pending_live() {
		$pending = self::get_array( self::PENDING );
		return ! empty( $pending['created_at'] ) && ( time() - (int) $pending['created_at'] ) <= self::PENDING_MAX_AGE && ( time() - (int) $pending['created_at'] ) >= -60;
	}

	/**
	 * Merge values into the state option.
	 *
	 * @param array $changes Keys to set.
	 * @return array The new state.
	 */
	public static function state_merge( array $changes ) {
		$state = self::get_array( self::STATE );
		foreach ( $changes as $k => $v ) {
			$state[ $k ] = $v;
		}
		self::put( self::STATE, $state );
		return $state;
	}
}
