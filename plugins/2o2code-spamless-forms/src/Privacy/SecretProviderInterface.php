<?php
/**
 * Secret provider contract.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Provides local secrets for HMAC operations.
 */
interface SecretProviderInterface {
	/**
	 * Get secret material.
	 */
	public function get_secret(): string;
}
