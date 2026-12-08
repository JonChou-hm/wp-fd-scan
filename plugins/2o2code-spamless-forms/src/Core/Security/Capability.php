<?php
/**
 * Capability helpers.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Core\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Centralizes capability checks for the scaffold.
 */
final class Capability {
	/**
	 * Capability required to manage settings.
	 */
	public const MANAGE_SETTINGS = 'manage_options';

	/**
	 * Check whether the current user may manage settings.
	 */
	public static function can_manage_settings(): bool {
		return self::current_user_can( self::MANAGE_SETTINGS );
	}

	/**
	 * Check a WordPress capability safely.
	 *
	 * @param string $capability Capability name.
	 */
	public static function current_user_can( string $capability ): bool {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}

		return (bool) \current_user_can( $capability );
	}
}
