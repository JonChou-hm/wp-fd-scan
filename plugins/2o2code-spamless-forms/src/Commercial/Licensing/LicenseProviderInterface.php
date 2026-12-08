<?php
/**
 * Commercial license provider contract.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Commercial\Licensing;

use TwoOTwoCode\ZeroSpamForms\Commercial\BuildProfile;

defined( 'ABSPATH' ) || exit;

/**
 * Provides safe local commercial status.
 */
interface LicenseProviderInterface {
	/**
	 * Get provider key.
	 */
	public function get_key(): string;

	/**
	 * Get current status without exposing secrets.
	 *
	 * @param BuildProfile $profile Build profile.
	 */
	public function get_status( BuildProfile $profile ): LicenseStatus;
}
