<?php
/**
 * Per-user table preferences ("Screen Options"): hidden columns and items per page.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Stores one entry per table id in a per-site user option, like WordPress core screen options.
 * Pro (and other extensions) use the same store through the shared DataTable component.
 */
class Screen_Options {

	const OPTION           = 'wksfc_screen_options';
	const MAX_PER_PAGE     = 100;
	const DEFAULT_PER_PAGE = 20;
	const MAX_TABLES       = 50;
	const MAX_HIDDEN       = 40;

	/**
	 * All table preferences for a user.
	 *
	 * @param int $user_id User id (0 = current user).
	 * @return array<string,array{hidden:string[],per_page:int}>
	 */
	public static function get( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return array();
		}
		$raw = get_user_option( self::OPTION, $user_id );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$clean = array();
		foreach ( array_slice( $raw, 0, self::MAX_TABLES, true ) as $table => $prefs ) {
			$table = self::table_key( $table );
			if ( '' !== $table && is_array( $prefs ) ) {
				$clean[ $table ] = self::sanitize_prefs( $prefs );
			}
		}
		return $clean;
	}

	/**
	 * Save one table's preferences for the current user.
	 *
	 * @param string $table    Table id.
	 * @param array  $hidden   Hidden column ids.
	 * @param int    $per_page Items per page.
	 * @return array{hidden:string[],per_page:int}|\WP_Error Saved preferences.
	 */
	public static function save( $table, $hidden, $per_page ) {
		$user_id = get_current_user_id();
		$table   = self::table_key( $table );
		if ( ! $user_id || '' === $table ) {
			return new \WP_Error( 'wksfc_screen_options_invalid', __( 'Invalid table.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$all = self::get( $user_id );
		// Keep the newest tables when the cap is reached.
		unset( $all[ $table ] );
		$all[ $table ] = self::sanitize_prefs(
			array(
				'hidden'   => $hidden,
				'per_page' => $per_page,
			)
		);
		$all           = array_slice( $all, -self::MAX_TABLES, null, true );
		update_user_option( $user_id, self::OPTION, $all );
		return $all[ $table ];
	}

	/**
	 * Sanitise one table entry.
	 *
	 * @param array $prefs Raw prefs.
	 * @return array{hidden:string[],per_page:int}
	 */
	private static function sanitize_prefs( array $prefs ) {
		$hidden = array();
		foreach ( (array) ( $prefs['hidden'] ?? array() ) as $column ) {
			$column = is_scalar( $column ) ? substr( sanitize_key( (string) $column ), 0, 40 ) : '';
			if ( '' !== $column ) {
				$hidden[ $column ] = true;
			}
		}
		$per_page = (int) ( $prefs['per_page'] ?? self::DEFAULT_PER_PAGE );
		return array(
			'hidden'   => array_slice( array_keys( $hidden ), 0, self::MAX_HIDDEN ),
			'per_page' => min( self::MAX_PER_PAGE, max( 1, $per_page ) ),
		);
	}

	/**
	 * Normalise a table id.
	 *
	 * @param mixed $table Raw id.
	 * @return string
	 */
	private static function table_key( $table ) {
		return is_scalar( $table ) ? substr( sanitize_key( (string) $table ), 0, 40 ) : '';
	}
}
