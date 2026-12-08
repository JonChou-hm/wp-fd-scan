<?php
/**
 * Bundled optional modules and their on/off state.
 *
 * Addons ship inside the plugin; turning one on or off only flips a stored flag.
 * Their tables are created on every install, so toggling never creates or drops data.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Addons {

	/**
	 * Every bundled addon key. Unknown keys are rejected.
	 *
	 * @return array Addon keys.
	 */
	public static function accurateorbitab_keys(): array {
		/**
		 * Filters the add-on keys. Extensions add their own key (prefixed) to show an add-on that
		 * can be turned on and off on the Addons screen. New keys start turned off.
		 *
		 * @param string[] $accurateorbitab_keys Add-on keys.
		 */
		$accurateorbitab_keys = apply_filters( 'accurateorbitab_addon_keys', array( 'accurateorbitab_staff' ) );
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $accurateorbitab_keys ) ) ) );
	}

	/**
	 * Read every addon state.
	 *
	 * A missing option means the site was installed before addons existed. Those sites already
	 * booked through staff profiles, so Staff stays on for them; fresh installs store "off" during
	 * activation (see accurateorbitab_install_defaults()).
	 *
	 * @return array Addon key => active flag.
	 */
	public static function accurateorbitab_states(): array {
		$accurateorbitab_stored = get_option( 'ACCURATEORBITAB_addons', false );
		if ( ! is_array( $accurateorbitab_stored ) ) {
			$accurateorbitab_stored = array( 'accurateorbitab_staff' => '' !== (string) accurateorbitab_Database::accurateorbitab_get_db_store( 'db_version', '' ) );
			update_option( 'ACCURATEORBITAB_addons', $accurateorbitab_stored, true );
		}
		$accurateorbitab_states = array();
		foreach ( self::accurateorbitab_keys() as $accurateorbitab_key ) {
			$accurateorbitab_states[ $accurateorbitab_key ] = ! empty( $accurateorbitab_stored[ $accurateorbitab_key ] );
		}
		return $accurateorbitab_states;
	}

	/**
	 * Whether one addon is on. Every module checks addon state through this method.
	 *
	 * @param string $accurateorbitab_key Addon key.
	 * @return bool Active state.
	 */
	public static function accurateorbitab_is_active( string $accurateorbitab_key ): bool {
		$accurateorbitab_states = self::accurateorbitab_states();
		return ! empty( $accurateorbitab_states[ $accurateorbitab_key ] );
	}

	/**
	 * Whether bookings are assigned to staff members.
	 *
	 * @return bool Staff addon state.
	 */
	public static function accurateorbitab_staff_enabled(): bool {
		return self::accurateorbitab_is_active( 'accurateorbitab_staff' );
	}

	/**
	 * Store the defaults for a site that is being activated.
	 *
	 * @param bool $accurateorbitab_fresh True when this activation is the site's first install.
	 * @return void
	 */
	public static function accurateorbitab_install_defaults( bool $accurateorbitab_fresh ): void {
		if ( false === get_option( 'ACCURATEORBITAB_addons', false ) ) {
			add_option( 'ACCURATEORBITAB_addons', array( 'accurateorbitab_staff' => ! $accurateorbitab_fresh ), '', true );
		}
	}

	/**
	 * Turn one addon on or off. Data is never created or removed here.
	 *
	 * @param string $accurateorbitab_key    Addon key.
	 * @param bool   $accurateorbitab_active New state.
	 * @return array|WP_Error Updated summary.
	 */
	public static function accurateorbitab_set( string $accurateorbitab_key, bool $accurateorbitab_active ) {
		if ( ! in_array( $accurateorbitab_key, self::accurateorbitab_keys(), true ) ) {
			return new WP_Error( 'accurateorbitab_unknown_addon', __( 'That addon does not exist.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		$accurateorbitab_states                         = self::accurateorbitab_states();
		$accurateorbitab_states[ $accurateorbitab_key ] = $accurateorbitab_active;
		update_option( 'ACCURATEORBITAB_addons', $accurateorbitab_states, true );
		/**
		 * Fires after a bundled addon is turned on or off.
		 *
		 * @param string $accurateorbitab_key    Addon key.
		 * @param bool   $accurateorbitab_active New state.
		 */
		do_action( 'accurateorbitab_addon_changed', $accurateorbitab_key, $accurateorbitab_active );
		return self::accurateorbitab_summary();
	}

	/**
	 * The addon state and setup facts the admin screens need.
	 *
	 * @return array Summary.
	 */
	public static function accurateorbitab_summary(): array {
		$accurateorbitab_states = self::accurateorbitab_states();
		return array(
			'accurateorbitab_addons'      => $accurateorbitab_states,
			'accurateorbitab_staff_ready' => accurateorbitab_Staff_Repository::accurateorbitab_ready(),
			'accurateorbitab_unassigned'  => $accurateorbitab_states['accurateorbitab_staff'] ? accurateorbitab_Staff_Repository::accurateorbitab_unassigned_upcoming() : 0,
			'accurateorbitab_unstaffed'   => $accurateorbitab_states['accurateorbitab_staff'] ? accurateorbitab_Staff_Repository::accurateorbitab_unstaffed_services() : array(),
		);
	}
}
