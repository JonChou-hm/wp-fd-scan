<?php
/**
 * Site options for Advanced Inbox Pro features (tags, statuses, activity).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Inbox Pro toggles (requires advanced_inbox capability at runtime).
 */
final class Sobiforms_Inbox_Pro_Settings {

	const OPTION_KEY = 'sobiforms_inbox_pro';
	const PORTAL_OPTION_KEY = 'sobiforms_inbox_portal_options';

	/**
	 * @return array{enable_tags: bool, enable_statuses: bool, enable_activity: bool, enable_replies: bool, enable_portal: bool}
	 */
	public static function defaults() {
		return array(
			'enable_tags'     => false,
			'enable_statuses' => false,
			'enable_activity' => false,
			'enable_replies'  => false,
			'enable_portal'   => false,
		);
	}

	/**
	 * @return array{portal_path: string, entry_ttl_days: int, allow_export: bool}
	 */
	public static function portal_defaults() {
		return array(
			'portal_path'    => 'portal',
			'entry_ttl_days' => 30,
			'allow_export'   => true,
		);
	}

	/**
	 * @return array{enable_tags: bool, enable_statuses: bool, enable_activity: bool, enable_replies: bool, enable_portal: bool}
	 */
	public static function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$merged = array_merge( self::defaults(), $stored );

		return array(
			'enable_tags'     => ! empty( $merged['enable_tags'] ),
			'enable_statuses' => ! empty( $merged['enable_statuses'] ),
			'enable_activity' => ! empty( $merged['enable_activity'] ),
			'enable_replies'  => ! empty( $merged['enable_replies'] ),
			'enable_portal'   => ! empty( $merged['enable_portal'] ),
		);
	}

	/**
	 * @return array{portal_path: string, entry_ttl_days: int, allow_export: bool}
	 */
	public static function get_portal() {
		$stored = get_option( self::PORTAL_OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$merged = array_merge( self::portal_defaults(), $stored );

		return array(
			'portal_path'    => self::sanitize_portal_path( (string) $merged['portal_path'] ),
			'entry_ttl_days' => absint( $merged['entry_ttl_days'] ),
			'allow_export'   => ! empty( $merged['allow_export'] ),
		);
	}

	/**
	 * @param array<string, mixed> $input Raw settings (e.g. from POST).
	 * @return bool
	 */
	public static function update( $input ) {
		if ( ! is_array( $input ) ) {
			return false;
		}

		$settings = array(
			'enable_tags'     => ! empty( $input['enable_tags'] ),
			'enable_statuses' => ! empty( $input['enable_statuses'] ),
			'enable_activity' => ! empty( $input['enable_activity'] ),
			'enable_replies'  => ! empty( $input['enable_replies'] ),
			'enable_portal'   => ! empty( $input['enable_portal'] ),
		);

		return update_option( self::OPTION_KEY, $settings, false );
	}

	/**
	 * @param array<string, mixed> $input Raw portal settings (e.g. from POST).
	 * @return bool
	 */
	public static function update_portal( $input ) {
		if ( ! is_array( $input ) ) {
			return false;
		}

		$settings = array(
			'portal_path'    => self::sanitize_portal_path( (string) ( $input['portal_path'] ?? 'portal' ) ),
			'entry_ttl_days' => max( 1, absint( $input['entry_ttl_days'] ?? 30 ) ),
			'allow_export'   => ! empty( $input['allow_export'] ),
		);

		return update_option( self::PORTAL_OPTION_KEY, $settings, false );
	}

	/**
	 * Sanitize portal path: lowercase alphanumeric + hyphens, no slashes.
	 *
	 * @param string $path Raw path.
	 * @return string
	 */
	private static function sanitize_portal_path( $path ) {
		$path = trim( $path );
		$path = strtolower( $path );
		$path = preg_replace( '/[^a-z0-9\-]/', '', $path );
		$path = trim( $path, '-' );

		if ( '' === $path ) {
			return 'portal';
		}

		return $path;
	}

	/**
	 * @return bool
	 */
	public static function tags_enabled() {
		return sobiforms_has_feature( 'advanced_inbox' ) && self::get()['enable_tags'];
	}

	/**
	 * @return bool
	 */
	public static function statuses_enabled() {
		return sobiforms_has_feature( 'advanced_inbox' ) && self::get()['enable_statuses'];
	}

	/**
	 * @return bool
	 */
	public static function activity_enabled() {
		return sobiforms_has_feature( 'advanced_inbox' ) && self::get()['enable_activity'];
	}

	/**
	 * @return bool
	 */
	public static function replies_enabled() {
		return sobiforms_has_feature( 'advanced_inbox' ) && self::get()['enable_replies'];
	}

	/**
	 * @return bool
	 */
	public static function portal_enabled() {
		return sobiforms_has_feature( 'advanced_inbox' ) && self::get()['enable_portal'];
	}

	/**
	 * @return string
	 */
	public static function get_portal_path() {
		return self::get_portal()['portal_path'];
	}

	/**
	 * @return int
	 */
	public static function get_entry_ttl_days() {
		return self::get_portal()['entry_ttl_days'];
	}

	/**
	 * Whether portal viewers may export submissions.
	 *
	 * @return bool
	 */
	public static function portal_export_enabled() {
		return self::portal_enabled() && ! empty( self::get_portal()['allow_export'] );
	}
}
