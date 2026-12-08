<?php
/**
 * Security helpers: capability checks, nonce verification, and safe
 * identifier allowlisting for dynamic SQL (table names, columns).
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Security {

	/**
	 * Capability required to view/use the plugin.
	 *
	 * Filterable so multisite network owners or unusual setups can adjust,
	 * but defaults to the standard WordPress admin capability.
	 */
	public static function required_capability() {
		return apply_filters( 'edbo_required_capability', 'manage_options' );
	}

	/**
	 * Whether the current user may use the plugin.
	 */
	public static function current_user_can_manage() {
		return current_user_can( self::required_capability() );
	}

	/**
	 * Die with a JSON error if the current user lacks the required
	 * capability. Intended for use at the top of every AJAX handler.
	 */
	public static function require_capability_or_die() {
		if ( ! self::current_user_can_manage() ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to perform this action.', 'elevoire-database-optimizer' ),
				),
				403
			);
		}
	}

	/**
	 * Verify the AJAX nonce or die with a JSON error.
	 *
	 * @param string $action Nonce action name.
	 */
	public static function verify_ajax_nonce_or_die( $action = 'edbo_admin_action' ) {
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $action ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed. Please reload the page and try again.', 'elevoire-database-optimizer' ),
				),
				403
			);
		}
	}

	/**
	 * Combined guard: capability + nonce. Call this first in every
	 * state-changing AJAX handler. Exits the request on failure.
	 *
	 * @param string $action Nonce action name.
	 */
	public static function guard_ajax_request( $action = 'edbo_admin_action' ) {
		self::require_capability_or_die();
		self::verify_ajax_nonce_or_die( $action );
	}

	/**
	 * Validate a table name against an explicit allowlist. Never trust a
	 * table name coming from the request; only ever act on table names
	 * that this method confirms are present in the allowlist.
	 *
	 * @param string $table_name    Table name provided by the client.
	 * @param array  $allowed_names Allowlist of valid table names (already
	 *                              prefixed appropriately).
	 * @return string|false The validated table name, or false if invalid.
	 */
	public static function validate_table_name( $table_name, array $allowed_names ) {
		$table_name = sanitize_text_field( $table_name );

		if ( in_array( $table_name, $allowed_names, true ) ) {
			return $table_name;
		}

		return false;
	}

	/**
	 * Sanitize a positive integer from request input, with a bound.
	 *
	 * @param mixed $value   Raw value.
	 * @param int   $default Default if invalid/missing.
	 * @param int   $min     Minimum allowed.
	 * @param int   $max     Maximum allowed.
	 * @return int
	 */
	public static function sanitize_int( $value, $default = 0, $min = 0, $max = PHP_INT_MAX ) {
		if ( ! is_numeric( $value ) ) {
			return $default;
		}

		$value = (int) $value;
		$value = max( $min, min( $max, $value ) );

		return $value;
	}

	/**
	 * Sanitize a module slug against an allowlist of known cleanup modules.
	 *
	 * @param string $slug Raw slug.
	 * @return string|false
	 */
	public static function validate_module_slug( $slug ) {
		$slug    = sanitize_key( $slug );
		$allowed = array( 'revisions', 'auto-drafts', 'trash', 'spam-comments', 'transients' );

		return in_array( $slug, $allowed, true ) ? $slug : false;
	}
}
