<?php
/**
 * Application passwords from earlier versions of this plugin.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Up to version 1.3.2, Ad-Efficiency connected with a WordPress application
 * password that this plugin limited to its own routes. Since 1.3.3 it
 * connects with a site key of the plugin's own instead (AEFF_Connection),
 * and no WordPress credential is used at all.
 *
 * The application passwords made for Ad-Efficiency are therefore:
 * - refused everywhere: one whose app_id starts with "ad0eff1c-1ead-", whose
 *   name is "Ad-Efficiency" or starts with it, or whose uuid an earlier
 *   version recorded, never logs anyone in, on the REST API, XML-RPC or
 *   anywhere else;
 * - deleted once after the update (every user's, on the whole network), and
 *   again on deactivation and uninstall, when they are surely
 *   Ad-Efficiency's (see deletable()).
 */
class AEFF_Credential {

	/**
	 * Network option holding the recorded uuids.
	 */
	const OPTION = 'aeff_pinned_passwords';

	/**
	 * Name (or start of the name) of a pinned application password.
	 */
	const NAME = 'Ad-Efficiency';

	/**
	 * Start of the app_id Ad-Efficiency sends when it asks for its password.
	 */
	const APP_ID_PREFIX = 'ad0eff1c-1ead-';

	/**
	 * Error code of a refusal.
	 */
	const CODE = 'aeff_scope';

	/**
	 * Site option set once the passwords of earlier versions were deleted.
	 */
	const REVOKED = 'aeff_legacy_passwords_revoked';

	/**
	 * Hook in. None of these callbacks goes through AEFF_Guard: a failure
	 * here must refuse the request, not let it through.
	 */
	public static function hook() {
		add_action( 'wp_delete_application_password', array( __CLASS__, 'on_delete' ), 10, 2 );
		add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'on_check' ), 10, 3 );
	}

	/**
	 * Once after the update to 1.3.3 or later: delete the passwords earlier
	 * versions connected with.
	 */
	public static function maybe_revoke_legacy() {
		if ( get_site_option( self::REVOKED ) ) {
			return;
		}
		self::revoke_all();
		update_site_option( self::REVOKED, 1 );
	}

	/**
	 * Whether a name is the name Ad-Efficiency's password carries.
	 *
	 * @param mixed $name Application password name.
	 * @return bool
	 */
	public static function name_matches( $name ) {
		return is_string( $name ) && 0 === stripos( trim( $name ), self::NAME );
	}

	/**
	 * Whether an application password carries Ad-Efficiency's app_id.
	 *
	 * @param mixed $item Application password details.
	 * @return bool
	 */
	public static function app_id_matches( $item ) {
		return is_array( $item ) && isset( $item['app_id'] ) && is_string( $item['app_id'] ) && 0 === stripos( trim( $item['app_id'] ), self::APP_ID_PREFIX );
	}

	/**
	 * The recorded uuids.
	 *
	 * @return string[]
	 */
	public static function recorded() {
		$uuids = get_site_option( self::OPTION, array() );
		return is_array( $uuids ) ? array_values( array_filter( $uuids, 'is_string' ) ) : array();
	}

	/**
	 * Whether an application password is pinned.
	 *
	 * @param mixed $item Application password details (uuid, name).
	 * @return bool
	 */
	public static function is_pinned( $item ) {
		if ( ! is_array( $item ) ) {
			// Not a password this code can read: treated as pinned.
			return true;
		}
		if ( self::app_id_matches( $item ) ) {
			return true;
		}
		if ( self::name_matches( isset( $item['name'] ) ? $item['name'] : '' ) ) {
			return true;
		}
		return isset( $item['uuid'] ) && is_string( $item['uuid'] ) && in_array( $item['uuid'], self::recorded(), true );
	}

	/**
	 * An application password was deleted: forget its uuid.
	 *
	 * @param int   $user_id User id.
	 * @param mixed $item    The deleted application password.
	 */
	public static function on_delete( $user_id, $item = null ) {
		unset( $user_id );
		if ( ! is_array( $item ) || empty( $item['uuid'] ) ) {
			return;
		}
		$uuids = self::recorded();
		$left  = array_values( array_diff( $uuids, array( $item['uuid'] ) ) );
		if ( count( $left ) !== count( $uuids ) ) {
			update_site_option( self::OPTION, $left );
		}
	}

	/**
	 * Whether an application password is surely Ad-Efficiency's own, and so
	 * may be deleted with the plugin: its uuid is recorded, its app_id is
	 * Ad-Efficiency's, or its name is exactly "Ad-Efficiency". A password
	 * that is pinned only because its name starts with "Ad-Efficiency" may
	 * be something the owner made, and is never deleted.
	 *
	 * @param mixed $item Application password details.
	 * @return bool
	 */
	public static function deletable( $item ) {
		if ( ! is_array( $item ) || empty( $item['uuid'] ) || ! is_string( $item['uuid'] ) ) {
			return false;
		}
		if ( in_array( $item['uuid'], self::recorded(), true ) || self::app_id_matches( $item ) ) {
			return true;
		}
		return isset( $item['name'] ) && is_string( $item['name'] ) && self::NAME === trim( $item['name'] );
	}

	/**
	 * Deactivation: delete the passwords of earlier versions (of every user)
	 * and the site key, on this site or, for a network deactivation, on
	 * every site. The key only works while the plugin runs anyway.
	 *
	 * @param mixed $network_wide Whether the plugin is deactivated for the whole network.
	 * @return int Passwords deleted.
	 */
	public static function on_deactivate( $network_wide = false ) {
		AEFF_Claims::on_each_site( array( 'AEFF_Connection', 'revoke' ), (bool) $network_wide );
		return self::revoke_all();
	}

	/**
	 * Delete every application password that is surely Ad-Efficiency's (see
	 * deletable()), of every user, and the record.
	 *
	 * @return int Passwords deleted.
	 */
	public static function revoke_all() {
		global $wpdb;
		$deleted = 0;
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return $deleted;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The users who have application passwords, read once on deactivation.
		$user_ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s LIMIT 5000", WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS ) );
		foreach ( (array) $user_ids as $user_id ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $user_id ) as $item ) {
				if ( self::deletable( $item ) && true === WP_Application_Passwords::delete_application_password( (int) $user_id, $item['uuid'] ) ) {
					++$deleted;
				}
			}
		}
		delete_site_option( self::OPTION );
		return $deleted;
	}

	/**
	 * A valid application password is about to be accepted: one made for
	 * Ad-Efficiency is refused, wherever it is used.
	 *
	 * @param mixed $error Error object to add to.
	 * @param mixed $user  The user.
	 * @param mixed $item  The application password.
	 */
	public static function on_check( $error, $user = null, $item = null ) {
		unset( $user );
		if ( ! $error instanceof WP_Error || ! self::is_pinned( $item ) ) {
			return;
		}
		$error->add( self::CODE, AEFF_REST::MESSAGES[ self::CODE ], array( 'status' => 403 ) );
	}
}
