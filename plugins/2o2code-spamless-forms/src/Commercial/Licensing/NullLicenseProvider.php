<?php
/**
 * Free-safe null license provider.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Commercial\Licensing;

use TwoOTwoCode\ZeroSpamForms\Commercial\BuildProfile;

defined( 'ABSPATH' ) || exit;

/**
 * Default provider for Free builds.
 */
final class NullLicenseProvider implements LicenseProviderInterface {
	public const KEY = 'none';

	/**
	 * Get provider key.
	 */
	public function get_key(): string {
		return self::KEY;
	}

	/**
	 * Get inactive free-safe status.
	 *
	 * @param BuildProfile $profile Build profile.
	 */
	public function get_status( BuildProfile $profile ): LicenseStatus {
		unset( $profile );

		return LicenseStatus::inactive( self::KEY );
	}
}
