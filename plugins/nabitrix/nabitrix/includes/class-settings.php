<?php
/**
 * Plugin settings storage and sanitising.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * The single `nabitrix_settings` option.
 */
final class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'nabitrix_settings';

	/**
	 * Retention periods (days) offered in the settings screen.
	 */
	const RETENTION_CHOICES = array( 30, 90, 180, 365 );

	/**
	 * Referral counting modes.
	 */
	const REFERRAL_MODES = array( 'auto', 'server', 'beacon' );

	/**
	 * Default values for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'retention_days' => 180,
			'excluded_paths' => array(),
			'disabled_bots'  => array(),
			'referral_mode'  => 'auto',
		);
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Turns submitted values into valid settings. Anything missing or invalid falls back to its default, so
	 * the result is always safe to store. Pure PHP: the caller supplies the known bot ids.
	 *
	 * @param mixed $input         Submitted values (already unslashed).
	 * @param array $known_bot_ids Bot ids that may be disabled.
	 * @return array
	 */
	public static function sanitize( $input, array $known_bot_ids = array() ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();

		$days = isset( $input['retention_days'] ) && is_scalar( $input['retention_days'] ) ? (int) $input['retention_days'] : 0;
		if ( ! in_array( $days, self::RETENTION_CHOICES, true ) ) {
			$days = $defaults['retention_days'];
		}

		$mode = $input['referral_mode'] ?? '';
		if ( ! is_string( $mode ) || ! in_array( $mode, self::REFERRAL_MODES, true ) ) {
			$mode = $defaults['referral_mode'];
		}

		$disabled = array();
		if ( isset( $input['disabled_bots'] ) && is_array( $input['disabled_bots'] ) ) {
			$disabled = array_values( array_intersect( array_unique( array_filter( $input['disabled_bots'], 'is_string' ) ), $known_bot_ids ) );
		}

		return array(
			'retention_days' => $days,
			'excluded_paths' => self::sanitize_paths( $input['excluded_paths'] ?? array() ),
			'disabled_bots'  => $disabled,
			'referral_mode'  => $mode,
		);
	}

	/**
	 * Cleans a list of path prefixes (an array, or text with one per line).
	 *
	 * @param mixed $value Submitted paths.
	 * @return array Normalised prefixes without trailing slash, unique, "/" dropped.
	 */
	private static function sanitize_paths( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\R/', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$paths = array();
		foreach ( $value as $line ) {
			if ( ! is_string( $line ) || '' === trim( $line ) ) {
				continue;
			}
			$path = rtrim( Path_Normalizer::normalize( trim( $line ) ), '/' );
			if ( '' !== $path ) {
				$paths[ $path ] = true;
			}
		}

		return array_keys( $paths );
	}
}
